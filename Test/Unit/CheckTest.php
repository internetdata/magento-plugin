<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Test\Unit;

use InternetData\Asn;
use InternetData\ClassDetail;
use InternetData\InternetDataException;
use InternetData\Location;
use InternetData\OrderCheck\Model\Buyer;
use InternetData\OrderCheck\Model\Check;
use InternetData\OrderCheck\Model\Lookup;
use InternetData\OrderCheck\Model\Placement;
use InternetData\OrderCheck\Model\Settings;
use InternetData\OrderCheck\Model\Verdict;
use InternetData\Result;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Checkout\Model\Session;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\State;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Module\Manager;
use Magento\LoginAsCustomerApi\Api\GetLoggedAsCustomerAdminIdInterface;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;

class CheckTest extends TestCase
{
    /** @var list<string> */
    private array $logged = [];

    /** @param array<string, string> $values by their path in the module's section */
    private function settings(array $values): Settings
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnCallback(static function (string $path) use ($values): ?string {
            return $values[str_replace('internetdata_order_check/', '', $path)] ?? null;
        });
        $encryptor = $this->createStub(EncryptorInterface::class);
        $encryptor->method('decrypt')->willReturnCallback(static fn (string $text): string => substr($text, 4));
        return new Settings($config, $encryptor);
    }

    private function buyer(Settings $settings, string $peer = ''): Buyer
    {
        $request = $this->createStub(Http::class);
        $request->method('getServer')->willReturnCallback(
            static fn (string $name): string => $name === 'REMOTE_ADDR' ? $peer : '',
        );
        return new Buyer($request, $settings);
    }

    /** @param array<string, mixed> $more */
    private static function answer(array $more = [], string $country = 'NL', int $asn = 39351): Result
    {
        $location = new Location('', '', $country, $country, '', '', '', '', '', '');
        return new Result(...array_merge([
            'ip' => '185.65.134.1', 'isBogon' => false, 'isTor' => false, 'isRelay' => false, 'isAnycast' => false,
            'tor' => new ClassDetail(), 'relay' => new ClassDetail(), 'location' => $location,
            'asn' => new Asn($asn, '31173 Services AB', '', ''), 'hostname' => '', 'isVpn' => false, 'isPubproxy' => false,
            'isResproxy' => false, 'isMobproxy' => false, 'isDcproxy' => false, 'isIspproxy' => false,
            'isHosting' => false,
        ], $more));
    }

    /** @param array<string, string> $rules */
    private function verdict(
        array $rules,
        Result|\Throwable|null $answer,
        string $billing = 'NL',
        string $peer = '185.65.134.1',
        bool $told = false,
    ): ?Verdict {
        $values = ['general/api_key' => 'key'];
        foreach ($rules as $name => $value) {
            $values['rules/' . $name] = $value;
        }
        $settings = $this->settings($values);
        $lookup = $this->createStub(Lookup::class);
        if ($answer instanceof Result) {
            $lookup->method('find')->willReturn($answer);
        } else {
            $lookup->method('find')->willThrowException($answer ?? $this->createStub(InternetDataException::class));
        }
        $this->logged = [];
        $logger = new class ($this->logged) extends AbstractLogger {
            /** @param list<string> $lines */
            public function __construct(private array &$lines)
            {
            }

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->lines[] = $level . ' ' . $message;
            }
        };
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('load')->willReturn($told ? '1' : false);
        return (new Check($settings, $this->buyer($settings, $peer), $lookup, $logger, $cache))->order($billing, 1);
    }

    public function testBuyer(): void
    {
        $settings = ['network/trusted_proxies' => "203.0.113.0/24 # ours\n2001:db8::/32"];
        $worker = '2a06:98c0:3600::103';
        $cases = [
            // A buyer's own connection, then through the store's own proxies and a trusted one.
            ['8.8.8.8', '1.1.1.1', '', '8.8.8.8'], ['10.0.0.1', '1.1.1.1', '', '1.1.1.1'],
            ['10.0.0.1', '', '', '10.0.0.1'], ['10.0.0.1', '9.9.9.9, 1.1.1.1', '', '1.1.1.1'],
            ['fe80::1%eth0', '1.1.1.1', '', '1.1.1.1'], ['203.0.113.9', '1.1.1.1, 10.0.0.9', '', '1.1.1.1'],
            ['2001:db8::1', '1.1.1.1:4711', '', '1.1.1.1'], ['10.0.0.1', '1.1.1.1, unknown', '', '10.0.0.1'],
            ['', '1.1.1.1', '', null],
            // A trusted proxy with a public address that names nobody is no buyer.
            ['203.0.113.9', '', '', null], ['203.0.113.9', 'unknown', '', null],
            // Cloudflare names its caller in a header of its own, and what stands before its edge can be forged.
            ['173.245.48.9', '9.9.9.9', '1.1.1.1', '1.1.1.1'], ['127.0.0.1', '9.9.9.9, 173.245.48.9', '1.1.1.1', '1.1.1.1'],
            ['127.0.0.1', "9.9.9.9, $worker, 173.245.48.9", $worker, $worker], ['8.8.8.8', '', '1.1.1.1', '8.8.8.8'],
            // With that header dropped on the way, the address the edge added itself, and never the edge.
            ['173.245.48.9', '9.9.9.9, 1.1.1.1', '', '1.1.1.1'], ['127.0.0.1', '1.1.1.1, 173.245.48.9', '', '1.1.1.1'],
            ['173.245.48.9', '', '', null], ['127.0.0.1', '173.245.48.9', '', null],
            // A WARP user comes from Cloudflare's network, but from none of its edge's addresses.
            ['104.28.1.1', '', '1.1.1.1', '104.28.1.1'],
            // Fastly is no proxy of a store that doesn't say so.
            ['151.101.1.1', '1.1.1.1', '', '151.101.1.1'],
        ];
        foreach ($cases as [$peer, $forwarded, $connecting, $address]) {
            $found = $this->buyer($this->settings($settings))->resolve($peer, $forwarded, $connecting);
            $this->assertSame($address, $found, "$peer with '$forwarded' and '$connecting'");
        }
        foreach ([['network/trusted_proxies' => 'Fastly'], ['system/full_page_cache/caching_application' => '42']] as $fastly) {
            $buyer = $this->buyer($this->settings($fastly));
            $this->assertSame('1.1.1.1', $buyer->resolve('127.0.0.1', '9.9.9.9, 1.1.1.1, 151.101.1.1, 199.232.0.1', ''));
        }
    }

    public function testPlacement(): void
    {
        $user = UserContextInterface::class;
        $cases = [
            'a guest at the checkout' => ['webapi_rest', null, '/rest/V1/guest-carts/x/payment-information', 0, 0, true],
            'a customer at the checkout' => ['webapi_rest', $user::USER_TYPE_CUSTOMER, '/rest/de/V1/carts/mine/order', 0, 0, true],
            'a storefront of its own' => ['graphql', null, '/graphql', 0, 0, true],
            'a buyer back from PayPal' => ['frontend', null, '/paypal/express/placeOrder', 7, 0, true],
            'a payment module\'s own call' => ['webapi_rest', null, '/rest/V1/pay/order', 7, 0, true],
            'a payment service\'s server' => ['frontend', null, '/pay/callback', 0, 0, false],
            'a payment service, by the API' => ['webapi_rest', null, '/rest/V1/pay/webhook', 0, 0, false],
            'an integration' => ['webapi_rest', $user::USER_TYPE_INTEGRATION, '/rest/V1/carts/mine/order', 0, 0, false],
            'staff in the admin' => ['adminhtml', $user::USER_TYPE_ADMIN, '/admin/sales/order_create/save', 0, 0, false],
            'staff logged in as a customer' => ['frontend', $user::USER_TYPE_CUSTOMER, '/checkout', 7, 3, false],
            'a customer, by Instant Purchase' => ['frontend', null, '/instantpurchase/button/placeOrder', 8, 0, true, 5],
            'a service, for a customer' => ['frontend', null, '/pay/callback', 0, 0, false, 0],
            'a customer, for another one' => ['frontend', null, '/pay/callback', 0, 0, false, 6],
            'a customer\'s app, by a payment module' => ['webapi_rest', $user::USER_TYPE_CUSTOMER, '/rest/V1/pay/order', 0, 0, true, null, 5],
            'an app, for another customer' => ['webapi_rest', $user::USER_TYPE_CUSTOMER, '/rest/V1/pay/order', 0, 0, false, null, 6],
            'a guest, by a button on a product' => ['frontend', null, '/paymentservicespaypal/smartbuttons/placeorder', 8, 0, true],
            'a cron job' => ['crontab', null, '', 0, 0, false],
        ];
        $quote = $this->createStub(Quote::class);
        $quote->method('getId')->willReturn('7');
        $quote->method('__call')->willReturnCallback(static fn (string $name): ?string => $name === 'getCustomerId' ? '5' : null);
        foreach ($cases as $who => $case) {
            [$area, $type, $uri, $cart, $admin, $expected] = $case;
            $state = $this->createStub(State::class);
            $state->method('getAreaCode')->willReturn($area);
            $context = $this->createStub(UserContextInterface::class);
            $context->method('getUserType')->willReturn($type);
            $context->method('getUserId')->willReturn($case[7] ?? null);
            $staff = $this->createStub(GetLoggedAsCustomerAdminIdInterface::class);
            $staff->method('execute')->willReturn($admin);
            $session = $this->createStub(Session::class);
            $session->method('getQuoteId')->willReturn($cart);
            $request = $this->createStub(Http::class);
            $request->method('getServer')->willReturn($uri);
            $request->method('getFullActionName')->willReturn(str_replace('/', '_', ltrim($uri, '/')));
            $customer = $this->createStub(CustomerSession::class);
            $customer->method('getCustomerId')->willReturn($case[6] ?? null);
            $modules = $this->createStub(Manager::class);
            $modules->method('isEnabled')->willReturn(true);
            $logger = new NullLogger();
            $placement = new Placement($state, $context, $staff, $modules, $session, $customer, $request, $logger);
            $this->assertSame($expected, $placement->isByBuyer($quote), $who);
            // Without Magento_LoginAsCustomer nothing implements the interface, so it is never asked.
            $none = $this->createStub(GetLoggedAsCustomerAdminIdInterface::class);
            $none->method('execute')->willThrowException(new \RuntimeException('Cannot instantiate interface'));
            $off = $this->createStub(Manager::class);
            $placement = new Placement($state, $context, $none, $off, $session, $customer, $request, $logger);
            $this->assertSame($admin > 0 || $expected, $placement->isByBuyer($quote), "$who, with no such module");
        }
    }

    public function testCarrierProxies(): void
    {
        $proxies = ['pubproxy', 'resproxy', 'mobproxy', 'dcproxy', 'ispproxy'];
        $rules = ['signals' => implode(',', $proxies) . ',tor', 'skip_carrier_proxies' => '1'];
        foreach ($proxies as $proxy) {
            $flags = ['is' . ucfirst($proxy) => true];
            $shared = self::answer($flags + ['isCarrier' => true]);
            $this->assertNull($this->verdict($rules, $shared), $proxy);
            $this->assertSame([$proxy], $this->verdict(['signals' => $proxy], $shared)->signals);
            $this->assertSame([$proxy], $this->verdict($rules, self::answer($flags))->signals);
            $this->assertSame([$proxy], $this->verdict($rules, self::answer($flags + ['isCarrier' => false]))->signals);
        }
        $tor = self::answer(['isCarrier' => true, 'isResproxy' => true, 'isTor' => true]);
        $this->assertSame(['tor'], $this->verdict($rules, $tor)->signals);
    }

    public function testHostingAloneDoesNotMatchAVpn(): void
    {
        $vpn = self::answer(['isVpn' => true, 'isHosting' => true]);
        $this->assertNull($this->verdict(['signals' => 'hosting'], $vpn));
        $this->assertSame(['hosting'], $this->verdict(['signals' => 'hosting'], self::answer(['isHosting' => true]))->signals);
    }

    public function testSignals(): void
    {
        $rules = ['signals' => 'vpn,tor,hosting,resproxy'];
        $this->assertNull($this->verdict($rules, self::answer()));
        $found = $this->verdict($rules, self::answer(['isVpn' => true, 'isHosting' => true, 'vpn' => new ClassDetail(provider: 'mullvad')]));
        $this->assertSame(['vpn'], $found->signals);
        $this->assertSame(
            'InternetData: placed through a VPN (mullvad), from NL, 31173 Services AB, 185.65.134.1.',
            (string) $found->note(),
        );
        $this->assertStringContainsString('Turn it off', (string) $found->message());
        // A relay is on a hosting network, and shared with proxies' users.
        $relay = self::answer(['isRelay' => true, 'isHosting' => true, 'isResproxy' => true]);
        $this->assertNull($this->verdict($rules, $relay));
        $this->assertSame(['relay'], $this->verdict(['signals' => 'relay,hosting'], $relay)->signals);
    }

    public function testAnUnansweredSignalNeverMatches(): void
    {
        $free = self::answer(['isTor' => true, 'isVpn' => null, 'isHosting' => null]);
        $this->assertSame(['tor'], $this->verdict(['signals' => 'vpn,tor'], $free)->signals);
        $this->assertStringContainsString('your rules on a VPN never match', $this->logged[0]);
        $this->verdict(['signals' => 'vpn,tor'], $free, told: true);
        $this->assertSame([], $this->logged, 'once a day');
    }

    public function testCountries(): void
    {
        $this->assertSame(['country'], $this->verdict(['countries' => 'NL,KP'], self::answer())->signals);
        $this->assertNull($this->verdict(['countries' => 'DE'], self::answer()));
        $only = ['countries_mode' => 'allow', 'countries' => 'DE'];
        $this->assertSame(['country'], $this->verdict($only, self::answer())->signals);
        $this->assertNull($this->verdict($only, self::answer(country: 'DE')));
        // From nowhere known, an order matches no list and differs from no billing country.
        $this->assertNull($this->verdict($only + ['billing_country' => '1'], self::answer(country: '')));
        $this->assertNull($this->verdict(['countries_mode' => 'allow'], self::answer()), 'an empty list is no rule');
    }

    public function testBillingCountry(): void
    {
        $rule = ['billing_country' => '1'];
        $found = $this->verdict($rule, self::answer(), 'us');
        $this->assertSame(
            'InternetData: placed from NL, 31173 Services AB, 185.65.134.1. It is billed to US.',
            (string) $found->note(),
        );
        $this->assertSame('US', $found->toArray()['billing_country']);
        $this->assertStringContainsString('from where you are connecting', (string) $found->message());
        $this->assertNull($this->verdict($rule, self::answer(), 'NL'));
        $this->assertNull($this->verdict($rule, self::answer(), ''), 'a virtual order may have no address');
        // Puerto Rico is a region of the United States in Magento's own address form.
        $this->assertNull($this->verdict($rule, self::answer(country: 'PR'), 'US'));
        $this->assertNull($this->verdict($rule, self::answer(country: 'PR'), 'GU'));
        $this->assertNotNull($this->verdict($rule, self::answer(country: 'PR'), 'FR'));
    }

    public function testNeverMatched(): void
    {
        $vpn = self::answer(['isVpn' => true]);
        foreach (['185.65.134.0/24', 'AS39351', '185.65.134.1 # the office'] as $entry) {
            $this->assertNull($this->verdict(['signals' => 'vpn', 'allowlist' => $entry], $vpn), $entry);
        }
        $this->assertNotNull($this->verdict(['signals' => 'vpn', 'allowlist' => 'AS1'], $vpn));
    }

    public function testFailures(): void
    {
        $this->assertNull($this->verdict(['signals' => 'vpn'], null));
        $this->assertStringContainsString("an order couldn't be checked", $this->logged[0]);
        $closed = $this->verdict(['signals' => 'vpn', 'fail_closed' => '1'], null);
        $this->assertSame("InternetData couldn't check where this order was placed from (185.65.134.1).", (string) $closed->note());
        $this->assertStringContainsString('Try again in a minute', (string) $closed->message());
        // A key that can't be read fails a lookup, and not the checkout.
        $broken = new \InvalidArgumentException('apiKey must not contain a control character');
        $this->assertNull($this->verdict(['signals' => 'vpn'], $broken));
        $this->assertStringContainsString('control character', $this->logged[0]);
        // Behind a proxy no one named, no order is checked, and the log says so.
        $this->assertNull($this->verdict(['signals' => 'vpn', 'fail_closed' => '1'], null, peer: '10.0.0.1'));
        $this->assertStringContainsString('Trusted Proxies', $this->logged[0]);
    }

    public function testApiKey(): void
    {
        $this->assertSame('secret', $this->settings(['general/api_key' => '0:3:secret'])->apiKey());
        $this->assertSame('secret', $this->settings(['general/api_key' => " secret\n"])->apiKey());
        $this->assertSame('', $this->settings([])->apiKey());
    }
}
