<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Model;

use InternetData\Bogon;
use Magento\Framework\App\Request\Http;

/**
 * The address an order is placed from. It is the connection's own, unless that is a proxy's: one of the store's own
 * network, Cloudflare's, Fastly's, or one the settings trust. The buyer is then the last address in X-Forwarded-For
 * that is no proxy's, since each proxy adds the one it was called from and a buyer can write anything before that.
 */
class Buyer
{
    public function __construct(private readonly Http $request, private readonly Settings $settings)
    {
    }

    public function address(): ?string
    {
        return $this->resolve(
            (string) $this->request->getServer('REMOTE_ADDR', ''),
            (string) $this->request->getServer('HTTP_X_FORWARDED_FOR', ''),
        );
    }

    public function resolve(string $peer, string $forwarded): ?string
    {
        $proxies = Address::blocks([
            ...Ranges::CLOUDFLARE, ...Ranges::FASTLY, ...Lines::of($this->settings->trustedProxies()),
        ]);
        $buyer = Address::normalize($peer);
        $hops = array_reverse(array_filter(array_map('trim', explode(',', $forwarded)), 'strlen'));
        foreach ($hops as $hop) {
            if ($buyer === null || !(Bogon::isBogon($buyer) || Address::inBlocks($buyer, $proxies))) {
                break;
            }
            $before = Address::normalize($hop);
            if ($before === null) {
                break;
            }
            $buyer = $before;
        }
        return $buyer;
    }
}
