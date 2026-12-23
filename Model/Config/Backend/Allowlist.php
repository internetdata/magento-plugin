<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Model\Config\Backend;

use InternetData\OrderCheck\Model\Allowlist as Entries;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

/** Refuses to save an entry that would never match. */
class Allowlist extends Value
{
    /** @throws LocalizedException */
    public function beforeSave()
    {
        $wrong = Entries::invalid((string) $this->getValue());
        if ($wrong !== []) {
            throw new LocalizedException(
                __('Never Match has "%1", which is no address, range or AS number.', $wrong[0])
            );
        }
        return parent::beforeSave();
    }
}
