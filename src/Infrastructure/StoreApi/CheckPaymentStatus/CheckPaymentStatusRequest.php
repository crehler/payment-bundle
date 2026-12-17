<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Infrastructure\StoreApi\CheckPaymentStatus;

final readonly class CheckPaymentStatusRequest
{
    public function __construct(
        public string $orderId,
        public bool $reconcile = false,
    ) {
    }
}
