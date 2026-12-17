<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Tests\Unit\Application\Service\BlikPayment;

use Crehler\PaymentBundle\Application\Service\BlikPayment\BlikPaymentService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Symfony\Component\HttpFoundation\Request;

final class BlikPaymentServiceOrderDataTest extends TestCase
{
    public function testEveryScalarFieldReachesTheOrderExceptTheBlikCodeAndTheCartHash(): void
    {
        $data = $this->extractOrderData([
            'tos' => 'on',
            'consent' => '1',
            'customerComment' => 'Proszę dzwonić',
            'otherPluginField' => 'value',
            'blikCode' => '777123',
            'hash' => 'abc',
            'paymentMethodId' => 'f7c2b1a0e9d84c3b8a7f6e5d4c3b2a19',
        ]);

        self::assertSame([
            'tos' => 'on',
            'consent' => '1',
            'customerComment' => 'Proszę dzwonić',
            'otherPluginField' => 'value',
            'paymentMethodId' => 'f7c2b1a0e9d84c3b8a7f6e5d4c3b2a19',
        ], $data->all());
    }

    public function testArraysAreDroppedSoTheyCannotSatisfyAnAcceptance(): void
    {
        $data = $this->extractOrderData([
            'tos' => ['on'],
            'consent' => ['1'],
            'customFields' => ['a' => 1],
            'revocation' => false,
        ]);

        self::assertSame(['revocation' => false], $data->all());
    }

    /**
     * @param array<string, mixed> $body
     */
    private function extractOrderData(array $body): RequestDataBag
    {
        $reflection = new ReflectionClass(BlikPaymentService::class);
        $service = $reflection->newInstanceWithoutConstructor();

        $result = $reflection->getMethod('extractOrderData')->invoke($service, new Request(request: $body));
        self::assertInstanceOf(RequestDataBag::class, $result);

        return $result;
    }
}
