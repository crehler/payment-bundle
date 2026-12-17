<?php

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

declare(strict_types=1);

namespace Crehler\PaymentBundle\Tests\Unit\Infrastructure\Util;

use Crehler\PaymentBundle\Infrastructure\Repository\Install\PluginPaymentMethodsRepository;
use Crehler\PaymentBundle\Infrastructure\Util\Lifecycle\{ShopwarePaymentMethod, ShopwarePaymentMethodDescription};
use Crehler\PaymentBundle\Infrastructure\Util\{PaymentMethodDataMapper, PaymentMethodMediaManager, PluginHelper};
use Crehler\PaymentBundle\Shared\EnhancedLogger;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Checkout\Payment\{PaymentMethodCollection, PaymentMethodEntity};
use Shopware\Core\Content\Media\File\FileSaver;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Search\{Criteria, EntitySearchResult};
use Shopware\Core\System\Language\{LanguageCollection, LanguageEntity};
use Shopware\Core\System\Locale\LocaleEntity;
use Shopware\Core\Test\Stub\DataAbstractionLayer\StaticEntityRepository;

final class PaymentMethodAvailabilityRuleTest extends TestCase
{
    private const CURRENCY_RULE = '0190593661c6753bb92a998a89c0fc60';
    private const MERCHANT_RULE = '2ab6415ca1334d4a929f19a7b9383b4a';

    public function testAnExistingMethodKeepsTheRuleTheMerchantAssigned(): void
    {
        $data = $this->mapper()->map(
            [$this->method('tpay_bank')],
            ['tpay_bank' => 'eedbc1b5dd78469a84177f97bc742277'],
            'plugin-id',
            self::CURRENCY_RULE,
            Context::createDefaultContext(),
            ['tpay_bank' => self::MERCHANT_RULE],
        );

        self::assertSame(self::MERCHANT_RULE, $data[0]['availabilityRuleId']);
    }

    public function testANewMethodGetsTheCurrencyRule(): void
    {
        $data = $this->mapper()->map(
            [$this->method('tpay_card')],
            ['tpay_card' => 'new-id'],
            'plugin-id',
            self::CURRENCY_RULE,
            Context::createDefaultContext(),
        );

        self::assertSame(self::CURRENCY_RULE, $data[0]['availabilityRuleId']);
    }

    public function testTheRepositoryReturnsOnlyAssignedRules(): void
    {
        $withRule = new PaymentMethodEntity();
        $withRule->setId('a');
        $withRule->setTechnicalName('tpay_bank');
        $withRule->setAvailabilityRuleId(self::MERCHANT_RULE);

        $withoutRule = new PaymentMethodEntity();
        $withoutRule->setId('b');
        $withoutRule->setTechnicalName('tpay_card');

        $repository = new PluginPaymentMethodsRepository(
            new StaticEntityRepository([$this->searchResult('payment_method', new PaymentMethodCollection([$withRule, $withoutRule]))])
        );

        self::assertSame(
            ['tpay_bank' => self::MERCHANT_RULE],
            $repository->getAssignedAvailabilityRuleIds(
                [$this->method('tpay_bank'), $this->method('tpay_card')],
                Context::createDefaultContext(),
            ),
        );
    }

    private function method(string $technicalName): ShopwarePaymentMethod
    {
        return new class('Handler', 1, $technicalName, [new ShopwarePaymentMethodDescription('pl-PL', 'Przelew online')]) extends ShopwarePaymentMethod {
        };
    }

    private function mapper(): PaymentMethodDataMapper
    {
        $locale = new LocaleEntity();
        $locale->setId('locale');
        $locale->setCode('pl-PL');
        $language = new LanguageEntity();
        $language->setId('language');
        $language->setLocale($locale);

        return new PaymentMethodDataMapper(
            new StaticEntityRepository([$this->searchResult('language', new LanguageCollection([$language]))]),
            new PaymentMethodMediaManager(
                new StaticEntityRepository([]),
                new StaticEntityRepository([]),
                new StaticEntityRepository([]),
                $this->createStub(FileSaver::class),
                new PluginHelper(new EnhancedLogger(new NullLogger())),
            ),
            'Plugin',
        );
    }

    private function searchResult(string $entity, EntityCollection $collection): EntitySearchResult
    {
        return new EntitySearchResult($entity, $collection->count(), $collection, null, new Criteria(), Context::createDefaultContext());
    }
}
