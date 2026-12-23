<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Model\Config\Source;

use InternetData\OrderCheck\Model\Settings;
use Magento\Framework\Data\OptionSourceInterface;

class CountriesMode implements OptionSourceInterface
{
    /** @return list<array{value: string, label: mixed}> */
    public function toOptionArray(): array
    {
        return [
            ['value' => Settings::COUNTRIES_BLOCK, 'label' => __('Placed from One of These Countries')],
            ['value' => Settings::COUNTRIES_ALLOW, 'label' => __('Placed from Any Other Country Than These')],
        ];
    }
}
