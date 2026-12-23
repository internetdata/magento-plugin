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
use InternetData\OrderCheck\Model\Settings;
use InternetData\OrderCheck\Model\Verdict;
use InternetData\Result;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Encryption\EncryptorInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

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

    private function buyer(Settings $settings, string $peer = '', string $forwarded = ''): Buyer
    {
        $request = $this->createStub(Http::class);
        $request->method('getServer')->willReturnCallback(static function (string $name) use ($peer, $forwarded): string {
            return ['REMOTE_ADDR' => $peer, 'HTTP_X_FORWARDED_FOR' => $forwarded][$name];
        });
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
    private function verdict(array $rules, ?Result $answer, string $billing = 'NL', string $peer = '185.65.134.1'): ?Verdict
    {
        $values = ['general/api_key' => 'key'];
        foreach ($rules as $name => $value) {
            $values['rules/' . $name] = $value;
        }
        $settings = $this->settings($values);
        $lookup = $this->createStub(Lookup::class);
        if ($answer === null) {
            $lookup->method('find')->willThrowException($this->createStub(InternetDataException::class));
        } else {
            $lookup->method('find')->willReturn($answer);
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
        return (new Check($settings, $this->buyer($settings, $peer), $lookup, $logger))->order($billing, 1);
    }

    public function testBuyer(): void
    {
        $buyer = $this->buyer($this->settings(['network/trusted_proxies' => "203.0.113.0/24 # ours\n2001:db8::/32"]));
        $cases = [
            ['8.8.8.8', '1.1.1.1', '8.8.8.8'], ['10.0.0.1', '1.1.1.1', '1.1.1.1'], ['10.0.0.1', '', '10.0.0.1'],
            ['10.0.0.1', '9.9.9.9, 1.1.1.1', '1.1.1.1'], ['fe80::1%eth0', '1.1.1.1', '1.1.1.1'],
            ['127.0.0.1', '1.1.1.1, 173.245.48.9, 151.101.1.1', '1.1.1.1'], ['203.0.113.9', '1.1.1.1, 10.0.0.9', '1.1.1.1'],
            ['2001:db8::1', '1.1.1.1:4711', '1.1.1.1'], ['10.0.0.1', '1.1.1.1, unknown', '10.0.0.1'], ['', '1.1.1.1', null],
        ];
        foreach ($cases as [$peer, $forwarded, $address]) {
            $this->assertSame($address, $buyer->resolve($peer, $forwarded), "$peer with '$forwarded'");
        }
    }

    public function testSignals(): void
    {
        $rules = ['signals' => 'vpn,tor,hosting,resproxy'];
        $this->assertNull($this->verdict($rules, self::answer()));
        $found = $this->verdict($rules, self::answer(['isVpn' => true, 'isHosting' => true, 'vpn' => new ClassDetail(provider: 'mullvad')]));
        $this->assertSame(['vpn', 'hosting'], $found->signals);
        $this->assertSame(
            'InternetData: placed through a VPN (mullvad), a hosting or cloud server, from NL, 31173 Services AB, 185.65.134.1.',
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
        $this->assertStringContainsString('a rule on a VPN never matches', $this->logged[0]);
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
