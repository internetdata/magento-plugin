<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Model;

use InternetData\Bogon;
use InternetData\Result;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Psr\Log\LoggerInterface;

/** Judges where an order is placed from against a store's rules. */
class Check implements ResetAfterRequestInterface
{
    /** Places with a country code of their own, which an address there may give as the country they belong to. */
    private const PART_OF = [
        'AS' => 'US', 'GU' => 'US', 'MP' => 'US', 'PR' => 'US', 'VI' => 'US', 'BL' => 'FR', 'GF' => 'FR', 'GP' => 'FR',
        'MF' => 'FR', 'MQ' => 'FR', 'NC' => 'FR', 'PF' => 'FR', 'PM' => 'FR', 'RE' => 'FR', 'WF' => 'FR', 'YT' => 'FR',
        'GG' => 'GB', 'IM' => 'GB', 'JE' => 'GB', 'AX' => 'FI', 'BQ' => 'NL', 'SJ' => 'NO',
    ];

    /** @var array<string, Result|null> the answers of this request, null being a lookup that failed */
    private array $found = [];

    public function __construct(
        private readonly Settings $settings,
        private readonly Buyer $buyer,
        private readonly Lookup $lookup,
        private readonly LoggerInterface $logger,
        private readonly CacheInterface $cache,
    ) {
    }

    /** What an order matches, or null: nothing, or an address there is nothing to know of. */
    public function order(string $billingCountry, ?int $store): ?Verdict
    {
        $ip = $this->buyer->address();
        if ($ip === null || Bogon::isBogon($ip)) {
            // Behind a proxy the store isn't told of, every order looks like this one.
            $this->logger->warning('InternetData: an order came from ' . ($ip ?? 'no address') . ', which is no '
                . 'buyer\'s. If a proxy stands in front of this store, name it under Trusted Proxies.');
            return null;
        }
        $allowlist = $this->settings->allowlist($store);
        if ($allowlist->coversAddress($ip)) {
            return null;
        }
        $result = $this->find($ip, $store);
        if ($result === null) {
            return $this->settings->failsClosed($store)
                ? new Verdict(['unavailable'], $ip, $billingCountry, null)
                : null;
        }
        if ($allowlist->coversAsn((int) $result->asn->asn)) {
            return null;
        }
        $signals = $this->matched($result, strtoupper($billingCountry), $store);
        return $signals === [] ? null : new Verdict($signals, $ip, strtoupper($billingCountry), $result);
    }

    /** @return list<string> */
    private function matched(Result $result, string $billingCountry, ?int $store): array
    {
        $matched = [];
        $unanswered = [];
        $skipCarrierProxies = $this->settings->skipsCarrierProxies($store);
        foreach ($this->settings->signals($store) as $signal) {
            $holds = Signals::holds($signal, $result, $skipCarrierProxies);
            if ($holds === null) {
                $unanswered[] = (string) Signals::label($signal);
            } elseif ($holds) {
                $matched[] = $signal;
            }
        }
        $this->tellUnanswered(implode(', ', $unanswered));
        // An order from an unknown country matches neither kind of list, nor differs from the one it is billed to.
        $country = (string) $result->location->country;
        if ($country === '') {
            return $matched;
        }
        $countries = $this->settings->countries($store);
        $listed = in_array($country, $countries, true);
        if ($countries !== [] && $listed !== $this->settings->allowsOnlyCountries($store)) {
            $matched[] = 'country';
        }
        if ($this->settings->comparesBillingCountry($store) && $billingCountry !== ''
            && (self::PART_OF[$billingCountry] ?? $billingCountry) !== (self::PART_OF[$country] ?? $country)) {
            $matched[] = 'billing';
        }
        return $matched;
    }

    /** One process can answer many requests, as Magento's GraphQL application server does. */
    public function _resetState(): void
    {
        $this->found = [];
    }

    /** Once a day, since every order would say the same. */
    private function tellUnanswered(string $signals): void
    {
        $told = 'internetdata_unanswered_' . hash('sha256', $signals);
        if ($signals !== '' && $this->cache->load($told) === false) {
            $this->cache->save('1', $told, [], 86400);
            $this->logger->notice("InternetData: your rules on $signals never match, since your plan doesn't answer "
                . 'them: https://internetdata.io/pricing');
        }
    }

    private function find(string $ip, ?int $store): ?Result
    {
        if (!array_key_exists($ip, $this->found)) {
            $this->found[$ip] = null;
            try {
                $key = $this->settings->apiKey($store);
                if ($key === '') {
                    throw new \RuntimeException('no API key is set');
                }
                $this->found[$ip] = $this->lookup->find($key, $this->settings->apiUrl(), $ip);
            } catch (\Throwable $e) {
                // Whatever it is, a key Magento can't decrypt among them, it never stops a checkout by itself.
                $this->logger->error('InternetData: an order couldn\'t be checked: ' . $e->getMessage());
            }
        }
        return $this->found[$ip];
    }
}
