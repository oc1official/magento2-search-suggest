<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Controller\Ajax;

use Furman\SearchSuggest\Model\AccessPolicy;
use Furman\SearchSuggest\Model\CachePolicy;
use Furman\SearchSuggest\Model\Config;
use Furman\SearchSuggest\Model\PhraseNormalizer;
use Furman\SearchSuggest\Model\ProductFinder;
use Furman\SearchSuggest\Model\SuggestionProvider;
use Magento\Customer\Model\Session;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Extends Action because the Store\App\Action\Plugin\Context plugins run only on AbstractAction, and
 * only they put the store view and currency into X-Magento-Vary. Without that a response in another
 * currency went into the shared cache and removed the visitor's cookie.
 */
class Index extends Action implements HttpGetActionInterface
{
    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly Config $config,
        private readonly PhraseNormalizer $phraseNormalizer,
        private readonly ProductFinder $productFinder,
        private readonly SuggestionProvider $suggestionProvider,
        private readonly AccessPolicy $accessPolicy,
        private readonly CachePolicy $cachePolicy,
        private readonly Session $session,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * Cache headers are set at the end of every path: building the price layout calls
     * setPublicHeaders() on the same response (PageCache LayoutPlugin).
     */
    public function execute(): Json
    {
        $phrase = '';
        try {
            $storeId = (int)$this->storeManager->getStore()->getId();
            if (!$this->config->isEnabled($storeId)) {
                return $this->withoutCache($this->json(404, $phrase));
            }

            $request = $this->getRequest();
            $raw = $request->getParam('q', '');
            $rawQuery = is_string($raw) ? $raw : null;
            $phrase = $rawQuery === null ? '' : $this->phraseNormalizer->normalize($rawQuery);

            // Read the session before the layout (depersonalization clears it) and release it before searching.
            $isLoggedIn = (bool)$this->session->isLoggedIn();
            $groupId = (int)$this->session->getCustomerGroupId();
            $this->session->writeClose();

            $audience = $this->config->getAudience($storeId);
            if (!$this->accessPolicy->isAllowed($audience, $isLoggedIn)) {
                return $this->withoutCache($this->json(403, $phrase));
            }

            $similar = false;
            $provided = ['items' => [], 'ids' => []];
            if ($phrase !== '' && mb_strlen($phrase, 'UTF-8') >= $this->config->getMinLength($storeId)) {
                $stockMode = $this->config->getStockMode($storeId);
                $found = $this->productFinder->find(
                    $phrase,
                    $storeId,
                    $this->config->getLimit($storeId),
                    $stockMode
                );
                $similar = $found['similar'];
                $provided = $this->suggestionProvider->getItems(
                    $found['ids'],
                    $storeId,
                    $stockMode,
                    $this->config->showImage($storeId),
                    $this->config->getImageId($storeId),
                    $this->config->showPrice($storeId)
                );
            }

            $result = $this->json(200, $phrase, $similar, $provided['items']);

            $ttl = $this->config->getCacheTtl($storeId);
            $isPublic = $this->cachePolicy->isPublic(
                $isLoggedIn,
                $groupId,
                $audience,
                $ttl,
                $this->config->getCacheMaxLength($storeId),
                $phrase,
                $rawQuery,
                false,
                // Path parameters (/index/q/abc) are not in getQueryValue().
                onlyQueryParam: array_keys($request->getParams()) === ['q']
                    && array_keys($request->getQueryValue()) === ['q'],
                hasItems: $provided['items'] !== []
            );

            return $isPublic
                ? $this->withPublicCache($result, $ttl, $provided['ids'])
                : $this->withoutCache($result);
        } catch (\Throwable $e) {
            // No exception message: search engine errors quote the visitor's query.
            $this->logger->error(
                sprintf('Furman_SearchSuggest: %s in %s:%d', get_class($e), $e->getFile(), $e->getLine())
            );

            return $this->withoutCache($this->json(200, $phrase, false, [], ['error' => true]));
        }
    }

    private function json(int $code, string $phrase, bool $similar = false, array $items = [], array $extra = []): Json
    {
        $result = $this->jsonFactory->create();
        $result->setHttpResponseCode($code);
        $result->setData(['q' => $phrase, 'similar' => $similar, 'items' => $items] + $extra);

        return $result;
    }

    private function withoutCache(Json $result): Json
    {
        $response = $this->getResponse();
        $response->setHeader('X-Robots-Tag', 'noindex', true);
        $response->setNoCacheHeaders();

        return $result;
    }

    /** @param int[] $productIds */
    private function withPublicCache(Json $result, int $ttl, array $productIds): Json
    {
        $response = $this->getResponse();
        $response->setHeader('X-Robots-Tag', 'noindex', true);
        $response->setPublicHeaders($ttl);
        if ($productIds !== []) {
            $tags = array_map(static fn (int $id): string => 'cat_p_' . $id, $productIds);
            $response->setHeader('X-Magento-Tags', implode(',', $tags), true);
        }

        return $result;
    }
}
