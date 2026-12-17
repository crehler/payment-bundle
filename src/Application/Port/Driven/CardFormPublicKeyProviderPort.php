<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Application\Port\Driven;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Driven port a provider implements to publish the PUBLIC key its embedded card form
 * encrypts card data with (e.g. the Tpay Cards API RSA public key).
 *
 * Exposed to headless clients as crPaymentContract.cardFormPublicKey, only for CARD methods
 * with "embed card form in checkout" enabled. Never return a secret here — the value is
 * sent to every Store API client of the sales channel.
 *
 * Single-winner: exactly one provider answers for a given payment handler identifier.
 */
#[AutoconfigureTag]
interface CardFormPublicKeyProviderPort
{
    public function supports(string $handlerIdentifier): bool;

    /**
     * Null (or empty) when the key is not configured for the sales channel.
     */
    public function getPublicKey(?string $salesChannelId): ?string;
}
