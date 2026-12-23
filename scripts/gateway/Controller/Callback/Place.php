<?php

declare(strict_types=1);

namespace InternetDataTest\Gateway\Controller\Callback;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\MaskedQuoteIdToQuoteIdInterface;
use Magento\Quote\Model\QuoteManagement;

/** The service's own server places the order of a buyer who has paid it. */
class Place implements HttpGetActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly MaskedQuoteIdToQuoteIdInterface $ids,
        private readonly CartRepositoryInterface $carts,
        private readonly QuoteManagement $quotes,
        private readonly JsonFactory $json,
    ) {
    }

    public function execute(): ResultInterface
    {
        $quote = $this->carts->get($this->ids->execute((string) $this->request->getParam('cart')));
        $quote->setCustomerEmail('buyer@example.com')->setCustomerIsGuest(true)->setCustomerFirstname('Ada');
        $quote->getBillingAddress()->setEmail('buyer@example.com');
        $quote->getPayment()->importData(['method' => 'internetdata_test']);
        $quote->collectTotals();
        return $this->json->create()->setData(['id' => $this->quotes->submit($quote)->getEntityId()]);
    }
}
