<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Infrastructure\Configuration;

use Crehler\PaymentBundle\PaymentPluginBootstrap;
use Crehler\PaymentBundle\Shared\EnhancedLogger;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\System\SystemConfig\DTO\{SystemConfigCard, SystemConfigElement, SystemConfigTab};
use Shopware\Core\System\SystemConfig\Service\{AppConfigReader, ConfigurationService};
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\System\SystemConfig\Util\ConfigReader;
use Symfony\Component\DependencyInjection\Attribute\{AsDecorator, Autowire, AutowireDecorated};
use Symfony\Component\HttpKernel\KernelInterface;
use Throwable;

use function array_key_exists;
use function array_key_last;
use function array_map;
use function array_unshift;
use function explode;
use function in_array;
use function rtrim;

/**
 * Decorates ConfigurationService to inject shared payment bundle configuration
 * into all Crehler payment provider plugins (detected via the CREHLER_PAYMENT_PLUGIN marker).
 *
 * Adds "Display settings" card with:
 * - embedCardForm (bool) - embed card form in checkout
 * - blikInputPosition (select) - BLIK code input position
 */
#[AsDecorator(decorates: ConfigurationService::class)]
class ConfigurationServiceDecorator extends ConfigurationService
{
    private const BUNDLE_SETTINGS_CARD_NAME = 'crPaymentBundleSettings';
    private const INTEGRATION_TRAILER_CARD_NAME = 'crPaymentIntegrationTrailer';

    /** @var array<string, bool> */
    private array $paymentPluginCache = [];

    /**
     * @param array<string, string> $bundles
     */
    public function __construct(
        #[AutowireDecorated]
        private readonly ConfigurationService $inner,
        #[Autowire(param: 'kernel.bundles')]
        private readonly array $bundles,
        private readonly EnhancedLogger $logger,
        ConfigReader $configReader,
        AppConfigReader $appConfigReader,
        #[Autowire(service: 'app.repository')]
        EntityRepository $appRepository,
        SystemConfigService $systemConfigService,
        // Core's own logger — NOT our crehler_payment_bundle channel. The parent
        // ConfigurationService logs benign debug noise (e.g. "no config.xml" for
        // bundles without configuration); routing that through EnhancedLogger would
        // spam crehler/payment_bundle.log with core diagnostics.
        LoggerInterface $coreLogger,
        KernelInterface $kernel,
    ) {
        $kernelBundles = $kernel->getBundles();
        $parentConstructor = (new ReflectionClass(ConfigurationService::class))->getConstructor();
        if ($parentConstructor !== null && $parentConstructor->getNumberOfParameters() >= 6) {
            parent::__construct($kernelBundles, $configReader, $appConfigReader, $appRepository, $systemConfigService, $coreLogger);
        } else {
            parent::__construct($kernelBundles, $configReader, $appConfigReader, $appRepository, $systemConfigService);
        }
    }

    /**
     * @return list<SystemConfigTab>
     */
    public function getSystemConfigDefinition(string $domain, Context $context): array
    {
        $tabs = $this->inner->getSystemConfigDefinition($domain, $context);

        try {
            $pluginName = $this->extractPluginName($domain);

            if ($pluginName !== null && $this->isPaymentPlugin($pluginName)) {
                $tabs = $this->injectDefinitionCards($tabs, rtrim($domain, '.'));
            }
        } catch (Throwable $e) {
            $this->logger->error('Failed to inject payment bundle configuration', [
                'exception' => $e,
                'domain' => $domain,
            ]);
        }

        return $tabs;
    }

    public function getConfiguration(string $domain, Context $context): array
    {
        $config = $this->inner->getConfiguration($domain, $context);

        try {
            $pluginName = $this->extractPluginName($domain);

            if ($pluginName !== null && $this->isPaymentPlugin($pluginName)) {
                $config = $this->injectBundleConfiguration($config, $domain);
                $config = $this->prependIntegrationTrailer($config, $domain);
            }
        } catch (Throwable $e) {
            $this->logger->error('Failed to inject payment bundle configuration', [
                'exception' => $e,
                'domain' => $domain,
            ]);
        }

        return $config;
    }

    /**
     * Extract plugin name from configuration domain.
     */
    private function extractPluginName(string $domain): ?string
    {
        $parts = explode('.', $domain);

        return $parts[0] ?? null;
    }

    /**
     * Check if the given plugin is a Crehler payment plugin (CREHLER_PAYMENT_PLUGIN marker).
     */
    private function isPaymentPlugin(string $pluginName): bool
    {
        if (array_key_exists($pluginName, $this->paymentPluginCache)) {
            return $this->paymentPluginCache[$pluginName];
        }

        $result = isset($this->bundles[$pluginName])
            && PaymentPluginBootstrap::isPaymentPlugin($this->bundles[$pluginName]);

        $this->paymentPluginCache[$pluginName] = $result;

        return $result;
    }

    /**
     * Inject bundle configuration card into existing config.
     *
     * @param array<int, array<string, mixed>> $config
     *
     * @return array<int, array<string, mixed>>
     */
    private function injectBundleConfiguration(array $config, string $domain): array
    {
        // Check if our card already exists
        foreach ($config as $card) {
            if (isset($card['name']) && $card['name'] === self::BUNDLE_SETTINGS_CARD_NAME) {
                return $config;
            }
        }

        // Add our configuration card at the end
        $config[] = [
            'name' => self::BUNDLE_SETTINGS_CARD_NAME,
            'title' => BundleConfigField::getCardTitle(),
            'elements' => BundleConfigField::getAllElements($domain),
        ];

        return $config;
    }

    /**
     * Prepend the CREHLER "payment integration" trailer as the first card of every
     * payment plugin's config form. The single element is an "advanced custom input
     * field" — a component element (no value) that renders the cr-payment-integration-trailer
     * admin component. Idempotent: skips if already present.
     *
     * The element matches the post-reshape shape ConfigurationService emits
     * ({name, config:{...}}): componentName lives inside `config`, as the admin's
     * sw-system-config reads element.config.componentName.
     *
     * @param array<int, array<string, mixed>> $config
     *
     * @return array<int, array<string, mixed>>
     */
    private function prependIntegrationTrailer(array $config, string $domain): array
    {
        // Mirrors injectBundleConfiguration()'s idempotency pattern: a card named
        // self::INTEGRATION_TRAILER_CARD_NAME (cf. self::BUNDLE_SETTINGS_CARD_NAME) is
        // skipped if already present. Keep both methods' guard/shape conventions in sync.
        foreach ($config as $card) {
            if (isset($card['name']) && $card['name'] === self::INTEGRATION_TRAILER_CARD_NAME) {
                return $config;
            }
        }

        array_unshift($config, [
            'name' => self::INTEGRATION_TRAILER_CARD_NAME,
            'elements' => [
                [
                    'name' => $domain . '.' . self::INTEGRATION_TRAILER_CARD_NAME,
                    'config' => [
                        'componentName' => 'cr-payment-integration-trailer',
                    ],
                ],
            ],
        ]);

        return $config;
    }

    /**
     * @param list<SystemConfigTab> $tabs
     *
     * @return list<SystemConfigTab>
     */
    private function injectDefinitionCards(array $tabs, string $domain): array
    {
        if ($tabs === []) {
            return $tabs;
        }

        $cardNames = [];
        foreach ($tabs as $tab) {
            foreach ($tab->cards as $card) {
                $cardNames[] = $card->name;
            }
        }

        if (!in_array(self::INTEGRATION_TRAILER_CARD_NAME, $cardNames, true)) {
            $first = $tabs[0];
            $cards = $first->cards;
            array_unshift($cards, new SystemConfigCard(
                [new SystemConfigElement(
                    $domain . '.' . self::INTEGRATION_TRAILER_CARD_NAME,
                    ['componentName' => 'cr-payment-integration-trailer'],
                )],
                [],
                null,
                self::INTEGRATION_TRAILER_CARD_NAME,
            ));
            $tabs[0] = new SystemConfigTab($cards, $first->title, $first->name);
        }

        if (!in_array(self::BUNDLE_SETTINGS_CARD_NAME, $cardNames, true)) {
            $lastKey = array_key_last($tabs);
            $last = $tabs[$lastKey];
            $cards = $last->cards;
            $cards[] = new SystemConfigCard(
                array_map(
                    static fn (array $element): SystemConfigElement => new SystemConfigElement(
                        $element['name'],
                        $element['config'] ?? [],
                        $element['type'] ?? null,
                    ),
                    BundleConfigField::getAllElements($domain),
                ),
                BundleConfigField::getCardTitle(),
                null,
                self::BUNDLE_SETTINGS_CARD_NAME,
            );
            $tabs[$lastKey] = new SystemConfigTab($cards, $last->title, $last->name);
        }

        return $tabs;
    }
}
