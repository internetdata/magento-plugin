<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Observer;

use InternetData\OrderCheck\Model\Hold;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;

/** Writes what was found among an order's comments as it is placed, which is when it first has a status to go with. */
class PlacedOrder implements ObserverInterface
{
    /** Where the note waits until then, which is no column. */
    public const NOTE = 'internetdata_note';

    public function __construct(private readonly Hold $hold)
    {
    }

    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getData('order');
        if (!$order instanceof Order || $order->getData(self::NOTE) === null) {
            return;
        }
        $order->addCommentToStatusHistory((string) $order->getData(self::NOTE));
        $order->unsetData(self::NOTE);
        $this->hold->placed($order);
    }
}
