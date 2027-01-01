<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;

/** The settings under Stores > Configuration > Sales > InternetData Order Check, for one store. */
class Settings
{
    public const OFF = 'off';
    public const NOTE = 'note';
    public const HOLD = 'hold';
    public const REFUSE = 'refuse';

    public const COUNTRIES_BLOCK = 'block';
    public const COUNTRIES_ALLOW = 'allow';

    /** What Trusted Proxies takes in place of Fastly's own addresses. */
    public const FASTLY = 'fastly';

    private const PATH = 'internetdata_order_check/';

    /** Fastly's own module is Magento's page cache, as it is in Adobe Commerce on cloud infrastructure. */
    private const CACHE = 'system/full_page_cache/caching_application';
    private const FASTLY_CACHE = '42';

    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly EncryptorInterface $encryptor,
    ) {
    }

    public function action(?int $store = null): string
    {
        return $this->value('general/action', $store) ?: self::OFF;
    }

    public function apiKey(?int $store = null): string
    {
        $stored = $this->value('general/api_key', $store);
        // Magento encrypts it on saving, and one written into env.php or an environment variable may not be.
        $key = preg_match('/^\d+:\d+:/', $stored) === 1 ? $this->encryptor->decrypt($stored) : $stored;
        return trim($key);
    }

    /** Where lookups go, which only the tests change, in env.php. */
    public function apiUrl(): string
    {
        return $this->value('general/api_url', null);
    }

    /** @return list<string> */
    public function signals(?int $store = null): array
    {
        return array_values(array_intersect($this->entries('rules/signals', $store), Signals::ALL));
    }

    /** @return list<string> */
    public function countries(?int $store = null): array
    {
        return $this->entries('rules/countries', $store);
    }

    public function allowsOnlyCountries(?int $store = null): bool
    {
        return $this->value('rules/countries_mode', $store) === self::COUNTRIES_ALLOW;
    }

    public function skipsCarrierProxies(?int $store = null): bool
    {
        return $this->value('rules/skip_carrier_proxies', $store) === '1';
    }

    public function comparesBillingCountry(?int $store = null): bool
    {
        return $this->value('rules/billing_country', $store) === '1';
    }

    public function failsClosed(?int $store = null): bool
    {
        return $this->value('rules/fail_closed', $store) === '1';
    }

    public function allowlist(?int $store = null): Allowlist
    {
        return Allowlist::parse($this->value('rules/allowlist', $store));
    }

    public function message(?int $store = null): string
    {
        return trim($this->value('rules/message', $store));
    }

    /** @return list<string> */
    public function trustedProxies(): array
    {
        return array_values(array_diff($this->proxies(), [self::FASTLY]));
    }

    public function isBehindFastly(): bool
    {
        return in_array(self::FASTLY, $this->proxies(), true)
            || (string) $this->config->getValue(self::CACHE) === self::FASTLY_CACHE;
    }

    /** @return list<string> */
    private function proxies(): array
    {
        return Lines::of(strtolower($this->value('network/trusted_proxies', null)));
    }

    /** @return list<string> */
    private function entries(string $path, ?int $store): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $this->value($path, $store))), 'strlen'));
    }

    private function value(string $path, ?int $store): string
    {
        return (string) $this->config->getValue(self::PATH . $path, ScopeInterface::SCOPE_STORE, $store);
    }
}
