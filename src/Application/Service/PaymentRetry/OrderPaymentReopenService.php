<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Application\Service\PaymentRetry;

use Crehler\PaymentBundle\Shared\EnhancedLogger;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\{OrderTransactionEntity, OrderTransactionStateHandler, OrderTransactionStates};
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\StateMachine\Exception\IllegalTransitionException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function in_array;

/**
 * Reopens an abandoned payment attempt so the customer can change the payment method / retry.
 *
 * When a customer is sent to an external gateway (or is mid-BLIK), the order transaction is
 * left in `in_progress`. Shopware refuses to change the payment method of such an order
 * (in_progress is not in OrderService::ALLOWED_TRANSACTION_STATES) — for the Storefront
 * edit-order page as well as for POST /store-api/order/payment.
 *
 * Guarded instead of a raw "set status by order id":
 *  - the order must belong to the context customer (guests included) and to this sales channel;
 *  - ONLY an `in_progress` transaction is touched — paid / refunded / authorized states are never
 *    reopened; already-editable states are passed straight through;
 *  - an in_progress attempt the gateway may still confirm is left alone ({@see PaymentReopenLock}:
 *    confirmation window not elapsed and no gateway failure, or paid at the gateway).
 *
 * Shared by the Storefront action (frontend.cr.payment.change-method) and the Store API route
 * (store-api.cr.payment.order.reopen).
 */
final readonly class OrderPaymentReopenService
{
    /**
     * Transaction states from which Shopware already allows changing the payment method
     * (mirror of OrderService::ALLOWED_TRANSACTION_STATES).
     */
    private const EDITABLE_STATES = [
        OrderTransactionStates::STATE_OPEN,
        OrderTransactionStates::STATE_CANCELLED,
        OrderTransactionStates::STATE_REMINDED,
        OrderTransactionStates::STATE_FAILED,
        OrderTransactionStates::STATE_CHARGEBACK,
        OrderTransactionStates::STATE_UNCONFIRMED,
    ];

    public function __construct(
        #[Autowire(service: 'order.repository')]
        private EntityRepository $orderRepository,
        private OrderTransactionStateHandler $transactionStateHandler,
        private PaymentReopenLock $reopenLock,
        private EnhancedLogger $logger,
    ) {
    }

    public function reopen(string $orderId, SalesChannelContext $context): OrderPaymentReopenResult
    {
        $customer = $context->getCustomer();
        $order = $customer !== null ? $this->loadOrder($orderId, $context) : null;

        // Ownership + sales-channel guard; callers answer 404 so ids cannot be probed.
        if ($order === null || $order->getOrderCustomer()?->getCustomerId() !== $customer?->getId()) {
            $this->logger->warning('Payment reopen denied: order missing or not owned by customer', [
                'orderId' => $orderId,
                'customerId' => $customer?->getId(),
            ]);

            return new OrderPaymentReopenResult(OrderPaymentReopenStatus::NotFound);
        }

        $transaction = $this->resolveCurrentTransaction($order);
        $state = $transaction?->getStateMachineState()?->getTechnicalName();

        if ($transaction === null || $state === null || in_array($state, self::EDITABLE_STATES, true)) {
            return new OrderPaymentReopenResult(OrderPaymentReopenStatus::AlreadyEditable);
        }

        if ($state !== OrderTransactionStates::STATE_IN_PROGRESS) {
            return new OrderPaymentReopenResult(OrderPaymentReopenStatus::NotEditable);
        }

        $verdict = $this->reopenLock->evaluate($transaction, $context);

        if ($verdict->paidAtGateway) {
            $this->logger->warning('Payment reopen refused: gateway reports the payment as paid', [
                'orderId' => $orderId,
                'transactionId' => $transaction->getId(),
            ]);

            return new OrderPaymentReopenResult(OrderPaymentReopenStatus::NotEditable);
        }

        if (!$verdict->allowed) {
            return new OrderPaymentReopenResult(OrderPaymentReopenStatus::StillPending, $verdict->retryAfterSeconds);
        }

        return new OrderPaymentReopenResult(
            $this->moveToEditableState($transaction->getId(), $context)
                ? OrderPaymentReopenStatus::Reopened
                : OrderPaymentReopenStatus::NotEditable,
        );
    }

    private function loadOrder(string $orderId, SalesChannelContext $context): ?OrderEntity
    {
        $criteria = new Criteria([$orderId]);
        $criteria->setTitle('crehler-payment::order-payment-reopen');
        $criteria->addAssociation('orderCustomer');
        $criteria->addAssociation('primaryOrderTransaction.stateMachineState');
        $criteria->addAssociation('primaryOrderTransaction.paymentMethod');
        $criteria->addAssociation('transactions.stateMachineState');
        $criteria->addAssociation('transactions.paymentMethod');
        $criteria->addFilter(new EqualsFilter('salesChannelId', $context->getSalesChannelId()));
        $criteria->getAssociation('transactions')
            ->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING));

        return $this->orderRepository->search($criteria, $context->getContext())->getEntities()->first();
    }

    /**
     * The primary transaction, else the newest one. (The former controller took last() of a
     * DESC-sorted list — the OLDEST attempt — whenever the primary association was not loaded.)
     */
    private function resolveCurrentTransaction(OrderEntity $order): ?OrderTransactionEntity
    {
        return $order->getPrimaryOrderTransaction() ?? $order->getTransactions()?->first();
    }

    /**
     * Cancel is the right semantics for an abandoned attempt; reopen is a fallback should a
     * gateway expose a different state machine path.
     */
    private function moveToEditableState(string $transactionId, SalesChannelContext $context): bool
    {
        $ctx = $context->getContext();

        try {
            $this->transactionStateHandler->cancel($transactionId, $ctx);

            return true;
        } catch (IllegalTransitionException) {
            try {
                $this->transactionStateHandler->reopen($transactionId, $ctx);

                return true;
            } catch (IllegalTransitionException $e) {
                $this->logger->error('Could not move transaction to an editable state', [
                    'transactionId' => $transactionId,
                    'exception' => $e,
                ]);

                return false;
            }
        }
    }
}
