<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Infrastructure\Subscriber;

use Crehler\PaymentBundle\Infrastructure\Resolver\PaymentMethodSalesChannelDataResolver;
use Shopware\Core\Checkout\Payment\PaymentMethodEntity;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelEntityLoadedEvent;
use Shopware\Core\System\SalesChannel\Event\SalesChannelContextCreatedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Fills the sales-channel part of crPaymentContract (consent, embedCardForm,
 * blikInputPosition, waitingTimeMs, cardFormPublicKey), so headless clients get it from
 * the responses they already fetch:
 *
 * - sales_channel.payment_method.loaded — the whole collection of /store-api/payment-method
 *   and of the storefront checkout pages, in one pass;
 * - SalesChannelContextCreatedEvent — the selected method of /store-api/context. The base
 *   context (with its payment method) is cached and loaded with a plain Context, so the
 *   sales-channel event never fires for it; enriching after creation also keeps config
 *   changes from being served stale out of that cache.
 *
 * Admin and system reads (plain payment_method.loaded) are left alone.
 */
final readonly class PaymentMethodSalesChannelDataSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private PaymentMethodSalesChannelDataResolver $resolver,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'sales_channel.payment_method.loaded' => 'onSalesChannelPaymentMethodsLoaded',
            SalesChannelContextCreatedEvent::class => 'onSalesChannelContextCreated',
        ];
    }

    public function onSalesChannelPaymentMethodsLoaded(SalesChannelEntityLoadedEvent $event): void
    {
        $context = $event->getSalesChannelContext();

        foreach ($event->getEntities() as $paymentMethod) {
            if ($paymentMethod instanceof PaymentMethodEntity) {
                $this->resolver->enrich($paymentMethod, $context);
            }
        }
    }

    public function onSalesChannelContextCreated(SalesChannelContextCreatedEvent $event): void
    {
        $context = $event->getSalesChannelContext();

        $this->resolver->enrich($context->getPaymentMethod(), $context);
    }
}
