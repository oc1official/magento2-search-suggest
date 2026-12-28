<?php
declare(strict_types=1);

// Minimal Magento interface stubs for running the tests without a Magento installation.
// Each stub is declared only when the real one does not exist.

namespace Magento\Framework\App\Config {
    if (!interface_exists('Magento\Framework\App\Config\ScopeConfigInterface', false)) {
        interface ScopeConfigInterface
        {
            public function getValue($path, $scopeType = 'default', $scopeCode = null);

            public function isSetFlag($path, $scopeType = 'default', $scopeCode = null);
        }
    }
}

namespace Magento\Store\Model {
    if (!interface_exists('Magento\Store\Model\ScopeInterface', false)) {
        interface ScopeInterface
        {
            const SCOPE_STORE = 'store';
        }
    }
}

namespace Magento\Framework\Data {
    if (!interface_exists('Magento\Framework\Data\OptionSourceInterface', false)) {
        interface OptionSourceInterface
        {
            public function toOptionArray();
        }
    }
}
