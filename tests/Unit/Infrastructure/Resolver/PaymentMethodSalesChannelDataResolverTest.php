<?php

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

declare(strict_types=1);

namespace Crehler\PaymentBundle\Tests\Unit\Infrastructure\Resolver;

use Crehler\PaymentBundle\Application\Port\Driven\CardFormPublicKeyProviderPort;
use Crehler\PaymentBundle\Infrastructure\Configuration\PaymentBundleConfigService;
use Crehler\PaymentBundle\Infrastructure\Consent\GatewayConsentResolver;
use Crehler\PaymentBundle\Infrastructure\Extension\PaymentMethodExtension;
use Crehler\PaymentBundle\Infrastructure\Port\ConsentProvider;
use Crehler\PaymentBundle\Infrastructure\Resolver\{PaymentMethodContractResolver, PaymentMethodSalesChannelDataResolver};
use Crehler\PaymentBundle\Infrastructure\Struct\{ConsentStruct, PaymentMethodContractStruct};
use Crehler\PaymentBundle\Tests\Unit\Fixture\{BlikFixtureHandler, CardFixtureHandler, FixturePaymentPlugin, ForeignFixtureHandler, WalletFixtureHandler};
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Payment\PaymentMethodEntity;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\Test\Generator;
use Shopware\Core\Test\Stub\SystemConfigService\StaticSystemConfigService;

/**
 * The sales-channel part of crPaymentContract must carry the same values the storefront
 * page extensions show (same config domain, same consent provider), limited to the method
 * types they apply to.
 */
final class PaymentMethodSalesChannelDataResolverTest extends TestCase
{
    private SalesChannelContext $context;

    protected function setUp(): void
    {
        $this->context = Generator::generateSalesChannelContext();
    }

    public function testBlikGetsInputPositionWaitingTimeAndConsent(): void
    {
        $method = $this->paymentMethod(BlikFixtureHandler::class);

        $contract = $this->resolver([
            'FixturePaymentPlugin.config.crPaymentBlikInputPosition' => 'separate',
            'FixturePaymentPlugin.config.crPaymentWaitingTime' => 60,
        ])->enrich($method, $this->context);

        self::assertNotNull($contract);
        self::assertSame('separate', $contract->blikInputPosition);
        self::assertSame(60000, $contract->waitingTimeMs);
        self::assertNull($contract->embedCardForm, 'embedCardForm applies to card methods only');
        self::assertNull($contract->cardFormPublicKey);
        self::assertSame('Fixture clause', $contract->consent?->content);
        self::assertSame($contract, $method->getExtension(PaymentMethodExtension::EXTENSION_NAME));
    }

    public function testCardWithEmbeddedFormGetsThePublicKey(): void
    {
        $contract = $this->resolver([
            'FixturePaymentPlugin.config.crPaymentEmbedCardForm' => true,
        ], ' PUBLIC-KEY ')->enrich($this->paymentMethod(CardFixtureHandler::class), $this->context);

        self::assertNotNull($contract);
        self::assertTrue($contract->embedCardForm);
        self::assertSame('PUBLIC-KEY', $contract->cardFormPublicKey);
        self::assertNull($contract->blikInputPosition, 'blikInputPosition applies to BLIK only');
    }

    public function testCardWithoutEmbeddedFormDoesNotPublishTheKey(): void
    {
        $contract = $this->resolver([], 'PUBLIC-KEY')
            ->enrich($this->paymentMethod(CardFixtureHandler::class), $this->context);

        self::assertNotNull($contract);
        self::assertFalse($contract->embedCardForm);
        self::assertNull($contract->cardFormPublicKey);
    }

    public function testKeepsTheHandlerContractAndFallsBackToTheDefaultWaitingTime(): void
    {
        $method = $this->paymentMethod(WalletFixtureHandler::class);
        $method->addExtension(
            PaymentMethodExtension::EXTENSION_NAME,
            (new PaymentMethodContractResolver())->resolve($method) ?? self::fail('wallet fixture must resolve'),
        );

        $contract = $this->resolver([])->enrich($method, $this->context);

        self::assertNotNull($contract);
        self::assertTrue($contract->usesGatewayChannels);
        self::assertSame(120000, $contract->waitingTimeMs);
    }

    public function testIgnoresMethodsNotServedByACrehlerHandler(): void
    {
        $method = $this->paymentMethod(ForeignFixtureHandler::class);

        self::assertNull($this->resolver([])->enrich($method, $this->context));
        self::assertFalse($method->hasExtension(PaymentMethodExtension::EXTENSION_NAME));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function resolver(array $config, ?string $publicKey = null): PaymentMethodSalesChannelDataResolver
    {
        $consentProvider = new class implements ConsentProvider {
            public function supportsPaymentMethod(PaymentMethodEntity $paymentMethodEntity): bool
            {
                return true;
            }

            public function getConsent(PaymentMethodEntity $paymentMethodEntity, SalesChannelContext $context): ?ConsentStruct
            {
                return new ConsentStruct(content: 'Fixture clause', locale: 'pl-PL');
            }
        };

        $keyProvider = new class($publicKey) implements CardFormPublicKeyProviderPort {
            public function __construct(private readonly ?string $publicKey)
            {
            }

            public function supports(string $handlerIdentifier): bool
            {
                return $handlerIdentifier === CardFixtureHandler::class;
            }

            public function getPublicKey(?string $salesChannelId): ?string
            {
                return $this->publicKey;
            }
        };

        return new PaymentMethodSalesChannelDataResolver(
            new PaymentMethodContractResolver(),
            new GatewayConsentResolver([$consentProvider]),
            new PaymentBundleConfigService(
                new StaticSystemConfigService($config),
                ['FixturePaymentPlugin' => FixturePaymentPlugin::class],
            ),
            [$keyProvider],
        );
    }

    private function paymentMethod(string $handlerIdentifier): PaymentMethodEntity
    {
        $method = new PaymentMethodEntity();
        $method->setId(Uuid::randomHex());
        $method->setHandlerIdentifier($handlerIdentifier);

        return $method;
    }
}
