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
 * Answer of {@see PaymentReopenLock}: may the in_progress attempt be cancelled now?
 */
final readonly class PaymentReopenVerdict
{
    private function __construct(
        public bool $allowed,
        public bool $paidAtGateway,
        public int $retryAfterSeconds,
    ) {
    }

    public static function allowed(): self
    {
        return new self(allowed: true, paidAtGateway: false, retryAfterSeconds: 0);
    }

    public static function stillPending(int $retryAfterSeconds): self
    {
        return new self(allowed: false, paidAtGateway: false, retryAfterSeconds: $retryAfterSeconds);
    }

    public static function paidAtGateway(): self
    {
        return new self(allowed: false, paidAtGateway: true, retryAfterSeconds: 0);
    }
}
