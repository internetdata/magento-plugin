<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Model\Config\Source;

use InternetData\OrderCheck\Model\Settings;
use Magento\Framework\Data\OptionSourceInterface;

class Action implements OptionSourceInterface
{
    /** @return list<array{value: string, label: mixed}> */
    public function toOptionArray(): array
    {
        return [
            ['value' => Settings::OFF, 'label' => __('Nothing: Orders Aren\'t Checked')],
            ['value' => Settings::NOTE, 'label' => __('Write a Note on It')],
            ['value' => Settings::HOLD, 'label' => __('Put It on Hold for Review')],
            ['value' => Settings::REFUSE, 'label' => __('Refuse It')],
        ];
    }
}
