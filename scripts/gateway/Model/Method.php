<?php

declare(strict_types=1);

namespace InternetDataTest\Gateway\Model;

use Magento\Payment\Model\Method\AbstractMethod;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Item;

class Method extends AbstractMethod
{
    protected $_code = 'internetdata_test';
    protected $_isInitializeNeeded = true;
    protected $_canCapture = true;

    /** Services leave an unpaid order in either state, so what needs shipping is new here and the rest waits for payment. */
    public function initialize($paymentAction, $stateObject)
    {
        $items = $this->getInfoInstance()->getOrder()->getAllItems();
        $new = array_filter($items, static fn (Item $item): bool => !$item->getIsVirtual()) !== [];
        $stateObject->setState($new ? Order::STATE_NEW : Order::STATE_PENDING_PAYMENT);
        $stateObject->setStatus($new ? 'pending' : 'pending_payment');
        return $this;
    }
}
