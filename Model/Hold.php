<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Model\Order;

/**
 * Puts an order that matched on hold, once. A held order takes no payment, so one its buyer has yet to pay for waits
 * until it is paid.
 */
class Hold
{
    public const WAITING = 'waiting';
    private const DONE = 'done';

    /** As an order is placed. */
    public function placed(Order $order): void
    {
        if ($order->getState() === Order::STATE_PROCESSING
            || ($order->getState() === Order::STATE_NEW && !$this->isToBePaidOnline($order))) {
            $this->hold($order);
        }
    }

    /** As an order is saved, before Magento completes one that has nothing to ship. */
    public function saved(Order $order): void
    {
        if (!$this->isWaiting($order)) {
            $this->holdAgain($order);
            return;
        }
        // Paid by an invoice made in this same request, which is where Magento moves it on to processing.
        if ($order->getState() === Order::STATE_NEW && $order->getIsInProcess()) {
            $order->setState(Order::STATE_PROCESSING)
                ->setStatus($order->getConfig()->getStateDefaultStatus(Order::STATE_PROCESSING));
        }
        if ($order->getState() === Order::STATE_PROCESSING) {
            $this->hold($order);
        }
    }

    private function hold(Order $order): void
    {
        if (!$this->isWaiting($order) || !$order->canHold()) {
            return;
        }
        try {
            $order->hold();
        } catch (LocalizedException) {
            return;
        }
        // Whoever releases it has looked at it, so it isn't held again.
        $check = json_decode($order->getData('internetdata_check'), true);
        $order->setData('internetdata_check', json_encode(['hold' => self::DONE] + $check, JSON_THROW_ON_ERROR));
        $order->addCommentToStatusHistory((string) __('InternetData: held for review.'));
    }

    /**
     * Some payment modules move an order on to processing themselves, in the request that placed it or in one days later.
     * That is no release, which clears the state the order had before its hold. What they moved it to is what a release
     * then gives back.
     */
    private function holdAgain(Order $order): void
    {
        if (!$this->isHeld($order) || $order->getState() !== Order::STATE_PROCESSING) {
            return;
        }
        if ($this->isRefunded($order)) {
            // Left to Magento, an order of virtual products would be completed, as though somebody had released it.
            $order->setState(Order::STATE_CLOSED)
                ->setStatus($order->getConfig()->getStateDefaultStatus(Order::STATE_CLOSED));
            return;
        }
        // Its goods have gone out, so a hold would only keep staff from finishing or refunding it.
        if (!$order->getIsVirtual() && !$order->canShip()) {
            return;
        }
        $status = $order->getStatus();
        if (!in_array($status, $order->getConfig()->getStateStatuses(Order::STATE_PROCESSING, false), true)) {
            // The state alone was moved. A status the order was held with as processing is still the one to give back.
            $status = $order->getHoldBeforeState() === Order::STATE_PROCESSING
                ? $order->getHoldBeforeStatus()
                : $order->getConfig()->getStateDefaultStatus(Order::STATE_PROCESSING);
        }
        $order->setHoldBeforeState(Order::STATE_PROCESSING)
            ->setHoldBeforeStatus($status)
            ->setState(Order::STATE_HOLDED)
            ->setStatus($order->getConfig()->getStateDefaultStatus(Order::STATE_HOLDED));
        $order->addCommentToStatusHistory((string) __('InternetData: still held for review. Use Unhold to release it.'));
    }

    /** Refunded in full with nothing left to ship. Money given back for no items leaves goods that could still go out. */
    private function isRefunded(Order $order): bool
    {
        return (float) $order->getBaseTotalRefunded() > 0 && !$order->canCreditmemo() && !$order->canInvoice()
            && !$order->canShip();
    }

    /** Whether this module holds the order and nobody has released it, whatever state it is in just now. */
    public function isHeld(Order $order): bool
    {
        return $this->step($order) === self::DONE && (string) $order->getHoldBeforeState() !== '';
    }

    private function isWaiting(Order $order): bool
    {
        return $this->step($order) === self::WAITING;
    }

    private function step(Order $order): string
    {
        $check = $order->getData('internetdata_check');
        return is_string($check) ? (string) (json_decode($check, true)['hold'] ?? '') : '';
    }

    private function isToBePaidOnline(Order $order): bool
    {
        $payment = $order->getPayment();
        return (float) $order->getBaseTotalDue() > 0 && $payment !== null
            && !$payment->getMethodInstance()->isOffline();
    }
}
