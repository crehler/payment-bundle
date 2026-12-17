<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Infrastructure\StoreApi\CustomerSavedCard\Abstract;

use Shopware\Core\System\SalesChannel\{NoContentResponse, SalesChannelContext};

abstract class AbstractSavedCardDeleteRoute
{
    abstract public function getDecorated(): self;

    abstract public function delete(string $id, SalesChannelContext $context): NoContentResponse;
}
