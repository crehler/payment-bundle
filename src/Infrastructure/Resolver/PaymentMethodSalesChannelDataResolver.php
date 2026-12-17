<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Infrastructure\Resolver;

use Crehler\PaymentBundle\Application\Port\Driven\CardFormPublicKeyProviderPort;
use Crehler\PaymentBundle\Domain\Enum\PaymentType;
use Crehler\PaymentBundle\Infrastructure\Configuration\PaymentBundleConfigService;
use Crehler\PaymentBundle\Infrastructure\Consent\GatewayConsentResolver;
use Crehler\PaymentBundle\Infrastructure\Extension\PaymentMethodExtension;
use Crehler\PaymentBundle\Infrastructure\Struct\PaymentMethodContractStruct;
use Shopware\Core\Checkout\Payment\PaymentMethodEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

use function trim;

/**
 * Adds the sales-channel facts to crPaymentContract: gateway consent, embedCardForm,
 * blikInputPosition, waitingTimeMs and the card form public key.
 *
 * Same sources as the storefront page extensions (GatewayConsentResolver,
 * PaymentBundleConfigService), so the storefront and headless clients cannot diverge.
 *
 * No I/O per method: system config is memoized per sales channel for the request and
 * consent providers return static clauses. Methods without a Crehler contract are skipped.
 */
final readonly class PaymentMethodSalesChannelDataResolver
{
    /**
     * @param iterable<CardFormPublicKeyProviderPort> $cardFormPublicKeyProviders
     */
    public function __construct(
        private PaymentMethodContractResolver $contractResolver,
        private GatewayConsentResolver $consentResolver,
        private PaymentBundleConfigService $bundleConfigService,
        #[AutowireIterator(CardFormPublicKeyProviderPort::class)]
        private iterable $cardFormPublicKeyProviders,
    ) {
    }

    /**
     * Attaches the enriched contract to the entity and returns it; null for methods that
     * are not served by a Crehler handler.
     */
    public function enrich(PaymentMethodEntity $paymentMethod, SalesChannelContext $context): ?PaymentMethodContractStruct
    {
        $contract = $paymentMethod->getExtension(PaymentMethodExtension::EXTENSION_NAME);

        if (!$contract instanceof PaymentMethodContractStruct) {
            $contract = $this->contractResolver->resolve($paymentMethod);
        }

        if ($contract === null) {
            return null;
        }

        $salesChannelId = $context->getSalesChannelId();
        $embedCardForm = $contract->type === PaymentType::CARD
            ? $this->bundleConfigService->isEmbedCardFormEnabled($paymentMethod, $salesChannelId)
            : null;

        $enriched = $contract->withSalesChannelData(
            consent: $this->consentResolver->resolve($paymentMethod, $context),
            embedCardForm: $embedCardForm,
            blikInputPosition: $contract->type === PaymentType::BLIK
                ? $this->bundleConfigService->getBlikInputPosition($paymentMethod, $salesChannelId)
                : null,
            waitingTimeMs: $this->bundleConfigService->getWaitingTimeMs($paymentMethod, $salesChannelId),
            cardFormPublicKey: $embedCardForm === true
                ? $this->resolveCardFormPublicKey($paymentMethod->getHandlerIdentifier(), $salesChannelId)
                : null,
        );

        $paymentMethod->addExtension(PaymentMethodExtension::EXTENSION_NAME, $enriched);

        return $enriched;
    }

    private function resolveCardFormPublicKey(string $handlerIdentifier, string $salesChannelId): ?string
    {
        foreach ($this->cardFormPublicKeyProviders as $provider) {
            if (!$provider->supports($handlerIdentifier)) {
                continue;
            }

            $key = trim((string) $provider->getPublicKey($salesChannelId));

            return $key === '' ? null : $key;
        }

        return null;
    }
}
