<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Model;

use InternetData\Result;
use Magento\Framework\Phrase;

/** What a check found of one order that matched. */
class Verdict
{
    /** What a buyer can turn off and try again. */
    private const TURNED_OFF = ['vpn', 'tor', 'pubproxy', 'resproxy', 'mobproxy', 'dcproxy', 'ispproxy', 'relay'];

    /** @param list<string> $signals what matched, or `unavailable` where the check failed and failures match */
    public function __construct(
        public readonly array $signals,
        public readonly string $ip,
        public readonly string $billing,
        public readonly ?Result $result,
    ) {
    }

    /** For the order's history: "InternetData: placed through a VPN (mullvad), from NL, …, 185.65.134.1." */
    public function note(): Phrase
    {
        if ($this->signals === ['unavailable']) {
            return __('InternetData couldn\'t check where this order was placed from (%1).', $this->ip);
        }
        $through = [];
        foreach (array_diff($this->signals, ['country', 'billing']) as $signal) {
            $provider = $this->result === null ? '' : Signals::provider($signal, $this->result);
            $through[] = Signals::label($signal) . ($provider === '' ? '' : ' (' . $provider . ')');
        }
        $country = (string) $this->result?->location->country;
        $from = implode(', ', array_filter([$country, (string) $this->result?->asn->name, $this->ip], 'strlen'));
        $note = $through === []
            ? __('InternetData: placed from %1.', $from)
            : __('InternetData: placed through %1, from %2.', implode(', ', $through), $from);
        return in_array('billing', $this->signals, true)
            ? __('%1 It is billed to %2.', $note, $this->billing)
            : $note;
    }

    /** What a refused buyer reads. */
    public function message(): Phrase
    {
        if (array_intersect($this->signals, self::TURNED_OFF) !== []) {
            return __('Your order can\'t be placed through a VPN, a proxy or Tor. Turn it off and try again.');
        }
        if ($this->signals === ['unavailable']) {
            return __('Your order can\'t be placed just now. Try again in a minute.');
        }
        return __('Your order can\'t be placed from where you are connecting. Contact us if you think that is wrong.');
    }

    /** @return array<string, mixed> for the order's own record */
    public function toArray(): array
    {
        return [
            'signals' => $this->signals,
            'ip' => $this->ip,
            'country' => (string) $this->result?->location->country,
            'billing_country' => $this->billing,
            'asn' => (int) $this->result?->asn->asn,
            'network' => (string) $this->result?->asn->name,
        ];
    }
}
