<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;

/** Refuses a buyer's order where the settings say to. */
class Refusal
{
    /** GraphQL's UNABLE_TO_PLACE_ORDER. For an exception with no code it tells the buyer of a server error instead. */
    private const CODE = 1004;

    public function __construct(
        private readonly Settings $settings,
        private readonly Placement $placement,
        private readonly Check $check,
    ) {
    }

    /** @throws LocalizedException for an order that is refused, which every checkout shows its buyer */
    public function of(Quote $quote): void
    {
        $this->judge($quote, (string) $quote->getBillingAddress()->getCountryId(), [Settings::REFUSE]);
    }

    /**
     * The same for an order that a queue worker places later, when nothing knows its buyer's address any more. One that
     * would be held is refused too, since there is no order yet to hold.
     *
     * @param ?string $billingCountry null where the call names no billing address: the cart's own can still change
     * @throws LocalizedException
     */
    public function ofQueued(Quote $quote, ?string $billingCountry): void
    {
        $actions = [Settings::REFUSE, Settings::HOLD];
        $store = (int) $quote->getStoreId();
        if ($billingCountry === null && $this->settings->comparesBillingCountry($store)
            && in_array($this->settings->action($store), $actions, true) && $this->placement->isByBuyer($quote)) {
            throw new LocalizedException(__('An order sent this way has to name its billing address.'), null, self::CODE);
        }
        $this->judge($quote, (string) $billingCountry, $actions);
    }

    /**
     * @param list<string> $actions the settings under which an order that matches is refused
     * @throws LocalizedException
     */
    private function judge(Quote $quote, string $billingCountry, array $actions): void
    {
        $store = (int) $quote->getStoreId();
        if (!in_array($this->settings->action($store), $actions, true) || !$this->placement->isByBuyer($quote)) {
            return;
        }
        $verdict = $this->check->order($billingCountry, $store);
        if ($verdict !== null) {
            $message = $this->settings->message($store);
            throw new LocalizedException($message === '' ? $verdict->message() : __($message), null, self::CODE);
        }
    }
}
