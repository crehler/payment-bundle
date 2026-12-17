<?php

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

declare(strict_types=1);

namespace Crehler\PaymentBundle\Tests\Unit\Infrastructure\Subscriber;

use Crehler\PaymentBundle\Infrastructure\Consent\GatewayConsentResolver;
use Crehler\PaymentBundle\Infrastructure\Port\ConsentProvider;
use Crehler\PaymentBundle\Infrastructure\Struct\ConsentStruct;
use Crehler\PaymentBundle\Infrastructure\Subscriber\CheckoutPlaceOrderConsentSubscriber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\Extension\CheckoutPlaceOrderExtension;
use Shopware\Core\Checkout\Payment\PaymentMethodEntity;
use Shopware\Core\Framework\Api\Context\{AdminSalesChannelApiSource, SalesChannelApiSource, SystemSource};
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Extensions\ExtensionDispatcher;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\Framework\Validation\DataValidator;
use Shopware\Core\Framework\Validation\Exception\ConstraintViolationException;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\Test\Generator;
use Shopware\Core\Test\TestDefaults;
use Symfony\Component\Validator\Validation;

/**
 * The gateway consent used to live only in the `required` attribute of a storefront
 * checkbox; POST /store-api/checkout/order placed a Tpay card / transfer order without it.
 * The check now sits on the order placement itself, so every client gets the same 400.
 */
final class CheckoutPlaceOrderConsentSubscriberTest extends TestCase
{
    public function testItListensOnTheOrderPlacementExtensionPointBeforeTheOrderIsWritten(): void
    {
        self::assertArrayHasKey(
            ExtensionDispatcher::pre(CheckoutPlaceOrderExtension::NAME),
            CheckoutPlaceOrderConsentSubscriber::getSubscribedEvents(),
        );
    }

    public function testAMissingConsentIsRejectedWithAPointerToTheField(): void
    {
        $subscriber = $this->subscriber(new ConsentStruct(content: 'Regulamin Tpay', locale: 'pl-PL'));

        try {
            $subscriber->validateGatewayConsent($this->extension([]));
            self::fail('Expected a constraint violation for the missing consent.');
        } catch (ConstraintViolationException $e) {
            self::assertCount(1, $e->getViolations());
            self::assertCount(1, $e->getViolations('/consent'));
        }
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function notAnAcceptance(): iterable
    {
        yield 'false' => [false];
        yield 'empty string' => [''];
        yield 'array' => [['on']];
    }

    #[DataProvider('notAnAcceptance')]
    public function testOnlyAScalarAcceptanceCounts(mixed $value): void
    {
        $subscriber = $this->subscriber(new ConsentStruct(content: 'Regulamin Tpay', locale: 'pl-PL'));

        $this->expectException(ConstraintViolationException::class);

        $subscriber->validateGatewayConsent($this->extension(['consent' => $value]));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function anAcceptance(): iterable
    {
        yield 'storefront checkbox' => ['on'];
        yield 'headless boolean' => [true];
    }

    #[DataProvider('anAcceptance')]
    public function testAnAcceptedConsentPlacesTheOrder(mixed $value): void
    {
        $this->expectNotToPerformAssertions();

        $this->subscriber(new ConsentStruct(content: 'Regulamin Tpay', locale: 'pl-PL'))
            ->validateGatewayConsent($this->extension(['consent' => $value]));
    }

    /**
     * A GDPR notice is shown, never ticked — nothing to accept.
     */
    public function testAnInformationalDisclosureIsNotRequired(): void
    {
        $this->expectNotToPerformAssertions();

        $this->subscriber(new ConsentStruct(content: 'RODO', locale: 'pl-PL', requiresAcceptance: false))
            ->validateGatewayConsent($this->extension([]));
    }

    public function testAMethodWithoutAGatewayConsentIsNotRequired(): void
    {
        $this->expectNotToPerformAssertions();

        $this->subscriber(null)->validateGatewayConsent($this->extension([]));
    }

    /**
     * The merchant creating an order in the administration cannot accept the customer's
     * gateway regulations; the customer accepts them when paying.
     */
    public function testAnAdministratorOrderThroughTheAdminProxyIsNotBlocked(): void
    {
        $this->expectNotToPerformAssertions();

        $adminContext = new Context(new AdminSalesChannelApiSource(TestDefaults::SALES_CHANNEL, Context::createDefaultContext()));

        $this->subscriber(new ConsentStruct(content: 'Regulamin Tpay', locale: 'pl-PL'))
            ->validateGatewayConsent($this->extension([], Generator::generateSalesChannelContext(baseContext: $adminContext)));
    }

    public function testAnOrderPlacedUnderASystemSourceIsNotBlocked(): void
    {
        $this->expectNotToPerformAssertions();

        $systemContext = new Context(new SystemSource());

        $this->subscriber(new ConsentStruct(content: 'Regulamin Tpay', locale: 'pl-PL'))
            ->validateGatewayConsent($this->extension([], Generator::generateSalesChannelContext(baseContext: $systemContext)));
    }

    private function subscriber(?ConsentStruct $consent): CheckoutPlaceOrderConsentSubscriber
    {
        $provider = new class ($consent) implements ConsentProvider {
            public function __construct(private readonly ?ConsentStruct $consent)
            {
            }

            public function supportsPaymentMethod(PaymentMethodEntity $paymentMethodEntity): bool
            {
                return true;
            }

            public function getConsent(PaymentMethodEntity $paymentMethodEntity, SalesChannelContext $context): ?ConsentStruct
            {
                return $this->consent;
            }
        };

        return new CheckoutPlaceOrderConsentSubscriber(
            new GatewayConsentResolver([$provider]),
            new DataValidator(Validation::createValidator()),
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function extension(array $data, ?SalesChannelContext $context = null): CheckoutPlaceOrderExtension
    {
        return new CheckoutPlaceOrderExtension(
            new Cart('token'),
            $context ?? Generator::generateSalesChannelContext(
                baseContext: new Context(new SalesChannelApiSource(TestDefaults::SALES_CHANNEL)),
            ),
            new RequestDataBag($data),
        );
    }
}
