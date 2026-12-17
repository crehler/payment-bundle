<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Infrastructure\Enum;

enum PaymentDirectoriesPathEnum: string
{
    case PAYMENT_METHODS = '/Infrastructure/Util/Install/';
    case PAYMENT_ICONS = '/Resources/icons/';

    public function namespace(): string
    {
        return match ($this) {
            self::PAYMENT_METHODS => '\\Infrastructure\\Util\\Install\\',
            self::PAYMENT_ICONS => '',
        };
    }
}
