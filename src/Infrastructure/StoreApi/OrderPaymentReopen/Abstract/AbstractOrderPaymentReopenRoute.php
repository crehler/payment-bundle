<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Infrastructure\StoreApi\OrderPaymentReopen\Abstract;

use Crehler\PaymentBundle\Infrastructure\StoreApi\OrderPaymentReopen\OrderPaymentReopenRouteResponse;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

abstract class AbstractOrderPaymentReopenRoute
{
    abstract public function getDecorated(): self;

    abstract public function reopen(string $orderId, SalesChannelContext $context): OrderPaymentReopenRouteResponse;
}
