<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Infrastructure\Subscriber;

use Crehler\PaymentBundle\Infrastructure\StoreApi\PaymentSubMethods\PaymentSubMethodRoute;
use Shopware\Core\Checkout\Payment\PaymentMethodDefinition;
use Shopware\Core\Framework\Adapter\Cache\CacheInvalidator;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

use function array_map;
use function array_merge;
use function array_unique;
use function array_values;

/**
 * Drops cached channel lists of a payment method once the method is written or deleted:
 * its handler decides which gateway, if any, serves the list.
 */
final readonly class PaymentSubMethodCacheInvalidationSubscriber
{
    public function __construct(
        private CacheInvalidator $cacheInvalidator,
    ) {
    }

    #[AsEventListener]
    public function __invoke(EntityWrittenContainerEvent $event): void
    {
        $ids = array_merge(
            $event->getPrimaryKeys(PaymentMethodDefinition::ENTITY_NAME),
            $event->getDeletedPrimaryKeys(PaymentMethodDefinition::ENTITY_NAME),
        );

        if ($ids === []) {
            return;
        }

        $this->cacheInvalidator->invalidate(
            array_values(array_unique(array_map(PaymentSubMethodRoute::buildName(...), $ids)))
        );
    }
}
