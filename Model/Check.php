<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Model;

use InternetData\Bogon;
use InternetData\InternetDataException;
use InternetData\Result;
use Psr\Log\LoggerInterface;

/** Judges where an order is placed from against a store's rules. */
class Check
{
    /** @var array<string, Result|null> the answers of this request, null being a lookup that failed */
    private array $found = [];

    public function __construct(
        private readonly Settings $settings,
        private readonly Buyer $buyer,
        private readonly Lookup $lookup,
        private readonly LoggerInterface $logger,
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
        foreach ($this->settings->signals($store) as $signal) {
            $holds = Signals::holds($signal, $result);
            if ($holds === null) {
                $this->logger->notice('InternetData: a rule on ' . Signals::label($signal) . ' never matches, since '
                    . 'your plan doesn\'t answer it: https://internetdata.io/pricing');
            } elseif ($holds) {
                $matched[] = $signal;
            }
        }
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
        if ($this->settings->comparesBillingCountry($store) && $billingCountry !== '' && $billingCountry !== $country) {
            $matched[] = 'billing';
        }
        return $matched;
    }

    private function find(string $ip, ?int $store): ?Result
    {
        if (!array_key_exists($ip, $this->found)) {
            $this->found[$ip] = null;
            $key = $this->settings->apiKey($store);
            try {
                if ($key === '') {
                    throw new \RuntimeException('no API key is set');
                }
                $this->found[$ip] = $this->lookup->find($key, $this->settings->apiUrl(), $ip);
            } catch (InternetDataException | \RuntimeException $e) {
                $this->logger->error('InternetData: an order couldn\'t be checked: ' . $e->getMessage());
            }
        }
        return $this->found[$ip];
    }
}
