<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Application\DTO\CheckPayment;

final readonly class CheckPaymentStatusRequestDTO
{
    public function __construct(
        public string $orderId,
    ) {
    }
}
