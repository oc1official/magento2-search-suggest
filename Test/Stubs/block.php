<?php
declare(strict_types=1);

namespace Magento\Framework\View\Element\Template {
    class Context
    {
    }
}

namespace Magento\Framework\View\Element {
    class Template
    {
        public function __construct(Template\Context $context, array $data = [])
        {
        }

        public function getUrl($route = '', $params = []): string
        {
            return 'https://shop.example/' . $route;
        }

        public function getViewFileUrl($fileId, array $params = []): string
        {
            return 'https://shop.example/static/frontend/' . $fileId;
        }
    }
}

namespace Furman\SearchSuggest\Block {
    function __(string $text, mixed ...$arguments): string
    {
        return $text;
    }
}
