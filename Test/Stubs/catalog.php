<?php
declare(strict_types=1);

// Minimal Magento catalog and search class stubs for running the tests without a Magento installation.
// Each stub is declared only when the real one does not exist.

namespace Magento\Elasticsearch\SearchAdapter {
    if (!class_exists('Magento\Elasticsearch\SearchAdapter\ConnectionManager')) {
        class ConnectionManager
        {
            public function getConnection($options = [])
            {
            }
        }
    }
    if (!class_exists('Magento\Elasticsearch\SearchAdapter\SearchIndexNameResolver')) {
        class SearchIndexNameResolver
        {
            public function getIndexName($storeId, $indexerId)
            {
            }
        }
    }
}

namespace Magento\Catalog\Model {
    if (!class_exists('Magento\Catalog\Model\Config')) {
        class Config
        {
            public function getProductAttributes()
            {
            }
        }
    }
    if (!class_exists('Magento\Catalog\Model\Product')) {
        class Product
        {
            public function getId()
            {
            }

            public function getName()
            {
            }

            public function getProductUrl()
            {
            }

            public function isSalable()
            {
            }
        }
    }
}

namespace Magento\Catalog\Model\Product {
    if (!class_exists('Magento\Catalog\Model\Product\Visibility')) {
        class Visibility
        {
            public function getVisibleInSearchIds()
            {
            }
        }
    }
}

namespace Magento\Catalog\Model\Product\Attribute\Source {
    if (!class_exists('Magento\Catalog\Model\Product\Attribute\Source\Status')) {
        class Status
        {
            public function getVisibleStatusIds()
            {
            }
        }
    }
}

namespace Magento\Catalog\Model\ResourceModel\Product {
    if (!class_exists('Magento\Catalog\Model\ResourceModel\Product\Collection')) {
        class Collection implements \IteratorAggregate
        {
            public function addAttributeToSelect($attribute)
            {
            }

            public function addStoreFilter($store = null)
            {
            }

            public function addMinimalPrice()
            {
            }

            public function addFinalPrice()
            {
            }

            public function addTaxPercents()
            {
            }

            public function addUrlRewrite()
            {
            }

            public function addIdFilter($productId)
            {
            }

            public function addAttributeToFilter($attribute, $condition = null)
            {
            }

            public function setVisibility($visibility)
            {
            }

            public function getIterator(): \Traversable
            {
                return new \ArrayIterator([]);
            }
        }
    }
    if (!class_exists('Magento\Catalog\Model\ResourceModel\Product\CollectionFactory')) {
        class CollectionFactory
        {
            public function create(array $data = [])
            {
            }
        }
    }
}

namespace Magento\Catalog\Helper {
    if (!class_exists('Magento\Catalog\Helper\Image')) {
        class Image
        {
            public function init($product, $imageId, $attributes = [])
            {
            }

            public function getUrl()
            {
            }
        }
    }
}

namespace Magento\Framework\View {
    if (!interface_exists('Magento\Framework\View\LayoutInterface')) {
        interface LayoutInterface
        {
            public function createBlock($type, $name = '', array $arguments = []);
        }
    }
}

namespace Magento\Framework\Pricing {
    if (!class_exists('Magento\Framework\Pricing\Render')) {
        class Render
        {
            const ZONE_ITEM_LIST = 'item_list';

            public function render($priceCode, $saleableItem, array $arguments = [])
            {
            }
        }
    }
}
