<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Plugin;

use InternetData\OrderCheck\Model\Refusal;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\AddressInterface;
use Magento\Quote\Model\MaskedQuoteIdToQuoteIdInterface;
use Magento\Quote\Model\Quote;
use Magento\WebapiAsync\Controller\Rest\Asynchronous\InputParamsResolver;

/**
 * Refuses an order sent through Magento's asynchronous REST API as it is sent. A queue worker places it later, and by then
 * nothing says where its buyer is.
 */
class RefuseQueuedOrder
{
    /** What the services that place a cart's order are called, a guest's and a customer's: each takes the cart first. */
    private const PLACES_ORDER = '/PlaceOrder$/i';

    public function __construct(
        private readonly Refusal $refusal,
        private readonly CartRepositoryInterface $carts,
        private readonly MaskedQuoteIdToQuoteIdInterface $cartIds,
    ) {
    }

    /**
     * @param array<int, array<int, mixed>> $calls the parameters of each call the request makes, more than one in bulk
     * @return array<int, array<int, mixed>>
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function afterResolve(InputParamsResolver $subject, array $calls): array
    {
        $route = $subject->getRoute();
        if (preg_match(self::PLACES_ORDER, (string) $route->getServiceMethod()) !== 1) {
            return $calls;
        }
        // A guest's cart goes by an ID no one can guess, and a customer's by its own.
        $isGuest = stripos((string) $route->getServiceClass(), 'guest') !== false;
        foreach ($calls as $call) {
            $quote = $this->cart((string) ($call[0] ?? ''), $isGuest);
            if ($quote !== null) {
                $this->refusal->ofQueued($quote, $this->billingCountry($quote, $call));
            }
        }
        return $calls;
    }

    /** Null for a cart that doesn't exist, whose order the queue worker can't place either. */
    private function cart(string $id, bool $isGuest): ?Quote
    {
        try {
            $quote = $this->carts->get($isGuest ? $this->cartIds->execute($id) : (int) $id);
        } catch (NoSuchEntityException) {
            return null;
        }
        return $quote instanceof Quote ? $quote : null;
    }

    /** @param array<int, mixed> $call its billing address, where it has one, is the order's */
    private function billingCountry(Quote $quote, array $call): string
    {
        foreach ($call as $parameter) {
            if ($parameter instanceof AddressInterface) {
                return (string) $parameter->getCountryId();
            }
        }
        return (string) $quote->getBillingAddress()->getCountryId();
    }
}
