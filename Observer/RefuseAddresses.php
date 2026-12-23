<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Observer;

use InternetData\OrderCheck\Model\Refusal;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Quote\Model\Quote;

/** Checkout with multiple addresses makes its orders itself, so it is refused here, before any of them is placed. */
class RefuseAddresses implements ObserverInterface
{
    public function __construct(private readonly Refusal $refusal)
    {
    }

    /** @throws \Magento\Framework\Exception\LocalizedException */
    public function execute(Observer $observer): void
    {
        $quote = $observer->getEvent()->getData('quote');
        if ($quote instanceof Quote) {
            $this->refusal->of($quote);
        }
    }
}
