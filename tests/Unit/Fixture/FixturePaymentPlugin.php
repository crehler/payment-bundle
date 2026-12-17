<?php

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

declare(strict_types=1);

namespace Crehler\PaymentBundle\Tests\Unit\Fixture;

/**
 * Stands in for a provider plugin class in kernel.bundles: carries the payment plugin
 * marker and shares the fixture handlers' namespace prefix, so PaymentBundleConfigService
 * resolves the "FixturePaymentPlugin.config" domain for them.
 */
final class FixturePaymentPlugin
{
    public const CREHLER_PAYMENT_PLUGIN = true;
}
