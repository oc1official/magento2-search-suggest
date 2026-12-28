<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class StockMode implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'demote', 'label' => __('Show after available')],
            ['value' => 'hide', 'label' => __('Hide')],
            ['value' => 'normal', 'label' => __('No change')],
        ];
    }
}
