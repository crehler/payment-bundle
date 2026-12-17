<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Infrastructure\Struct\Card;

use Crehler\PaymentBundle\Domain\ValueObjects\SavedCard;
use Shopware\Core\Framework\Struct\Struct;

/**
 * Store API shape of a saved card. `token` is the id of the crehler_payment_stored_card
 * row (never the gateway token) — safe to expose and used for DELETE /cr/payment/saved-card/{id}.
 */
class SavedCardStruct extends Struct
{
    public function __construct(
        public string $token,
        public string $brandImgUrl,
        public string $status,
        public int $expirationYear,
        public int $expirationMonth,
        public string $cardNumberMasked,
        public string $cardBrand,
        public ?bool $preferred = false,
        public ?string $cardScheme = null,
    ) {
    }

    public static function fromDomain(SavedCard $savedCard): self
    {
        return new self(
            token: $savedCard->token,
            brandImgUrl: $savedCard->brandImgUrl,
            status: $savedCard->status,
            expirationYear: $savedCard->expirationYear,
            expirationMonth: $savedCard->expirationMonth,
            cardNumberMasked: $savedCard->cardNumberMasked,
            cardBrand: $savedCard->cardBrand,
            preferred: $savedCard->preferred,
            cardScheme: $savedCard->cardScheme,
        );
    }

    public function getApiAlias(): string
    {
        return 'cr_payment_saved_card';
    }
}
