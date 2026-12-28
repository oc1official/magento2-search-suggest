<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Test\Unit;

use Furman\SearchSuggest\Model\ProductFinder;
use Furman\SearchSuggest\Model\QueryBuilder;
use Magento\Elasticsearch\SearchAdapter\ConnectionManager;
use Magento\Elasticsearch\SearchAdapter\SearchIndexNameResolver;
use PHPUnit\Framework\TestCase;

interface SearchClientDouble
{
    public function query(array $query);
}

final class ProductFinderTest extends TestCase
{
    /** @var list<array> */
    private array $requests = [];

    /** @param list<array> $responses Successive engine responses. */
    private function finder(array $responses): ProductFinder
    {
        $this->requests = [];
        $client = $this->createMock(SearchClientDouble::class);
        $client->method('query')->willReturnCallback(function (array $request) use (&$responses): array {
            $this->requests[] = $request;
            return array_shift($responses);
        });

        $connectionManager = $this->createMock(ConnectionManager::class);
        $connectionManager->method('getConnection')->willReturn($client);

        $resolver = $this->createMock(SearchIndexNameResolver::class);
        $resolver->method('getIndexName')->willReturnCallback(
            static fn ($storeId, $indexerId): string => 'magento_' . $indexerId . '_' . $storeId
        );

        return new ProductFinder($connectionManager, $resolver, new QueryBuilder());
    }

    private function hits(string ...$ids): array
    {
        return ['hits' => ['hits' => array_map(static fn (string $id): array => ['_id' => $id], $ids)]];
    }

    // Store index name, main query body, id order, no second query when there are hits.
    public function testMainQueryHitsAreReturnedWithoutSecondQuery(): void
    {
        $result = $this->finder([$this->hits('30', '10', '20')])->find('mug', 3, 6, 'demote');

        self::assertSame(['ids' => [30, 10, 20], 'similar' => false], $result);
        self::assertSame(
            [['index' => 'magento_catalogsearch_fulltext_3', 'body' => (new QueryBuilder())->main('mug', 6, 'demote')]],
            $this->requests
        );
    }

    // No hits for the main query runs the query for similar products.
    public function testFallsBackToSimilarWhenMainHasNoHits(): void
    {
        $result = $this->finder([$this->hits(), $this->hits('7', '5')])->find('mgu', 2, 4, 'hide');

        self::assertSame(['ids' => [7, 5], 'similar' => true], $result);
        $builder = new QueryBuilder();
        $index = 'magento_catalogsearch_fulltext_2';
        self::assertSame(
            [
                ['index' => $index, 'body' => $builder->main('mgu', 4, 'hide')],
                ['index' => $index, 'body' => $builder->similar('mgu', 4, 'hide')],
            ],
            $this->requests
        );
    }

    // No results from either query (also a response without hits) does not mean "similar".
    public function testNoHitsAtAllIsNotSimilar(): void
    {
        $result = $this->finder([[], []])->find('zzz', 1, 6, 'normal');

        self::assertSame(['ids' => [], 'similar' => false], $result);
        self::assertCount(2, $this->requests);
    }

    // An engine exception is not caught.
    public function testEngineExceptionIsNotCaught(): void
    {
        $connectionManager = $this->createMock(ConnectionManager::class);
        $connectionManager->method('getConnection')->willThrowException(new \RuntimeException('down'));
        $finder = new ProductFinder(
            $connectionManager,
            $this->createMock(SearchIndexNameResolver::class),
            new QueryBuilder()
        );

        $this->expectException(\RuntimeException::class);
        $finder->find('mug', 1, 6, 'demote');
    }
}
