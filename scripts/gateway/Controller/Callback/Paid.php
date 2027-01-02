<?php

declare(strict_types=1);

namespace InternetDataTest\Gateway\Controller\Callback;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;

/** The service's own server says that an order is paid, or refunded in full. */
class Paid implements HttpGetActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly OrderRepositoryInterface $orders,
        private readonly JsonFactory $json,
    ) {
    }

    public function execute(): ResultInterface
    {
        $order = $this->orders->get((int) $this->request->getParam('order'));
        if ($this->request->getParam('captured') === null) {
            $order->getPayment()->setTransactionId('paid-' . $order->getEntityId())
                ->setAdditionalInformation('secure_silent_post_hash', 'ours')
                ->registerCaptureNotification($order->getBaseGrandTotal(), true);
            $this->orders->save($order);
        }
        if ($this->request->getParam('moves') !== null) {
            // As many services' modules do, whatever the order's state is by then.
            $order->setState(Order::STATE_PROCESSING)->setStatus('processing');
            $this->orders->save($order);
        }
        if ($this->request->getParam('refunded') !== null) {
            $order->getPayment()->setParentTransactionId('paid-' . $order->getEntityId())
                ->setTransactionId('refunded-' . $order->getEntityId())
                ->registerRefundNotification($order->getBaseGrandTotal());
            $this->orders->save($order);
        }
        return $this->json->create()->setData(['state' => $order->getState(), 'number' => $order->getIncrementId()]);
    }
}
