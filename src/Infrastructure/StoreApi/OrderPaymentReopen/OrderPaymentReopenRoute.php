<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Infrastructure\StoreApi\OrderPaymentReopen;

use Crehler\PaymentBundle\Application\Service\PaymentRetry\{OrderPaymentReopenService, OrderPaymentReopenStatus};
use Crehler\PaymentBundle\Infrastructure\StoreApi\OrderPaymentReopen\Abstract\AbstractOrderPaymentReopenRoute;
use Crehler\PaymentBundle\Infrastructure\StoreApi\PaymentStoreApiException;
use Shopware\Core\Framework\Plugin\Exception\DecorationPatternException;
use Shopware\Core\PlatformRequest;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Headless counterpart of frontend.cr.payment.change-method: reopens an abandoned in_progress
 * payment so the client can switch the method (POST /store-api/order/payment) and pay again
 * (POST /store-api/handle-payment) — core rejects both while the transaction is in_progress.
 */
#[Route(defaults: ['_routeScope' => ['store-api']])]
#[AsAlias(AbstractOrderPaymentReopenRoute::class)]
final class OrderPaymentReopenRoute extends AbstractOrderPaymentReopenRoute
{
    public function __construct(
        private readonly OrderPaymentReopenService $reopenService,
    ) {
    }

    public function getDecorated(): AbstractOrderPaymentReopenRoute
    {
        throw new DecorationPatternException(self::class);
    }

    #[Route(
        path: '/store-api/cr/payment/order/{orderId}/reopen',
        name: 'store-api.cr.payment.order.reopen',
        requirements: ['orderId' => '[0-9a-fA-F]{32}'],
        defaults: [
            PlatformRequest::ATTRIBUTE_LOGIN_REQUIRED => true,
            PlatformRequest::ATTRIBUTE_LOGIN_REQUIRED_ALLOW_GUEST => true,
            PlatformRequest::ATTRIBUTE_NO_STORE => true,
        ],
        methods: ['POST']
    )]
    public function reopen(string $orderId, SalesChannelContext $context): OrderPaymentReopenRouteResponse
    {
        $result = $this->reopenService->reopen($orderId, $context);

        return match ($result->status) {
            OrderPaymentReopenStatus::NotFound => throw PaymentStoreApiException::orderNotFound($orderId),
            OrderPaymentReopenStatus::NotEditable => throw PaymentStoreApiException::paymentNotReopenable($orderId),
            OrderPaymentReopenStatus::StillPending => throw PaymentStoreApiException::paymentStillPending($orderId, $result->retryAfterSeconds),
            OrderPaymentReopenStatus::Reopened,
            OrderPaymentReopenStatus::AlreadyEditable => new OrderPaymentReopenRouteResponse($orderId, $result->status),
        };
    }
}
