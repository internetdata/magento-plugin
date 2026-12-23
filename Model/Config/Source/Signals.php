<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Model\Config\Source;

use InternetData\OrderCheck\Model\Signals as Known;
use Magento\Framework\Data\OptionSourceInterface;

class Signals implements OptionSourceInterface
{
    /** @return list<array{value: string, label: mixed}> */
    public function toOptionArray(): array
    {
        $options = [];
        foreach (Known::ALL as $signal) {
            $options[] = ['value' => $signal, 'label' => ucfirst((string) Known::label($signal))];
        }
        return $options;
    }
}
