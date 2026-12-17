<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Infrastructure\Consent;

use Crehler\PaymentBundle\Infrastructure\Port\ConsentProvider;
use Crehler\PaymentBundle\Infrastructure\Struct\ConsentStruct;
use Shopware\Core\Checkout\Payment\PaymentMethodEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Single place that asks the provider {@see ConsentProvider}s for the gateway consent of a
 * payment method. Used for server-side validation of the acceptance (BLIK route) and as the
 * data source for exposing the consent to headless clients (payment method extension).
 */
final readonly class GatewayConsentResolver
{
    /**
     * @param iterable<ConsentProvider> $consentProviders
     */
    public function __construct(
        #[AutowireIterator(ConsentProvider::class)]
        private iterable $consentProviders,
    ) {
    }

    public function resolve(PaymentMethodEntity $paymentMethod, SalesChannelContext $context): ?ConsentStruct
    {
        foreach ($this->consentProviders as $provider) {
            if ($provider->supportsPaymentMethod($paymentMethod)) {
                return $provider->getConsent($paymentMethod, $context);
            }
        }

        return null;
    }

    public function requiresAcceptance(PaymentMethodEntity $paymentMethod, SalesChannelContext $context): bool
    {
        return $this->resolve($paymentMethod, $context)?->requiresAcceptance === true;
    }
}
