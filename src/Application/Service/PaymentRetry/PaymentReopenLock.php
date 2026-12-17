<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Application\Service\PaymentRetry;

use Crehler\PaymentBundle\Application\Service\GatewayStateVerifier;
use Crehler\PaymentBundle\Infrastructure\Configuration\PaymentBundleConfigService;
use Psr\Clock\ClockInterface;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

use function ceil;
use function max;

/**
 * Time lock on reopening an in_progress payment.
 *
 * Cancelling an in_progress attempt while the customer can still approve it (BLIK in the bank
 * app, a pending bank transfer) opens the door to a double payment: the customer pays again
 * with another method and the first payment is confirmed a moment later. So a reopen is
 * allowed only when:
 *  - the gateway confirms a terminal failure (declined, expired, cancelled) — immediately, or
 *  - the configured confirmation window (crPaymentWaitingTime, same value the storefront and
 *    crPaymentContract.waitingTimeMs use) has elapsed since the attempt started,
 * and never when the gateway reports the payment as paid (paid at the gateway, not booked yet —
 * the notification is on its way; a reopen would charge the customer twice).
 *
 * The attempt start is the latest write on the transaction (updatedAt, else createdAt): a retry
 * of the same transaction (edit-order → handle-payment) moves it back to in_progress, and the
 * window must restart with it. A later write only makes the lock longer, never shorter.
 */
final readonly class PaymentReopenLock
{
    public function __construct(
        private GatewayStateVerifier $gatewayStateVerifier,
        private PaymentBundleConfigService $bundleConfigService,
        private ClockInterface $clock,
    ) {
    }

    public function evaluate(OrderTransactionEntity $transaction, SalesChannelContext $context): PaymentReopenVerdict
    {
        $gatewayStatus = $this->gatewayStateVerifier->status($transaction->getId(), $context->getContext());

        if ($gatewayStatus?->isPaid === true || $gatewayStatus?->isPaidNotBooked === true) {
            return PaymentReopenVerdict::paidAtGateway();
        }

        if ($gatewayStatus?->hasFailed() === true) {
            return PaymentReopenVerdict::allowed();
        }

        $remainingMs = $this->remainingWaitingTimeMs($transaction, $context);

        return $remainingMs > 0
            ? PaymentReopenVerdict::stillPending((int) ceil($remainingMs / 1000))
            : PaymentReopenVerdict::allowed();
    }

    private function remainingWaitingTimeMs(OrderTransactionEntity $transaction, SalesChannelContext $context): int
    {
        $handlerIdentifier = $transaction->getPaymentMethod()?->getHandlerIdentifier() ?? '';
        $waitingTimeMs = $this->bundleConfigService->getWaitingTimeMsForHandler(
            $handlerIdentifier,
            $context->getSalesChannelId(),
        );

        $startedAt = $transaction->getUpdatedAt() ?? $transaction->getCreatedAt();

        if ($startedAt === null) {
            // No timestamp at all cannot prove the window elapsed — keep the lock.
            return $waitingTimeMs;
        }

        $nowMs = (int) $this->clock->now()->format('Uv');
        $startedAtMs = (int) $startedAt->format('Uv');

        return max(0, $startedAtMs + $waitingTimeMs - $nowMs);
    }
}
