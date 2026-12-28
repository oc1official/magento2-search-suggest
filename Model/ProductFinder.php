<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Model;

use Magento\Elasticsearch\SearchAdapter\ConnectionManager;
use Magento\Elasticsearch\SearchAdapter\SearchIndexNameResolver;

class ProductFinder
{
    private const INDEXER_ID = 'catalogsearch_fulltext';

    public function __construct(
        private readonly ConnectionManager $connectionManager,
        private readonly SearchIndexNameResolver $indexNameResolver,
        private readonly QueryBuilder $queryBuilder
    ) {
    }

    /**
     * Search engine exceptions are handled by the caller.
     *
     * @return array{ids: int[], similar: bool}
     */
    public function find(string $phrase, int $storeId, int $limit, string $stockMode): array
    {
        $ids = $this->search($this->queryBuilder->main($phrase, $limit, $stockMode), $storeId);
        if ($ids !== []) {
            return ['ids' => $ids, 'similar' => false];
        }

        $ids = $this->search($this->queryBuilder->similar($phrase, $limit, $stockMode), $storeId);

        return ['ids' => $ids, 'similar' => $ids !== []];
    }

    /** @return int[] */
    private function search(array $body, int $storeId): array
    {
        $response = $this->connectionManager->getConnection()->query([
            'index' => $this->indexNameResolver->getIndexName($storeId, self::INDEXER_ID),
            'body' => $body,
        ]);

        $ids = [];
        foreach ($response['hits']['hits'] ?? [] as $hit) {
            $ids[] = (int)$hit['_id'];
        }

        return $ids;
    }
}
