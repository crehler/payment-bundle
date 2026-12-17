<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Infrastructure\StoreApi\OrderPaymentReopen;

use Crehler\PaymentBundle\Application\Service\PaymentRetry\OrderPaymentReopenStatus;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\System\SalesChannel\StoreApiResponse;

/**
 * Body: {"orderId": "...", "status": "reopened"|"already_editable", "apiAlias": "cr_payment_order_reopen"}.
 *
 * @property ArrayStruct<string, string> $object
 */
final class OrderPaymentReopenRouteResponse extends StoreApiResponse
{
    public const API_ALIAS = 'cr_payment_order_reopen';

    public function __construct(string $orderId, OrderPaymentReopenStatus $status)
    {
        parent::__construct(new ArrayStruct([
            'orderId' => $orderId,
            'status' => $status->value,
        ], self::API_ALIAS));
    }

    public function getOrderId(): string
    {
        return $this->object->get('orderId');
    }

    public function getStatus(): OrderPaymentReopenStatus
    {
        return OrderPaymentReopenStatus::from($this->object->get('status'));
    }
}
