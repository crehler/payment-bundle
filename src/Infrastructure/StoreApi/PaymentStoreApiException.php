<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Infrastructure\StoreApi;

use Shopware\Core\Framework\HttpException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Client-facing Store API errors of the bundle, rendered by Shopware in the standard
 * `{"errors": [{"status", "code", "detail"}]}` envelope so headless clients can switch on `code`.
 */
final class PaymentStoreApiException extends HttpException
{
    public const SAVED_CARD_NOT_FOUND = 'CREHLER_PAYMENT__SAVED_CARD_NOT_FOUND';

    public const ORDER_NOT_FOUND = 'CREHLER_PAYMENT__ORDER_NOT_FOUND';

    public const PAYMENT_NOT_REOPENABLE = 'CREHLER_PAYMENT__PAYMENT_NOT_REOPENABLE';

    public const PAYMENT_STILL_PENDING = 'CREHLER_PAYMENT__PAYMENT_STILL_PENDING';

    public static function savedCardNotFound(string $id): self
    {
        return new self(
            Response::HTTP_NOT_FOUND,
            self::SAVED_CARD_NOT_FOUND,
            'Saved card "{{ id }}" not found.',
            ['id' => $id],
        );
    }

    public static function orderNotFound(string $orderId): self
    {
        return new self(
            Response::HTTP_NOT_FOUND,
            self::ORDER_NOT_FOUND,
            'Order "{{ orderId }}" not found.',
            ['orderId' => $orderId],
        );
    }

    public static function paymentNotReopenable(string $orderId): self
    {
        return new self(
            Response::HTTP_CONFLICT,
            self::PAYMENT_NOT_REOPENABLE,
            'The payment of order "{{ orderId }}" is already processed (paid, authorized or refunded) and cannot be changed.',
            ['orderId' => $orderId],
        );
    }

    /**
     * The in_progress attempt may still be confirmed by the gateway. `meta.parameters.retryAfterSeconds`
     * tells the client when to offer the retry again (or poll /cr/payment/check with reconcile=true).
     */
    public static function paymentStillPending(string $orderId, int $retryAfterSeconds): self
    {
        return new self(
            Response::HTTP_CONFLICT,
            self::PAYMENT_STILL_PENDING,
            'The payment of order "{{ orderId }}" may still be confirmed by the payment provider. Retry in {{ retryAfterSeconds }} seconds.',
            ['orderId' => $orderId, 'retryAfterSeconds' => $retryAfterSeconds],
        );
    }
}
