<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Observer;

use InternetData\OrderCheck\Model\Check;
use InternetData\OrderCheck\Model\Hold;
use InternetData\OrderCheck\Model\Placement;
use InternetData\OrderCheck\Model\Settings;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Model\Order;

/** Keeps with an order, just before it exists, what was found of where its buyer is. */
class CheckOrder implements ObserverInterface
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Placement $placement,
        private readonly Check $check,
    ) {
    }

    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getData('order');
        $quote = $observer->getEvent()->getData('quote');
        if (!$order instanceof Order || !$quote instanceof Quote) {
            return;
        }
        $store = (int) $order->getStoreId();
        $action = $this->settings->action($store);
        if (!in_array($action, [Settings::NOTE, Settings::HOLD], true) || !$this->placement->isByBuyer($quote)) {
            return;
        }
        $verdict = $this->check->order((string) $order->getBillingAddress()?->getCountryId(), $store);
        if ($verdict === null) {
            return;
        }
        $order->setData('internetdata_check', json_encode(
            $verdict->toArray() + ($action === Settings::HOLD ? ['hold' => Hold::WAITING] : []),
            JSON_THROW_ON_ERROR,
        ));
        $order->setData(PlacedOrder::NOTE, $verdict->note());
    }
}
