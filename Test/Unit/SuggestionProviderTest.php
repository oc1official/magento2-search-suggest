<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Test\Unit;

use Furman\SearchSuggest\Model\SuggestionProvider;
use Magento\Catalog\Helper\Image;
use Magento\Catalog\Model\Config as CatalogConfig;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\Pricing\Render;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;

final class SuggestionProviderTest extends TestCase
{
    /** @var array<string, list<array>> Calls of the collection methods. */
    private array $collectionCalls = [];

    /** @var list<array> */
    private array $renderCalls = [];

    private function product(int $id, bool $salable): Product
    {
        $product = $this->createMock(Product::class);
        $product->method('getId')->willReturn((string) $id);
        $product->method('getName')->willReturn('Product ' . $id);
        $product->method('getProductUrl')->willReturn('https://shop.test/p' . $id);
        $product->method('isSalable')->willReturn($salable);
        return $product;
    }

    /** @param list<Product> $products Products in the order the database returns them. */
    private function collection(array $products): Collection
    {
        $this->collectionCalls = [];
        $collection = $this->createMock(Collection::class);
        $methods = [
            'addAttributeToSelect', 'addStoreFilter', 'addMinimalPrice', 'addFinalPrice', 'addTaxPercents',
            'addUrlRewrite', 'addIdFilter', 'addAttributeToFilter', 'setVisibility',
        ];
        foreach ($methods as $method) {
            $collection->method($method)->willReturnCallback(function (...$args) use ($method, $collection) {
                $this->collectionCalls[$method][] = $args;
                return $collection;
            });
        }
        $collection->method('getIterator')->willReturn(new \ArrayIterator($products));
        return $collection;
    }

    private function image(): Image
    {
        $image = $this->createMock(Image::class);
        $current = '';
        $image->method('init')->willReturnCallback(function ($product, $imageId) use ($image, &$current) {
            $current = 'https://shop.test/' . $imageId . '/' . $product->getId() . '.jpg';
            return $image;
        });
        $image->method('getUrl')->willReturnCallback(static function () use (&$current): string {
            return $current;
        });
        return $image;
    }

    private function layout(): LayoutInterface
    {
        $this->renderCalls = [];
        $render = $this->createMock(Render::class);
        $render->method('render')->willReturnCallback(function ($code, $product, array $arguments): string {
            $this->renderCalls[] = [$code, (int) $product->getId(), $arguments];
            return '<span>price ' . $product->getId() . '</span>';
        });
        $layout = $this->createMock(LayoutInterface::class);
        $layout->method('createBlock')->willReturn($render);
        return $layout;
    }

    /** @param list<Product> $products */
    private function provider(array $products, ?LayoutInterface $layout = null, ?Image $image = null): SuggestionProvider
    {
        $factory = $this->createMock(CollectionFactory::class);
        $factory->method('create')->willReturn($this->collection($products));
        $config = $this->createMock(CatalogConfig::class);
        $config->method('getProductAttributes')->willReturn(['name', 'small_image']);
        $visibility = $this->createMock(Visibility::class);
        $visibility->method('getVisibleInSearchIds')->willReturn([3, 4]);
        $status = $this->createMock(Status::class);
        $status->method('getVisibleStatusIds')->willReturn([1]);

        return new SuggestionProvider(
            $factory,
            $config,
            $visibility,
            $status,
            $image ?? $this->image(),
            $layout ?? $this->layout()
        );
    }

    /** The database returns another order and no id 99; 1 and 3 are not salable. */
    private function mixedProducts(): array
    {
        return [$this->product(4, true), $this->product(1, false), $this->product(3, false), $this->product(2, true)];
    }

    // The collection is built like a product list.
    public function testCollectionIsBuiltLikeProductList(): void
    {
        $this->provider([$this->product(5, true)])->getItems([5, 6], 2, 'normal', false, 'thumb', false);

        self::assertSame(
            [
                'addAttributeToSelect' => [[['name', 'small_image']]],
                'addStoreFilter' => [[2]],
                'addMinimalPrice' => [[]],
                'addFinalPrice' => [[]],
                'addTaxPercents' => [[]],
                'addUrlRewrite' => [[]],
                'addIdFilter' => [[[5, 6]]],
                'addAttributeToFilter' => [['status', ['in' => [1]]]],
                'setVisibility' => [[[3, 4]]],
            ],
            $this->collectionCalls
        );
    }

    // The search engine order is restored, missing ids are skipped, the stock modes work.
    public function testOrderIsRestoredForEveryStockMode(): void
    {
        $expected = [
            'demote' => [2, 4, 3, 1],
            'hide' => [2, 4],
            'normal' => [3, 2, 1, 4],
        ];
        foreach ($expected as $mode => $ids) {
            $result = $this->provider($this->mixedProducts())
                ->getItems([3, 2, 99, 1, 4], 1, $mode, false, 'thumb', false);

            self::assertSame($ids, $result['ids'], $mode);
            self::assertSame(
                array_map(static fn (int $id): string => 'Product ' . $id, $ids),
                array_column($result['items'], 'name'),
                $mode
            );
            self::assertSame(
                array_map(static fn (int $id): bool => in_array($id, [2, 4], true), $ids),
                array_column($result['items'], 'available'),
                $mode
            );
        }
    }

    // Empty ids create no collection.
    public function testEmptyIdsDoNotCreateCollection(): void
    {
        $factory = $this->createMock(CollectionFactory::class);
        $factory->expects(self::never())->method('create');
        $provider = new SuggestionProvider(
            $factory,
            $this->createMock(CatalogConfig::class),
            $this->createMock(Visibility::class),
            $this->createMock(Status::class),
            $this->createMock(Image::class),
            $this->createMock(LayoutInterface::class)
        );

        self::assertSame(['items' => [], 'ids' => []], $provider->getItems([], 1, 'demote', true, 'thumb', true));
    }

    // The provider has no event manager and dispatches nothing.
    public function testNoEventIsDispatched(): void
    {
        $constructor = (new \ReflectionClass(SuggestionProvider::class))->getConstructor();
        foreach ($constructor->getParameters() as $parameter) {
            self::assertStringNotContainsString('Event', (string) $parameter->getType());
        }
        $source = file_get_contents((new \ReflectionClass(SuggestionProvider::class))->getFileName());
        self::assertStringNotContainsString('->dispatch(', $source);
        self::assertStringNotContainsString('ObjectManager', $source);
    }

    // Price block as on the product list, created once, exact render arguments.
    public function testPriceIsRenderedLikeOnProductList(): void
    {
        $render = $this->createMock(Render::class);
        $arguments = [
            'include_container' => true,
            'display_minimal_price' => true,
            'zone' => 'item_list',
            'list_category_page' => true,
        ];
        $products = [$this->product(1, true), $this->product(2, true)];
        $calls = [];
        $render->expects(self::exactly(2))->method('render')->willReturnCallback(
            static function (...$args) use (&$calls): string {
                $calls[] = $args;
                return '<span>' . $args[1]->getId() . '</span>';
            }
        );
        $layout = $this->createMock(LayoutInterface::class);
        $layout->expects(self::once())
            ->method('createBlock')
            ->with(
                Render::class,
                'furman.searchsuggest.price',
                ['data' => ['price_render_handle' => 'catalog_product_prices', 'use_link_for_as_low_as' => false]]
            )
            ->willReturn($render);

        $result = $this->provider($products, $layout)->getItems([1, 2], 1, 'demote', true, 'thumb', true);

        self::assertSame(
            [['final_price', $products[0], $arguments], ['final_price', $products[1], $arguments]],
            $calls
        );
        self::assertSame(
            [
                'name' => 'Product 1',
                'url' => 'https://shop.test/p1',
                'image' => 'https://shop.test/thumb/1.jpg',
                'price' => '<span>1</span>',
                'available' => true,
            ],
            $result['items'][0]
        );
        self::assertSame('https://shop.test/thumb/2.jpg', $result['items'][1]['image']);
    }

    // Disabled image and price give empty fields without the helper and the price block.
    public function testDisabledImageAndPriceAreEmpty(): void
    {
        $image = $this->createMock(Image::class);
        $image->expects(self::never())->method('init');
        $layout = $this->createMock(LayoutInterface::class);
        $layout->expects(self::never())->method('createBlock');

        $result = $this->provider([$this->product(1, true)], $layout, $image)
            ->getItems([1], 1, 'normal', false, 'thumb', false);

        self::assertSame('', $result['items'][0]['image']);
        self::assertSame('', $result['items'][0]['price']);
    }
}
