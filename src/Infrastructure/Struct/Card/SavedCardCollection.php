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
use Shopware\Core\Framework\Struct\Collection;

/**
 * Elements are always {@see SavedCardStruct}: the Store API StructEncoder silently drops
 * collection items that are not a Struct, so holding the domain value object here made
 * GET /store-api/cr/payment/card-tokens answer an empty list for every customer.
 * A domain {@see SavedCard} passed to add() is converted, so existing callers keep working.
 *
 * @extends Collection<SavedCardStruct>
 */
class SavedCardCollection extends Collection
{
    public function add($element): void
    {
        if ($element instanceof SavedCard) {
            $element = SavedCardStruct::fromDomain($element);
        }

        if (!$element instanceof SavedCardStruct) {
            return;
        }

        parent::add($element);
    }

    public function getApiAlias(): string
    {
        return 'cr_payment_saved_card_collection';
    }

    protected function getExpectedClass(): ?string
    {
        return SavedCardStruct::class;
    }
}
