<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Infrastructure\StoreApi\Blik\Abstract;

use Crehler\PaymentBundle\Infrastructure\StoreApi\Blik\BlikPaymentRouteResponse;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;

abstract class AbstractBlikRetryPaymentRoute
{
    abstract public function pay(string $orderId, Request $request, SalesChannelContext $context): BlikPaymentRouteResponse;

    abstract public function getDecorated(): self;
}
