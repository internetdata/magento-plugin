<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Plugin;

use InternetData\OrderCheck\Model\Hold;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order\Handler\State;

/** Holds an order as it is saved as paid, by whichever way its payment came. */
class HoldPaidOrder
{
    public function __construct(private readonly Hold $hold)
    {
    }

    public function beforeCheck(State $subject, Order $order): void
    {
        $this->hold->saved($order);
    }
}
