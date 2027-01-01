<?php
declare(strict_types=1);

namespace Mconnect\GuestCartGuard\Test\Unit\Plugin;

use Magento\Checkout\Helper\Data as CheckoutHelper;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Framework\Webapi\Exception as WebapiException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\PaymentInterface;
use Magento\Quote\Model\MaskedQuoteIdToQuoteIdInterface;
use Magento\Store\Model\StoreManagerInterface;
use Mconnect\GuestCartGuard\Model\Config;
use Mconnect\GuestCartGuard\Model\Guard;
use Mconnect\GuestCartGuard\Model\IpMatcher;
use Mconnect\GuestCartGuard\Model\ResourceModel\Event as EventResource;
use Mconnect\GuestCartGuard\Model\ResourceModel\Lock as LockResource;
use Mconnect\GuestCartGuard\Plugin\AsyncOrderPlugin;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class AsyncOrderPluginTest extends TestCase
{
    private const ORDER = 'async.magento.quote.api.guestcartmanagementinterface.placeorder.put';
    private const PAYMENT = 'async.magento.checkout.api.guestpaymentinformationmanagementinterface'
        . '.savepaymentinformationandplaceorder.post';

    /** @var array<int, array<string, mixed>> */
    private $rows = [];

    /**
     * @dataProvider requests
     */
    public function testPublish(string $topic, array $switches, string $trusted, bool $refused): void
    {
        $plugin = $this->plugin($switches, $trusted);
        $payment = $this->createMock(PaymentInterface::class);
        $payment->method('getMethod')->willReturn('checkmo');
        $first = strpos($topic, 'guestpayment') ? ['cart-1', 'a@example.com', $payment, null] : ['cart-1', $payment];
        try {
            $this->assertNull($plugin->beforePublishMass(null, $topic, [$first, ['cart-2', $payment]]));
            $this->assertFalse($refused, 'The orders were queued');
            $this->assertSame([], $this->rows);
        } catch (WebapiException $e) {
            $this->assertTrue($refused, 'The orders were refused');
            $this->assertSame(404, $e->getHttpCode());
            $this->assertCount(1, $this->rows);
            $this->assertSame('rest_async', $this->rows[0]['channel']);
            $this->assertSame('cart-1', $this->rows[0]['cart_key']);
            $this->assertSame('checkmo', $this->rows[0]['payment_method']);
        }
    }

    public static function requests(): array
    {
        $put = ['isPutOrderBlocked'];
        $post = ['isPaymentInformationBlocked'];
        $limit = ['isAttemptLimitEnabled'];
        return [
            'all off' => [self::ORDER, [], '', false],
            'order route blocked' => [self::ORDER, $put, '', true],
            'payment route blocked' => [self::PAYMENT, $post, '', true],
            'only the other route blocked' => [self::PAYMENT, $put, '', false],
            'attempt limit, order' => [self::ORDER, $limit, '', true],
            'attempt limit, payment' => [self::PAYMENT, $limit, '', true],
            'trusted IP' => [self::ORDER, ['isPutOrderBlocked', 'isAttemptLimitEnabled'], '203.0.113.0/24', false],
            'other guest call' => ['async.magento.quote.api.guestcartmanagementinterface.createemptycart.post', $put, '', false],
            'customer order' => ['async.magento.quote.api.cartmanagementinterface.placeorder.put', $put, '', false],
        ];
    }

    public function testEmptyAndOddInputIsLeftToMagento(): void
    {
        $plugin = $this->plugin(['isPutOrderBlocked'], '');
        $this->assertNull($plugin->beforePublishMass(null, self::ORDER, []));
        $this->assertNull($plugin->beforePublishMass(null, null, [['cart-1']]));
        $this->expectException(WebapiException::class);
        $plugin->beforePublishMass(null, self::ORDER, ['not a list']);
    }

    private function plugin(array $switches, string $trusted): AsyncOrderPlugin
    {
        $config = $this->createMock(Config::class);
        foreach (['isPutOrderBlocked', 'isPaymentInformationBlocked', 'isAttemptLimitEnabled'] as $name) {
            $config->method($name)->willReturn(in_array($name, $switches, true));
        }
        $config->method('getRouteBlockHttpCode')->willReturn(404);
        $config->method('isLogEnabled')->willReturn(true);
        $config->method('getTrustedIps')->willReturn($trusted === '' ? [] : [$trusted]);
        $address = $this->createMock(RemoteAddress::class);
        $address->method('getRemoteAddress')->willReturn('203.0.113.7');
        $events = $this->createMock(EventResource::class);
        $events->method('addEvent')->willReturnCallback(function (array $row): void {
            $this->rows[] = $row;
        });
        return new AsyncOrderPlugin(new Guard(
            $config,
            new IpMatcher(),
            $address,
            $events,
            $this->createMock(LockResource::class),
            $this->createMock(MaskedQuoteIdToQuoteIdInterface::class),
            $this->createMock(CartRepositoryInterface::class),
            $this->createMock(CheckoutHelper::class),
            $this->createMock(StoreManagerInterface::class),
            $this->createMock(LoggerInterface::class)
        ));
    }
}
