<?php

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

declare(strict_types=1);

namespace Crehler\PaymentBundle\Tests\Unit\Application\Service\PaymentRetry;

use ArrayObject;
use Crehler\PaymentBundle\Application\Port\Driven\PaymentGatewayStatusProviderInterface;
use Crehler\PaymentBundle\Application\Service\GatewayStateVerifier;
use Crehler\PaymentBundle\Application\Service\PaymentRetry\{OrderPaymentReopenService, OrderPaymentReopenStatus, PaymentReopenLock};
use Crehler\PaymentBundle\Domain\ValueObjects\PaymentStatus;
use Crehler\PaymentBundle\Infrastructure\Configuration\PaymentBundleConfigService;
use Crehler\PaymentBundle\Shared\EnhancedLogger;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Shopware\Core\Checkout\Customer\CustomerEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderCustomer\OrderCustomerEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\{OrderTransactionCollection, OrderTransactionEntity, OrderTransactionStateHandler, OrderTransactionStates};
use Shopware\Core\Checkout\Order\{OrderCollection, OrderEntity};
use Shopware\Core\Checkout\Payment\PaymentMethodEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\{Entity, EntityCollection};
use Shopware\Core\Framework\DataAbstractionLayer\Search\{Criteria, EntitySearchResult};
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\StateMachine\Aggregation\StateMachineState\StateMachineStateEntity;
use Shopware\Core\Test\Generator;
use Shopware\Core\Test\Stub\DataAbstractionLayer\StaticEntityRepository;
use Shopware\Core\Test\Stub\SystemConfigService\StaticSystemConfigService;
use Symfony\Component\Clock\MockClock;

/**
 * Reopen cancels an in_progress attempt. Doing that while the gateway can still confirm it
 * (BLIK approved in the bank app a minute later, a slow transfer) lets the customer pay a
 * second time with another method — so the attempt stays locked for the confirmation window
 * unless the gateway itself says it failed, and is never reopened when the gateway says paid.
 *
 * The handler below belongs to no installed payment plugin, so the window is the declared
 * default of crPaymentWaitingTime: 120 s.
 */
final class OrderPaymentReopenServiceTest extends TestCase
{
    private const ORDER_ID = '0190a1b2c3d4e5f60718293a4b5c6d7e';

    private const TRANSACTION_ID = '0190a1b2c3d4e5f60718293a4b5c6d7f';

    private const CUSTOMER_ID = '0190a1b2c3d4e5f60718293a4b5c6d80';

    private const NOW = '2026-09-25 12:00:00';

    private OrderTransactionStateHandler&MockObject $stateHandler;

    /** @var ArrayObject<string, int> */
    private ArrayObject $gatewayCalls;

    protected function setUp(): void
    {
        $this->stateHandler = $this->createMock(OrderTransactionStateHandler::class);
        $this->gatewayCalls = new ArrayObject(['calls' => 0]);
    }

    public function testAnAttemptInsideTheWindowIsLockedWhenTheGatewayCannotTell(): void
    {
        $this->stateHandler->expects(self::never())->method('cancel');

        $result = $this->service(gatewayStatus: null)
            ->reopen(self::ORDER_ID, $this->context());

        self::assertSame(OrderPaymentReopenStatus::StillPending, $result->status);
        self::assertSame(110, $result->retryAfterSeconds);
    }

    public function testAPendingGatewayStatusKeepsTheLock(): void
    {
        $this->stateHandler->expects(self::never())->method('cancel');

        $result = $this->service(gatewayStatus: PaymentStatus::waiting())
            ->reopen(self::ORDER_ID, $this->context());

        self::assertSame(OrderPaymentReopenStatus::StillPending, $result->status);
    }

    public function testAConfirmedGatewayFailureUnlocksImmediately(): void
    {
        $this->stateHandler->expects(self::once())->method('cancel')->with(self::TRANSACTION_ID);

        $result = $this->service(gatewayStatus: PaymentStatus::failed())
            ->reopen(self::ORDER_ID, $this->context());

        self::assertSame(OrderPaymentReopenStatus::Reopened, $result->status);
    }

    public function testTheLockEndsWhenTheWindowHasElapsed(): void
    {
        $this->stateHandler->expects(self::once())->method('cancel');

        $result = $this->service(gatewayStatus: null, startedSecondsAgo: 121)
            ->reopen(self::ORDER_ID, $this->context());

        self::assertSame(OrderPaymentReopenStatus::Reopened, $result->status);
    }

    /**
     * Paid at the gateway, notification not booked yet: a reopen now is a double charge,
     * however long ago the attempt started.
     */
    public function testAPaymentThePaymentGatewayReportsAsPaidIsNeverReopened(): void
    {
        $this->stateHandler->expects(self::never())->method('cancel');

        $result = $this->service(gatewayStatus: PaymentStatus::paid(), startedSecondsAgo: 3600)
            ->reopen(self::ORDER_ID, $this->context());

        self::assertSame(OrderPaymentReopenStatus::NotEditable, $result->status);
    }

    /**
     * A gateway outage is inconclusive, not a failure — it must not unlock the attempt early.
     */
    public function testAGatewayErrorDoesNotUnlockInsideTheWindow(): void
    {
        $this->stateHandler->expects(self::never())->method('cancel');

        $result = $this->service(gatewayStatus: new RuntimeException('gateway down'))
            ->reopen(self::ORDER_ID, $this->context());

        self::assertSame(OrderPaymentReopenStatus::StillPending, $result->status);
    }

    /**
     * edit-order → handle-payment retries the SAME transaction: createdAt is old, but the
     * new attempt started at its last write, and the window restarts with it.
     */
    public function testARetriedTransactionIsTimedFromItsLastWriteNotItsCreation(): void
    {
        $this->stateHandler->expects(self::never())->method('cancel');

        $result = $this->service(gatewayStatus: null, startedSecondsAgo: 5, createdSecondsAgo: 3600)
            ->reopen(self::ORDER_ID, $this->context());

        self::assertSame(OrderPaymentReopenStatus::StillPending, $result->status);
        self::assertSame(115, $result->retryAfterSeconds);
    }

    public function testAnEditableTransactionPassesWithoutAskingTheGateway(): void
    {
        $this->stateHandler->expects(self::never())->method('cancel');

        $result = $this->service(gatewayStatus: null, state: OrderTransactionStates::STATE_OPEN)
            ->reopen(self::ORDER_ID, $this->context());

        self::assertSame(OrderPaymentReopenStatus::AlreadyEditable, $result->status);
        self::assertSame(0, $this->gatewayCalls['calls']);
    }

    public function testAnotherCustomersOrderIsNotFound(): void
    {
        $this->stateHandler->expects(self::never())->method('cancel');

        $result = $this->service(gatewayStatus: PaymentStatus::failed())
            ->reopen(self::ORDER_ID, $this->context(customerId: '0190a1b2c3d4e5f60718293a4b5c6d81'));

        self::assertSame(OrderPaymentReopenStatus::NotFound, $result->status);
        self::assertSame(0, $this->gatewayCalls['calls']);
    }

    private function service(
        PaymentStatus|RuntimeException|null $gatewayStatus,
        int $startedSecondsAgo = 10,
        ?int $createdSecondsAgo = null,
        string $state = OrderTransactionStates::STATE_IN_PROGRESS,
    ): OrderPaymentReopenService {
        $now = new DateTimeImmutable(self::NOW);
        $transaction = $this->transaction(
            $state,
            createdAt: $now->modify('-' . ($createdSecondsAgo ?? $startedSecondsAgo) . ' seconds'),
            updatedAt: $createdSecondsAgo === null ? null : $now->modify('-' . $startedSecondsAgo . ' seconds'),
        );

        $order = new OrderEntity();
        $order->setId(self::ORDER_ID);
        $orderCustomer = new OrderCustomerEntity();
        $orderCustomer->setId(self::CUSTOMER_ID . 'x');
        $orderCustomer->setCustomerId(self::CUSTOMER_ID);
        $order->setOrderCustomer($orderCustomer);
        $order->setPrimaryOrderTransaction($transaction);
        $order->setTransactions(new OrderTransactionCollection([$transaction]));

        $logger = new EnhancedLogger(new NullLogger());

        $verifier = new GatewayStateVerifier(
            [$this->provider($gatewayStatus)],
            new StaticEntityRepository([self::searchResult('order_transaction', new OrderTransactionCollection([$transaction]))]),
            $logger,
        );

        return new OrderPaymentReopenService(
            new StaticEntityRepository([self::searchResult('order', new OrderCollection([$order]))]),
            $this->stateHandler,
            new PaymentReopenLock(
                $verifier,
                new PaymentBundleConfigService(new StaticSystemConfigService(), []),
                new MockClock($now),
            ),
            $logger,
        );
    }

    /**
     * @return callable(Criteria, Context): EntitySearchResult<EntityCollection<Entity>>
     */
    private static function searchResult(string $entityName, EntityCollection $collection): callable
    {
        return static fn (Criteria $criteria, Context $context): EntitySearchResult => new EntitySearchResult(
            $entityName,
            $collection->count(),
            $collection,
            null,
            $criteria,
            $context,
        );
    }

    private function transaction(string $state, DateTimeImmutable $createdAt, ?DateTimeImmutable $updatedAt): OrderTransactionEntity
    {
        $stateEntity = new StateMachineStateEntity();
        $stateEntity->setId($state);
        $stateEntity->setTechnicalName($state);

        $paymentMethod = new PaymentMethodEntity();
        $paymentMethod->setId('0190a1b2c3d4e5f60718293a4b5c6d82');
        $paymentMethod->setHandlerIdentifier('Crehler\\UnknownGateway\\Handler\\TransferHandler');

        $transaction = new OrderTransactionEntity();
        $transaction->setId(self::TRANSACTION_ID);
        $transaction->setStateMachineState($stateEntity);
        $transaction->setPaymentMethod($paymentMethod);
        $transaction->setCreatedAt($createdAt);

        if ($updatedAt !== null) {
            $transaction->setUpdatedAt($updatedAt);
        }

        return $transaction;
    }

    private function provider(PaymentStatus|RuntimeException|null $status): PaymentGatewayStatusProviderInterface
    {
        return new class ($status, $this->gatewayCalls) implements PaymentGatewayStatusProviderInterface {
            public function __construct(
                private readonly PaymentStatus|RuntimeException|null $status,
                /** @var ArrayObject<string, int> */
                private readonly ArrayObject $calls,
            ) {
            }

            public function supports(OrderTransactionEntity $orderTransaction): bool
            {
                return true;
            }

            public function getPaymentStatus(OrderTransactionEntity $orderTransaction): ?PaymentStatus
            {
                ++$this->calls['calls'];

                if ($this->status instanceof RuntimeException) {
                    throw $this->status;
                }

                return $this->status;
            }
        };
    }

    private function context(string $customerId = self::CUSTOMER_ID): SalesChannelContext
    {
        $customer = new CustomerEntity();
        $customer->setId($customerId);

        return Generator::generateSalesChannelContext(customer: $customer);
    }
}
