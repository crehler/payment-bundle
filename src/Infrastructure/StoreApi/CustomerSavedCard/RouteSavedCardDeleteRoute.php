<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Infrastructure\StoreApi\CustomerSavedCard;

use Crehler\PaymentBundle\Application\Service\StoredCardService;
use Crehler\PaymentBundle\Infrastructure\StoreApi\CustomerSavedCard\Abstract\AbstractSavedCardDeleteRoute;
use Crehler\PaymentBundle\Infrastructure\StoreApi\PaymentStoreApiException;
use Shopware\Core\Checkout\Customer\CustomerException;
use Shopware\Core\Framework\Plugin\Exception\DecorationPatternException;
use Shopware\Core\PlatformRequest;
use Shopware\Core\System\SalesChannel\{NoContentResponse, SalesChannelContext};
use Symfony\Component\DependencyInjection\Attribute\{AsAlias, Autoconfigure};
use Symfony\Component\Routing\Attribute\Route;

/**
 * Shared Store-API endpoint to delete a customer's stored card by its opaque id
 * (the `token` returned by GET /store-api/cr/payment/card-tokens).
 *
 * Ownership is enforced by {@see StoredCardService::deleteForCustomer()} (customer
 * + sales-channel scoped), so a hostile id cannot remove another customer's card.
 * Replaces the per-provider delete controllers that each re-implemented this check.
 */
#[Route(defaults: ['_routeScope' => ['store-api']])]
#[Autoconfigure(public: true)]
#[AsAlias(AbstractSavedCardDeleteRoute::class)]
class RouteSavedCardDeleteRoute extends AbstractSavedCardDeleteRoute
{
    public function __construct(
        private readonly StoredCardService $storedCardService,
    ) {
    }

    public function getDecorated(): AbstractSavedCardDeleteRoute
    {
        throw new DecorationPatternException(self::class);
    }

    #[Route(
        path: '/store-api/cr/payment/saved-card/{id}',
        name: 'store-api.cr.payment.saved-card.delete',
        requirements: ['id' => '[0-9a-fA-F]{32}'],
        defaults: [
            PlatformRequest::ATTRIBUTE_LOGIN_REQUIRED => true,
            PlatformRequest::ATTRIBUTE_NO_STORE => true,
        ],
        methods: ['DELETE']
    )]
    public function delete(string $id, SalesChannelContext $context): NoContentResponse
    {
        $customer = $context->getCustomer();

        // _loginRequired already rejects guests; defensive for direct PHP callers.
        if ($customer === null || $customer->getGuest()) {
            throw CustomerException::customerNotLoggedIn();
        }

        $deleted = $this->storedCardService->deleteForCustomer(
            id: $id,
            customerId: $customer->getId(),
            salesChannelId: $context->getSalesChannelId(),
            context: $context->getContext(),
        );

        // 404 (not 403) when the card is absent or not owned — avoids id enumeration.
        if (!$deleted) {
            throw PaymentStoreApiException::savedCardNotFound($id);
        }

        return new NoContentResponse();
    }
}
