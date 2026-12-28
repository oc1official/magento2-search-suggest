<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Block;

use Furman\SearchSuggest\Model\Config;
use Magento\Framework\View\Element\Template;

class Init extends Template
{
    private const INIT_COMPONENT = 'Furman_SearchSuggest/js/suggest';

    private readonly Config $suggestConfig;

    public function __construct(Template\Context $context, Config $config, array $data = [])
    {
        parent::__construct($context, $data);
        $this->suggestConfig = $config;
    }

    public function getInitJson(): string
    {
        $cfg = [
            'url' => $this->getUrl('searchsuggest/ajax/index'),
            'inputSelector' => $this->suggestConfig->getInputSelector(),
            'minLength' => $this->suggestConfig->getMinLength(),
            'delay' => $this->suggestConfig->getDelay(),
            'cssUrl' => $this->getViewFileUrl('Furman_SearchSuggest::css/suggest.css'),
            'colors' => [
                'accent' => $this->suggestConfig->getAccentColor(),
                'buttonBackground' => $this->suggestConfig->getButtonBackground(),
                'buttonText' => $this->suggestConfig->getButtonTextColor(),
            ],
            'texts' => [
                'all' => (string) __('See all results'),
                'similar' => (string) __('No exact results for "%1". Similar products:'),
                'none' => (string) __('No products for "%1"'),
                'unavailable' => (string) __('Temporarily unavailable'),
                'count' => (string) __('Number of results: %1'),
                'listLabel' => (string) __('Search suggestions'),
            ],
        ];

        return json_encode(
            ['*' => [self::INIT_COMPONENT => $cfg]],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );
    }
}
