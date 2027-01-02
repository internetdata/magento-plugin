<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Model;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Checkout\Model\Session;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\State;
use Magento\Framework\Module\Manager;
use Magento\LoginAsCustomerApi\Api\GetLoggedAsCustomerAdminIdInterface;
use Magento\Quote\Model\Quote;
use Psr\Log\LoggerInterface;

/** Whether an order is being placed by its own buyer, from the buyer's address. */
class Placement
{
    /** Where buyers check out. An order made in the admin or by a cron job has no buyer's address. */
    private const AREAS = [Area::AREA_FRONTEND, Area::AREA_WEBAPI_REST, Area::AREA_WEBAPI_SOAP, Area::AREA_GRAPHQL];

    /** Who calls the API in a buyer's place: an admin, or an integration such as a marketplace's. */
    private const NOT_BUYERS = [UserContextInterface::USER_TYPE_ADMIN, UserContextInterface::USER_TYPE_INTEGRATION];

    /** The checkout's own calls, a guest's and a customer's. */
    private const CART_CALL = '#/V1/(?:guest-carts|carts/mine)/#i';

    /**
     * Where the PayPal, Apple Pay and Google Pay buttons on a product page end, in the buyer's own browser. Magento's
     * Payment Services makes a cart for them that is neither the checkout's nor, for a guest, anyone's.
     */
    private const BUTTONS = 'paymentservicespaypal_smartbuttons_placeorder';

    public function __construct(
        private readonly State $state,
        private readonly UserContextInterface $user,
        private readonly GetLoggedAsCustomerAdminIdInterface $staff,
        private readonly Manager $modules,
        private readonly Session $session,
        private readonly CustomerSession $customer,
        private readonly Http $request,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function isByBuyer(Quote $quote): bool
    {
        $area = $this->state->getAreaCode();
        if (!in_array($area, self::AREAS, true)
            || in_array((int) $this->user->getUserType(), self::NOT_BUYERS, true)
            || $this->isStaff()) {
            return false;
        }
        if ($area === Area::AREA_GRAPHQL || $area === Area::AREA_WEBAPI_SOAP
            || preg_match(self::CART_CALL, (string) $this->request->getServer('REQUEST_URI', '')) === 1
            || (int) $this->session->getQuoteId() === (int) $quote->getId()
            || $this->isCustomersOwn($quote)
            || ($area === Area::AREA_FRONTEND && strtolower((string) $this->request->getFullActionName()) === self::BUTTONS)) {
            return true;
        }
        // Some payment services place the order from their own server once the buyer has paid. Its address says nothing
        // of the buyer, and refusing it would leave a paid order missing.
        $this->logger->info('InternetData: an order was placed for its buyer, by a payment service say, so where the '
            . 'buyer is wasn\'t checked.');
        return false;
    }

    /** Staff logged in as a customer. Many stores turn that feature off, and nothing implements the interface then. */
    private function isStaff(): bool
    {
        return $this->modules->isEnabled('Magento_LoginAsCustomer') && $this->staff->execute() > 0;
    }

    /**
     * Magento's Instant Purchase makes a cart of its own, beside the one in the customer's session. A customer's app has a
     * token in place of a session, and may order by a payment module's route.
     */
    private function isCustomersOwn(Quote $quote): bool
    {
        $customer = (int) $quote->getCustomerId();
        $token = (int) $this->user->getUserType() === UserContextInterface::USER_TYPE_CUSTOMER ? (int) $this->user->getUserId() : 0;
        return $customer > 0 && ($customer === (int) $this->customer->getCustomerId() || $customer === $token);
    }
}
