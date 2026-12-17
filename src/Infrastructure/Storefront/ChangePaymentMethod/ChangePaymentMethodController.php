<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Infrastructure\Storefront\ChangePaymentMethod;

use Crehler\PaymentBundle\Application\Service\PaymentRetry\{OrderPaymentReopenService, OrderPaymentReopenStatus};
use Shopware\Core\PlatformRequest;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\StorefrontController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Guarded "change payment method / retry" redirect.
 *
 * Reopens an abandoned in_progress payment attempt and forwards to edit-order, where Shopware
 * would otherwise refuse to change the method. The guard (ownership, sales channel, only
 * in_progress is touched) lives in {@see OrderPaymentReopenService}, shared with the Store API
 * route store-api.cr.payment.order.reopen.
 */
#[Route(defaults: ['_routeScope' => ['storefront']])]
final class ChangePaymentMethodController extends StorefrontController
{
    public function __construct(
        private readonly OrderPaymentReopenService $reopenService,
    ) {
    }

    #[Route(
        path: '/account/order/cr-change-payment/{orderId}',
        name: 'frontend.cr.payment.change-method',
        defaults: [
            PlatformRequest::ATTRIBUTE_LOGIN_REQUIRED => true,
            PlatformRequest::ATTRIBUTE_LOGIN_REQUIRED_ALLOW_GUEST => true,
            PlatformRequest::ATTRIBUTE_NO_STORE => true,
        ],
        requirements: ['orderId' => '[0-9a-fA-F]{32}'],
        methods: ['GET'],
    )]
    public function changePaymentMethod(string $orderId, SalesChannelContext $context): Response
    {
        if ($context->getCustomer() === null) {
            // _loginRequired already guarantees this; defensive fallback.
            return $this->redirectToRoute('frontend.account.login');
        }

        $result = $this->reopenService->reopen($orderId, $context);

        return match ($result->status) {
            // 404 (not 403) so we don't reveal whether someone else's order id exists.
            OrderPaymentReopenStatus::NotFound => throw new NotFoundHttpException(),
            OrderPaymentReopenStatus::NotEditable => $this->notEditable(),
            OrderPaymentReopenStatus::StillPending => $this->stillPending($result->retryAfterSeconds),
            OrderPaymentReopenStatus::Reopened,
            OrderPaymentReopenStatus::AlreadyEditable => $this->redirectToRoute(
                'frontend.account.edit-order.page',
                ['orderId' => $orderId],
            ),
        };
    }

    private function notEditable(): Response
    {
        $this->addFlash(self::DANGER, $this->trans('payment.changeMethod.notEditable'));

        return $this->redirectToRoute('frontend.account.order.page');
    }

    /**
     * The gateway may still confirm the attempt — cancelling it now risks a double payment.
     */
    private function stillPending(int $retryAfterSeconds): Response
    {
        $this->addFlash(self::WARNING, $this->trans('payment.changeMethod.stillPending', [
            '%seconds%' => $retryAfterSeconds,
        ]));

        return $this->redirectToRoute('frontend.account.order.page');
    }
}
