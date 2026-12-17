<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Infrastructure\Storefront\Blik;

use Crehler\PaymentBundle\Application\Service\BlikAuthorizeService;
use Crehler\PaymentBundle\Application\Service\Security\OrderOwnershipGuard;
use Crehler\PaymentBundle\Infrastructure\Configuration\PaymentBundleConfigService;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionEntity;
use Shopware\Core\PlatformRequest;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\StorefrontController;
use Shopware\Storefront\Page\Checkout\Confirm\CheckoutConfirmPageLoader;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

use function is_string;
use function preg_match;
use function str_starts_with;

#[Route(defaults: ['_routeScope' => ['storefront']])]
final class BlikPaymentAuthorizeRoute extends StorefrontController
{
    public function __construct(
        private readonly CheckoutConfirmPageLoader $finishPageLoader,
        private readonly BlikAuthorizeService $blikAuthorizeService,
        private readonly OrderOwnershipGuard $orderOwnershipGuard,
        private readonly PaymentBundleConfigService $bundleConfigService,
    ) {
    }

    #[Route(
        path: '/cr/blik/authorize',
        name: 'frontend.cr.blik.authorize',
        // Per-transaction BLIK state of the customer's order — never cached.
        defaults: [PlatformRequest::ATTRIBUTE_NO_STORE => true],
        methods: ['GET']
    )]
    public function handle(Request $request, SalesChannelContext $salesChannelContext): Response
    {
        $transactionId = $request->query->get('transactionId');

        if (!is_string($transactionId) || !preg_match('/^[0-9a-fA-F]{32}$/', $transactionId)) {
            throw new NotFoundHttpException();
        }

        // The browser navigates to $target on success (window.location.href); only allow
        // same-origin relative paths so a crafted ?target=https://evil.com can't hijack it.
        $target = $this->sanitizeInternalTarget($request->query->get('target'));
        // Set when the code was already entered + authorized on checkout — the page then
        // skips the code-entry phase and polls the payment status directly.
        $authorized = $request->query->getBoolean('authorized');

        $orderTransaction = $this->blikAuthorizeService->execute(
            orderTransactionId: $transactionId,
            context: $salesChannelContext->getContext()
        );

        // Object-level authorization: the transaction's order must belong to the
        // current customer + sales channel. Respond 404 (not 403) so a foreign
        // transaction id cannot be used to confirm existence / read order data.
        if ($orderTransaction === null
            || !$this->orderOwnershipGuard->isTransactionOwnedByContext($orderTransaction, $salesChannelContext)
        ) {
            throw new NotFoundHttpException();
        }

        $page = $this->finishPageLoader->load(request: $request, context: $salesChannelContext);

        $page->addExtension('order_transaction', $orderTransaction);

        return $this->renderStorefront(
            view: '@CrehlerPaymentBundle/storefront/page/authorize-blik-payment/index.html.twig',
            parameters: [
                'page' => $page,
                'target' => $target,
                'authorized' => $authorized,
                'waitingTimeMs' => $this->resolveWaitingTimeMs($orderTransaction, $salesChannelContext),
            ]
        );
    }

    /**
     * How long this page polls before it gives up, from the provider's shared config.
     * The transaction's own payment method is authoritative; the session context is a
     * fallback for a transaction loaded without that association.
     */
    private function resolveWaitingTimeMs(
        OrderTransactionEntity $orderTransaction,
        SalesChannelContext $salesChannelContext,
    ): int {
        $salesChannelId = $salesChannelContext->getSalesChannelId();
        $handlerIdentifier = $orderTransaction->getPaymentMethod()?->getHandlerIdentifier();

        if ($handlerIdentifier === null) {
            return $this->bundleConfigService->getWaitingTimeMs(
                $salesChannelContext->getPaymentMethod(),
                $salesChannelId,
            );
        }

        return $this->bundleConfigService->getWaitingTimeMsForHandler($handlerIdentifier, $salesChannelId);
    }

    /**
     * Accept $target only when it is a same-origin relative path. Rejects absolute URLs,
     * protocol-relative ("//evil") and backslash ("/\evil") forms used for open redirects.
     */
    private function sanitizeInternalTarget(?string $target): ?string
    {
        if ($target === null || $target === '' || !str_starts_with($target, '/')) {
            return null;
        }

        if (str_starts_with($target, '//') || str_starts_with($target, '/\\')) {
            return null;
        }

        return $target;
    }
}
