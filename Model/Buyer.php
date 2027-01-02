<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Model;

use InternetData\Bogon;
use Magento\Framework\App\Request\Http;

/**
 * The address an order is placed from. It is the connection's own, unless that is a proxy's of the store's own network,
 * one the settings trust, or Fastly's where Magento's cache is Fastly. The buyer is then the last address in
 * X-Forwarded-For that is no proxy's, since each proxy adds the one it was called from and a buyer can write anything
 * before that.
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
            (string) $this->request->getServer('HTTP_CF_CONNECTING_IP', ''),
        );
    }

    public function resolve(string $peer, string $forwarded, string $connecting): ?string
    {
        $proxies = Address::blocks([
            ...$this->settings->trustedProxies(), ...($this->settings->isBehindFastly() ? Ranges::FASTLY : []),
        ]);
        $hops = array_values(array_filter(array_map('trim', explode(',', $forwarded)), 'strlen'));
        $buyer = Address::normalize($peer);
        while ($buyer !== null && $hops !== [] && (Bogon::isBogon($buyer) || Address::inBlocks($buyer, $proxies))) {
            $before = Address::normalize((string) end($hops));
            if ($before === null) {
                break;
            }
            array_pop($hops);
            $buyer = $before;
        }
        if ($buyer !== null && Address::inBlocks($buyer, Address::blocks(Ranges::CLOUDFLARE))) {
            // Cloudflare's edge, which names its caller here whatever the caller sent. Where something on the way drops that
            // header, the edge's caller is the last address left in X-Forwarded-For. The edge itself is never the buyer.
            return Address::normalize($connecting) ?? Address::normalize((string) end($hops));
        }
        // A trusted proxy that says nothing of who it speaks for is no buyer either.
        return $buyer !== null && Address::inBlocks($buyer, $proxies) ? null : $buyer;
    }
}
