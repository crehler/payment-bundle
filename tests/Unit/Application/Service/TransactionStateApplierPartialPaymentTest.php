<?php

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

declare(strict_types=1);

namespace Crehler\PaymentBundle\Tests\Unit\Application\Service;

use Crehler\PaymentBundle\Application\Service\{GatewayStateVerifier, TransactionStateApplier};
use Crehler\PaymentBundle\Domain\ValueObjects\TransactionStateTransition;
use Crehler\PaymentBundle\Shared\EnhancedLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\{OrderTransactionCollection, OrderTransactionEntity, OrderTransactionStateHandler};
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\{Criteria, EntitySearchResult};
use Shopware\Core\System\StateMachine\Aggregation\StateMachineState\StateMachineStateEntity;
use Shopware\Core\System\StateMachine\Exception\IllegalTransitionException;

use function array_filter;
use function in_array;
use function method_exists;

final class TransactionStateApplierPartialPaymentTest extends TestCase
{
    private const TRANSACTION_ID = '0191aaaabbbbccccddddeeeeffff0000';

    private const HANDLER_METHODS = ['paid', 'paidPartially', 'payPartially', 'reopen', 'cancel', 'fail', 'refund'];

    /**
     * @return iterable<string, array{TransactionStateTransition, string, list<string>}>
     */
    public static function directTransitions(): iterable
    {
        yield 'partial from open' => [TransactionStateTransition::PAID_PARTIALLY, 'open', [self::partialMethod()]];
        yield 'partial from in_progress' => [TransactionStateTransition::PAID_PARTIALLY, 'in_progress', [self::partialMethod()]];
        yield 'partial repeated' => [TransactionStateTransition::PAID_PARTIALLY, 'paid_partially', []];
        yield 'partial after paid' => [TransactionStateTransition::PAID_PARTIALLY, 'paid', []];
        yield 'partial after refund' => [TransactionStateTransition::PAID_PARTIALLY, 'refunded', []];
        yield 'full after partial' => [TransactionStateTransition::PAID, 'paid_partially', ['paid']];
        yield 'full from open' => [TransactionStateTransition::PAID, 'open', ['paid']];
        yield 'full repeated' => [TransactionStateTransition::PAID, 'paid', []];
    }

    /**
     * @param list<string> $expectedCalls
     */
    #[DataProvider('directTransitions')]
    public function testDirectTransition(TransactionStateTransition $transition, string $state, array $expectedCalls): void
    {
        $calls = [];
        $handler = $this->recordingHandler($calls, []);

        $this->applier($handler, $state)->apply($transition, self::TRANSACTION_ID, Context::createDefaultContext());

        self::assertSame($expectedCalls, $calls);
    }

    public function testPartialPaymentOfCancelledTransactionReopensFirst(): void
    {
        $calls = [];
        $handler = $this->recordingHandler($calls, [self::partialMethod()]);

        $this->applier($handler, 'cancelled')->apply(
            TransactionStateTransition::PAID_PARTIALLY,
            self::TRANSACTION_ID,
            Context::createDefaultContext(),
        );

        self::assertSame([self::partialMethod(), 'reopen', self::partialMethod()], $calls);
    }

    private static function partialMethod(): string
    {
        return method_exists(OrderTransactionStateHandler::class, 'paidPartially') ? 'paidPartially' : 'payPartially';
    }

    /**
     * @param list<string> $calls
     * @param list<string> $failOnceOn
     */
    private function recordingHandler(array &$calls, array $failOnceOn): OrderTransactionStateHandler
    {
        $handler = $this->createMock(OrderTransactionStateHandler::class);
        $failed = [];

        foreach (array_filter(self::HANDLER_METHODS, static fn (string $method): bool => method_exists(OrderTransactionStateHandler::class, $method)) as $method) {
            $handler->method($method)->willReturnCallback(
                static function () use ($method, &$calls, &$failed, $failOnceOn): void {
                    $calls[] = $method;

                    if (in_array($method, $failOnceOn, true) && !isset($failed[$method])) {
                        $failed[$method] = true;

                        throw new IllegalTransitionException('cancelled', $method, []);
                    }
                },
            );
        }

        return $handler;
    }

    private function applier(OrderTransactionStateHandler $handler, string $state): TransactionStateApplier
    {
        $stateEntity = new StateMachineStateEntity();
        $stateEntity->setId('0191aaaabbbbccccddddeeeeffff0001');
        $stateEntity->setTechnicalName($state);

        $transaction = new OrderTransactionEntity();
        $transaction->setId(self::TRANSACTION_ID);
        $transaction->setStateMachineState($stateEntity);

        $repository = $this->createStub(EntityRepository::class);
        $repository->method('search')->willReturnCallback(
            static fn (Criteria $criteria, Context $context) => new EntitySearchResult(
                'order_transaction',
                1,
                new OrderTransactionCollection([$transaction]),
                null,
                $criteria,
                $context,
            ),
        );

        $logger = new EnhancedLogger(new NullLogger());

        return new TransactionStateApplier(
            $handler,
            $repository,
            new GatewayStateVerifier([], $repository, $logger),
            $logger,
        );
    }
}
