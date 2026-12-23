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
        $store = (int) $quote->getStoreId();
        if ($this->settings->action($store) !== Settings::REFUSE || !$this->placement->isByBuyer($quote)) {
            return;
        }
        $verdict = $this->check->order((string) $quote->getBillingAddress()->getCountryId(), $store);
        if ($verdict !== null) {
            $message = $this->settings->message($store);
            throw new LocalizedException($message === '' ? $verdict->message() : __($message), null, self::CODE);
        }
    }
}
