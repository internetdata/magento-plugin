<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Plugin;

use InternetData\OrderCheck\Model\Refusal;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteManagement;

/**
 * Refuses an order at the start of the step every checkout ends in. Any later, and Magento has taken its stock and kept
 * its new addresses, neither of which it undoes for a refusal.
 */
class RefuseOrder
{
    public function __construct(private readonly Refusal $refusal)
    {
    }

    /** @throws \Magento\Framework\Exception\LocalizedException */
    public function beforeSubmit(QuoteManagement $subject, Quote $quote): void
    {
        $this->refusal->of($quote);
    }
}
