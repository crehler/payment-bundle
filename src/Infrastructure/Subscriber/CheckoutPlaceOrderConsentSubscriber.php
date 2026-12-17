<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Infrastructure\Subscriber;

use Crehler\PaymentBundle\Infrastructure\Consent\GatewayConsentResolver;
use Shopware\Core\Checkout\Cart\Extension\CheckoutPlaceOrderExtension;
use Shopware\Core\Framework\Api\Context\{AdminSalesChannelApiSource, SalesChannelApiSource};
use Shopware\Core\Framework\Extensions\ExtensionDispatcher;
use Shopware\Core\Framework\Validation\{DataValidationDefinition, DataValidator};
use Shopware\Core\Framework\Validation\Exception\ConstraintViolationException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Validator\Constraints\NotBlank;

use function is_scalar;

/**
 * Server-side gateway consent for every order placement.
 *
 * The gateway consent (payment provider regulations — GatewayConsentResolver, exposed as
 * crPaymentContract.consent) used to be enforced only by the `required` attribute of the
 * storefront checkbox, and not at all for headless clients: POST /store-api/checkout/order
 * placed a Tpay card / transfer order without it. The BLIK route validated it on its own.
 *
 * Hooked into the checkout.place-order extension point, the single path of the Storefront
 * confirm (OrderService::createOrder), POST /store-api/checkout/order and the BLIK route —
 * so every client is held to the same rule and receives the same error: 400
 * FRAMEWORK__CONSTRAINT_VIOLATION with source.pointer "/consent", before any order is written.
 *
 * The field is `consent` in the order request body, the same name as the storefront
 * checkbox and the BLIK route. Only contexts with SalesChannelApiSource are checked, which
 * includes every context built by SalesChannelContextFactory, also in background code. Orders
 * created by an administrator through the admin proxy
 * (AdminSalesChannelApiSource) or under any other source (e.g. SystemSource) are skipped:
 * nobody there can accept the customer's gateway regulations on their behalf, and the
 * customer accepts them when paying.
 */
#[Autoconfigure(tags: [['name' => 'kernel.event_subscriber']])]
final readonly class CheckoutPlaceOrderConsentSubscriber implements EventSubscriberInterface
{
    public const FIELD = 'consent';

    public function __construct(
        private GatewayConsentResolver $consentResolver,
        private DataValidator $dataValidator,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ExtensionDispatcher::pre(CheckoutPlaceOrderExtension::NAME) => 'validateGatewayConsent',
        ];
    }

    /**
     * @throws ConstraintViolationException
     */
    public function validateGatewayConsent(CheckoutPlaceOrderExtension $extension): void
    {
        $context = $extension->context;

        $source = $context->getContext()->getSource();

        if (!$source instanceof SalesChannelApiSource || $source instanceof AdminSalesChannelApiSource) {
            return;
        }

        if (!$this->consentResolver->requiresAcceptance($context->getPaymentMethod(), $context)) {
            return;
        }

        // Scalar only: consent[]=x must not satisfy NotBlank (same rule as the BLIK route).
        $value = $extension->data->get(self::FIELD);

        $definition = new DataValidationDefinition('crehler_payment.gateway_consent');
        $definition->add(self::FIELD, new NotBlank());

        $this->dataValidator->validate([self::FIELD => is_scalar($value) ? $value : null], $definition);
    }
}
