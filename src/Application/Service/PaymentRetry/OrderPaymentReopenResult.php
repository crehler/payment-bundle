<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Application\Service\PaymentRetry;

/**
 * Outcome of {@see OrderPaymentReopenService::reopen()}. retryAfterSeconds is set only for
 * {@see OrderPaymentReopenStatus::StillPending}.
 */
final readonly class OrderPaymentReopenResult
{
    public function __construct(
        public OrderPaymentReopenStatus $status,
        public int $retryAfterSeconds = 0,
    ) {
    }
}
