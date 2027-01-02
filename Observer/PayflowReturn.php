<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Observer;

use InternetData\OrderCheck\Model\Hold;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;

/**
 * PayPal's Payflow tells the store of a payment before the buyer is back, so the order is on hold by then. Magento's page
 * for their return takes any state but a few for a declined payment, and has them pay again. So that page alone reads the
 * order as the paid one it is. It saves nothing, and an order saved like this would go back on hold.
 */
class PayflowReturn implements ObserverInterface
{
    private const PAGES = ['paypal_payflow_returnurl', 'paypal_payflowadvanced_returnurl'];

    public function __construct(private readonly Http $request, private readonly Hold $hold)
    {
    }

    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getData('order');
        if ($order instanceof Order && $order->getState() === Order::STATE_HOLDED
            && in_array(strtolower((string) $this->request->getFullActionName()), self::PAGES, true)
            && $this->hold->isHeld($order)) {
            $order->setState(Order::STATE_PROCESSING);
        }
    }
}
