<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class Audience implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'everyone', 'label' => __('Everyone')],
            ['value' => 'logged_in', 'label' => __('Logged-in customers only')],
        ];
    }
}
