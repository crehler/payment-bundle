<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Infrastructure\StoreApi\Blik;

use Shopware\Core\PlatformRequest;
use Symfony\Component\HttpFoundation\Request;

use function in_array;
use function is_array;

/**
 * Decides which `redirectUrl` a BLIK route returns.
 *
 * The payment handler always answers a submitted BLIK code with the Storefront waiting page
 * (frontend.cr.blik.authorize), which a headless client cannot render. For a genuine Store API
 * call the client supplied its own finish/error URLs, so those are returned instead — the
 * client shows its own waiting view and polls POST /store-api/cr/payment/check.
 *
 * Storefront proxies (frontend.cr.payment.blik*) call the same route with a storefront-scoped
 * request and keep the handler URL, so the Storefront flow is unchanged.
 */
final readonly class BlikStoreApiRedirectResolver
{
    public function resolve(
        Request $request,
        bool $success,
        ?string $handlerRedirectUrl,
        ?string $finishUrl,
        ?string $errorUrl,
    ): ?string {
        if (!$this->isStoreApiRequest($request)) {
            return $handlerRedirectUrl;
        }

        if ($success) {
            return $finishUrl ?? $handlerRedirectUrl;
        }

        return $errorUrl;
    }

    private function isStoreApiRequest(Request $request): bool
    {
        $scope = $request->attributes->get(PlatformRequest::ATTRIBUTE_ROUTE_SCOPE, []);

        return is_array($scope) && in_array('store-api', $scope, true);
    }
}
