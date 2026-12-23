<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Model\Order;

/**
 * Puts an order that matched on hold, once: as it is placed, or as soon as it is paid where that comes later. Holding
 * one that still waits for its payment would keep the payment out.
 */
class HoldOrder implements ObserverInterface
{
    public const WAITING = 'waiting';
    public const DONE = 'done';

    private const READY = [Order::STATE_NEW, Order::STATE_PROCESSING];

    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getData('order');
        if (!$order instanceof Order || !is_string($order->getData('internetdata_check'))) {
            return;
        }
        $check = json_decode($order->getData('internetdata_check'), true);
        if (($check['hold'] ?? '') !== self::WAITING || !in_array($order->getState(), self::READY, true)) {
            return;
        }
        // A new order is saved once before it is placed.
        if ($order->getState() === Order::STATE_NEW && $observer->getEvent()->getName() !== 'sales_order_place_after') {
            return;
        }
        if (!$order->canHold()) {
            return;
        }
        try {
            $order->hold();
        } catch (LocalizedException) {
            return;
        }
        // Whoever releases it has looked at it, so it isn't held again.
        $check['hold'] = self::DONE;
        $order->setData('internetdata_check', json_encode($check, JSON_THROW_ON_ERROR));
        $order->addCommentToStatusHistory(__('InternetData: held for review.'));
    }
}
