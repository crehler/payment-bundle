<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Infrastructure\Subscriber;

use Shopware\Core\Framework\Adapter\Cache\Event\HttpCacheKeyEvent;
use Shopware\Core\PlatformRequest;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

use function str_starts_with;

/**
 * Separates the cached gateway channel lists per sales channel, language and currency.
 *
 * The cache key only holds the URI and sw-cache-hash, and the hash is emitted only for
 * logged-in customers, filled carts or a non-default currency. A guest Store API client that
 * selects its sales channel, language or currency by header would otherwise share one entry
 * across shops: every gateway is configured per sales channel, so that would hand one shop's
 * bank list to another. Vary covers reverse proxies; this covers the application cache.
 */
final readonly class PaymentSubMethodCacheKeySubscriber
{
    private const PATH_PREFIX = '/store-api/cr/payment-sub-methods/';

    private const HEADERS = [
        PlatformRequest::HEADER_ACCESS_KEY,
        PlatformRequest::HEADER_LANGUAGE_ID,
        PlatformRequest::HEADER_CURRENCY_ID,
    ];

    #[AsEventListener]
    public function __invoke(HttpCacheKeyEvent $event): void
    {
        $request = $event->request;

        if (!str_starts_with($request->getPathInfo(), self::PATH_PREFIX)) {
            return;
        }

        foreach (self::HEADERS as $header) {
            $event->add('cr-payment-' . $header, (string) $request->headers->get($header, ''));
        }
    }
}
