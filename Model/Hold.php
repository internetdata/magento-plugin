<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Sales\Model\Order;

/**
 * Puts an order that matched on hold, once. A held order takes no payment, so one its buyer has yet to pay for waits
 * until it is paid.
 */
class Hold implements ResetAfterRequestInterface
{
    public const WAITING = 'waiting';
    private const DONE = 'done';

    /** @var array<int, true> the orders this request has held */
    private array $held = [];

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
        if ($order->getId()) {
            $this->held[(int) $order->getId()] = true;
        }
    }

    /**
     * Some payment modules save an order as paid, then move it on to processing themselves and save it again. That is no
     * release, which clears the state the order had before its hold.
     */
    private function holdAgain(Order $order): void
    {
        if (isset($this->held[(int) $order->getId()]) && $order->getState() === Order::STATE_PROCESSING
            && (string) $order->getHoldBeforeState() !== '') {
            $order->setState(Order::STATE_HOLDED)
                ->setStatus($order->getConfig()->getStateDefaultStatus(Order::STATE_HOLDED));
        }
    }

    /** One process can answer many requests, as Magento's GraphQL application server does. */
    public function _resetState(): void
    {
        $this->held = [];
    }

    private function isWaiting(Order $order): bool
    {
        $check = $order->getData('internetdata_check');
        return is_string($check) && (json_decode($check, true)['hold'] ?? '') === self::WAITING;
    }

    private function isToBePaidOnline(Order $order): bool
    {
        $payment = $order->getPayment();
        return (float) $order->getBaseTotalDue() > 0 && $payment !== null
            && !$payment->getMethodInstance()->isOffline();
    }
}
