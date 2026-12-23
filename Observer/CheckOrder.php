<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Observer;

use InternetData\OrderCheck\Model\Check;
use InternetData\OrderCheck\Model\Settings;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Model\Order;

/** The last step before an order exists: refuses it, or keeps with it what was found. */
class CheckOrder implements ObserverInterface
{
    /** Where buyers check out. An order made in the admin or by a cron job has no buyer's address. */
    private const AREAS = [Area::AREA_FRONTEND, Area::AREA_WEBAPI_REST, Area::AREA_WEBAPI_SOAP, Area::AREA_GRAPHQL];

    /** Who calls the API in a buyer's place: an admin, or an integration such as a marketplace's. */
    private const NOT_BUYERS = [UserContextInterface::USER_TYPE_ADMIN, UserContextInterface::USER_TYPE_INTEGRATION];

    /** GraphQL's UNABLE_TO_PLACE_ORDER. For an exception with no code it tells the buyer of a server error instead. */
    private const REFUSED = 1004;

    public function __construct(
        private readonly Settings $settings,
        private readonly Check $check,
        private readonly State $state,
        private readonly UserContextInterface $user,
    ) {
    }

    /** @throws LocalizedException for an order that is refused, which every checkout shows its buyer */
    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getData('order');
        if (!$order instanceof Order || !$this->byBuyer()) {
            return;
        }
        $store = (int) $order->getStoreId();
        $action = $this->settings->action($store);
        if ($action === Settings::OFF) {
            return;
        }
        $verdict = $this->check->order((string) $order->getBillingAddress()?->getCountryId(), $store);
        if ($verdict === null) {
            return;
        }
        if ($action === Settings::REFUSE) {
            $message = $this->settings->message($store);
            throw new LocalizedException($message === '' ? $verdict->message() : __($message), null, self::REFUSED);
        }
        $order->setData('internetdata_check', json_encode(
            $verdict->toArray() + ($action === Settings::HOLD ? ['hold' => HoldOrder::WAITING] : []),
            JSON_THROW_ON_ERROR,
        ));
        $order->setData(NoteOrder::NOTE, $verdict->note());
    }

    private function byBuyer(): bool
    {
        return in_array($this->state->getAreaCode(), self::AREAS, true)
            && !in_array((int) $this->user->getUserType(), self::NOT_BUYERS, true);
    }
}
