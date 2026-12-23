<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Model\Config\Backend;

use InternetData\OrderCheck\Model\Address;
use InternetData\OrderCheck\Model\Lines;
use InternetData\OrderCheck\Model\Settings;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

/** Refuses to save a proxy that is no address, no range and not `fastly`. */
class Ranges extends Value
{
    /** @throws LocalizedException */
    public function beforeSave()
    {
        foreach (Lines::of((string) $this->getValue()) as $entry) {
            if (Address::block($entry) === null && strtolower($entry) !== Settings::FASTLY) {
                throw new LocalizedException(__('Trusted Proxies has "%1", which is no address or range.', $entry));
            }
        }
        return parent::beforeSave();
    }
}
