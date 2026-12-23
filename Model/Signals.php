<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Model;

use InternetData\Result;
use Magento\Framework\Phrase;

/** What an order can be placed through. */
class Signals
{
    public const ALL = [
        'vpn', 'tor', 'pubproxy', 'resproxy', 'mobproxy', 'dcproxy', 'ispproxy', 'hosting', 'relay',
    ];

    /** A relay's own addresses are on hosting networks, and shared with proxies' users. */
    private const NOT_FOR_RELAYS = ['hosting', 'pubproxy', 'resproxy', 'mobproxy', 'dcproxy', 'ispproxy'];

    /** Whether a signal holds, or null where the plan doesn't answer it. */
    public static function holds(string $signal, Result $result): ?bool
    {
        $holds = $result->{'is' . ucfirst($signal)};
        return $holds === true && $result->isRelay && in_array($signal, self::NOT_FOR_RELAYS, true) ? false : $holds;
    }

    /** The provider the answer names for a signal, such as mullvad, or an empty string. */
    public static function provider(string $signal, Result $result): string
    {
        $detail = property_exists($result, $signal) ? $result->{$signal} : null;
        return is_object($detail) && property_exists($detail, 'provider') ? (string) $detail->provider : '';
    }

    public static function label(string $signal): Phrase
    {
        return match ($signal) {
            'vpn' => __('a VPN'),
            'tor' => __('Tor'),
            'pubproxy' => __('a public proxy'),
            'resproxy' => __('a residential proxy'),
            'mobproxy' => __('a mobile proxy'),
            'dcproxy' => __('a datacenter proxy'),
            'ispproxy' => __('an ISP proxy'),
            'hosting' => __('a hosting or cloud server'),
            'relay' => __('a privacy relay'),
        };
    }
}
