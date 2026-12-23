<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Test\Unit;

use InternetData\OrderCheck\Model\Address;
use InternetData\OrderCheck\Model\Allowlist;
use PHPUnit\Framework\TestCase;

class AddressTest extends TestCase
{
    public function testNormalize(): void
    {
        $spellings = [
            ' 203.0.113.7 ' => '203.0.113.7', '203.0.113.7:8080' => '203.0.113.7', '::ffff:203.0.113.7' => '203.0.113.7',
            '[2001:DB8::1]:443' => '2001:db8::1', '2001:db8:0:0::1' => '2001:db8::1', 'fe80::1%eth0' => 'fe80::1',
            '[fe80::1%eth0]:443' => 'fe80::1', 'unknown' => null, '203.0.113.7%eth0' => null, '' => null, '1.2.3' => null,
        ];
        foreach ($spellings as $spelling => $address) {
            $this->assertSame($address, Address::normalize((string) $spelling), "from '$spelling'");
        }
    }

    public function testBlocks(): void
    {
        $blocks = Address::blocks(['10.0.0.0/8', '203.0.113.128/25', '2001:db8::/33', '192.0.2.1', 'no', '10.0.0.0/33']);
        $this->assertCount(4, $blocks);
        foreach (['10.255.0.1', '203.0.113.128', '2001:db8:7fff::1', '192.0.2.1', '::ffff:10.0.0.1'] as $in) {
            $this->assertTrue(Address::inBlocks($in, $blocks), $in);
        }
        foreach (['11.0.0.1', '203.0.113.127', '2001:db8:8000::1', '192.0.2.2', 'no'] as $out) {
            $this->assertFalse(Address::inBlocks($out, $blocks), $out);
        }
    }

    public function testAllowlist(): void
    {
        $text = "203.0.113.7 # the office\r\n\n2001:db8::/32\nas15169\nAS 64500\nour office\nAS0";
        $allowlist = Allowlist::parse($text);
        $this->assertTrue($allowlist->coversAddress('203.0.113.7') && $allowlist->coversAddress('2001:db8::5'));
        $this->assertFalse($allowlist->coversAddress('203.0.113.8'));
        $this->assertTrue($allowlist->coversAsn(15169) && $allowlist->coversAsn(64500));
        $this->assertFalse($allowlist->coversAsn(0) || $allowlist->coversAsn(203));
        $this->assertSame(['our office', 'AS0'], Allowlist::invalid($text));
    }
}
