<?php
declare(strict_types=1);

// Minimal Magento controller, session and logger class stubs for running the tests without a Magento installation.
// Each stub is declared only when the real one does not exist.

namespace Magento\Framework\App {
    if (!interface_exists('Magento\Framework\App\RequestInterface')) {
        interface RequestInterface
        {
            public function getParam($key, $defaultValue = null);
        }
    }
}

namespace Magento\Framework\App\Request {
    if (!class_exists('Magento\Framework\App\Request\Http')) {
        class Http implements \Magento\Framework\App\RequestInterface
        {
            public function getParam($key, $defaultValue = null)
            {
            }

            public function getParams()
            {
            }

            public function getQueryValue($name = null, $default = null)
            {
            }
        }
    }
}

namespace Magento\Framework\App\Action {
    if (!interface_exists('Magento\Framework\App\Action\HttpGetActionInterface')) {
        interface HttpGetActionInterface
        {
            public function execute();
        }
    }
    if (!class_exists('Magento\Framework\App\Action\Context')) {
        class Context
        {
            public function getRequest()
            {
            }

            public function getResponse()
            {
            }
        }
    }
    if (!class_exists('Magento\Framework\App\Action\AbstractAction')) {
        abstract class AbstractAction
        {
            protected $_request;
            protected $_response;

            public function __construct(Context $context)
            {
                $this->_request = $context->getRequest();
                $this->_response = $context->getResponse();
            }

            public function getRequest()
            {
                return $this->_request;
            }

            public function getResponse()
            {
                return $this->_response;
            }
        }
    }
    if (!class_exists('Magento\Framework\App\Action\Action')) {
        abstract class Action extends AbstractAction
        {
        }
    }
}

namespace Magento\Framework\App\Response {
    if (!class_exists('Magento\Framework\App\Response\Http')) {
        class Http
        {
            public function setHeader($name, $value, $replace = false)
            {
                return $this;
            }

            public function setPublicHeaders($ttl)
            {
            }

            public function setNoCacheHeaders()
            {
            }
        }
    }
}

namespace Magento\Framework\Controller\Result {
    if (!class_exists('Magento\Framework\Controller\Result\Json')) {
        class Json
        {
            public function setHttpResponseCode($httpCode)
            {
                return $this;
            }

            public function setData($data, $cycleCheck = false, $options = [])
            {
                return $this;
            }
        }
    }
    if (!class_exists('Magento\Framework\Controller\Result\JsonFactory')) {
        class JsonFactory
        {
            public function create(array $data = [])
            {
            }
        }
    }
}

namespace Magento\Store\Api\Data {
    if (!interface_exists('Magento\Store\Api\Data\StoreInterface')) {
        interface StoreInterface
        {
            public function getId();
        }
    }
}

namespace Magento\Store\Model {
    if (!interface_exists('Magento\Store\Model\StoreManagerInterface')) {
        interface StoreManagerInterface
        {
            public function getStore($storeId = null);
        }
    }
}

namespace Magento\Customer\Model {
    if (!class_exists('Magento\Customer\Model\Session')) {
        class Session
        {
            public function isLoggedIn()
            {
            }

            public function getCustomerGroupId()
            {
            }

            public function writeClose()
            {
            }
        }
    }
}

namespace Psr\Log {
    if (!interface_exists('Psr\Log\LoggerInterface')) {
        interface LoggerInterface
        {
            public function emergency(string|\Stringable $message, array $context = []): void;

            public function alert(string|\Stringable $message, array $context = []): void;

            public function critical(string|\Stringable $message, array $context = []): void;

            public function error(string|\Stringable $message, array $context = []): void;

            public function warning(string|\Stringable $message, array $context = []): void;

            public function notice(string|\Stringable $message, array $context = []): void;

            public function info(string|\Stringable $message, array $context = []): void;

            public function debug(string|\Stringable $message, array $context = []): void;

            public function log($level, string|\Stringable $message, array $context = []): void;
        }
    }
}
