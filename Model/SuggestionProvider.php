<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Model;

use Magento\Catalog\Helper\Image;
use Magento\Catalog\Model\Config as CatalogConfig;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\Pricing\Render;
use Magento\Framework\View\LayoutInterface;

class SuggestionProvider
{
    private const PRICE_BLOCK_NAME = 'furman.searchsuggest.price';

    /** @var Render|null */
    private $priceRender;

    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly CatalogConfig $catalogConfig,
        private readonly Visibility $visibility,
        private readonly Status $productStatus,
        private readonly Image $imageHelper,
        private readonly LayoutInterface $layout
    ) {
    }

    /**
     * The catalog_block_product_list_collection event is deliberately not dispatched.
     *
     * @param int[] $ids
     * @return array{items: list<array{name: string, url: string, image: string, price: string, available: bool}>, ids: int[]}
     */
    public function getItems(
        array $ids,
        int $storeId,
        string $stockMode,
        bool $showImage,
        string $imageId,
        bool $showPrice
    ): array {
        $result = ['items' => [], 'ids' => []];
        if ($ids === []) {
            return $result;
        }

        foreach ($this->loadProducts($ids, $storeId, $stockMode) as $id => $product) {
            $result['items'][] = [
                'name' => (string)$product->getName(),
                'url' => (string)$product->getProductUrl(),
                'image' => $showImage ? (string)$this->imageHelper->init($product, $imageId)->getUrl() : '',
                'price' => $showPrice ? $this->renderPrice($product) : '',
                'available' => (bool)$product->isSalable(),
            ];
            $result['ids'][] = $id;
        }

        return $result;
    }

    /**
     * Products in the search engine order, after applying the stock mode.
     *
     * @param int[] $ids
     * @return array<int, \Magento\Catalog\Model\Product> keyed by product id
     */
    private function loadProducts(array $ids, int $storeId, string $stockMode): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addAttributeToSelect($this->catalogConfig->getProductAttributes());
        $collection->addStoreFilter($storeId);
        $collection->addMinimalPrice();
        $collection->addFinalPrice();
        $collection->addTaxPercents();
        $collection->addUrlRewrite();
        $collection->addIdFilter($ids);
        $collection->addAttributeToFilter('status', ['in' => $this->productStatus->getVisibleStatusIds()]);
        $collection->setVisibility($this->visibility->getVisibleInSearchIds());

        $loaded = [];
        foreach ($collection as $product) {
            $loaded[(int)$product->getId()] = $product;
        }

        $available = [];
        $unavailable = [];
        $ordered = [];
        foreach ($ids as $id) {
            $id = (int)$id;
            if (!isset($loaded[$id])) {
                continue;
            }
            $ordered[$id] = $loaded[$id];
            if ($loaded[$id]->isSalable()) {
                $available[$id] = $loaded[$id];
            } else {
                $unavailable[$id] = $loaded[$id];
            }
        }

        return match ($stockMode) {
            'demote' => $available + $unavailable,
            'hide' => $available,
            default => $ordered,
        };
    }

    /**
     * The price is rendered as on the product list, so that other modules' plugins apply.
     *
     * @param \Magento\Catalog\Model\Product $product
     */
    private function renderPrice($product): string
    {
        $this->priceRender ??= $this->layout->createBlock(
            Render::class,
            self::PRICE_BLOCK_NAME,
            // A price link must not be nested inside the item link.
            ['data' => ['price_render_handle' => 'catalog_product_prices', 'use_link_for_as_low_as' => false]]
        );

        return (string)$this->priceRender->render('final_price', $product, [
            'include_container' => true,
            'display_minimal_price' => true,
            'zone' => Render::ZONE_ITEM_LIST,
            'list_category_page' => true,
        ]);
    }
}
