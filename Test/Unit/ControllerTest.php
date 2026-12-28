<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Test\Unit;

use Furman\SearchSuggest\Controller\Ajax\Index;
use Furman\SearchSuggest\Model\AccessPolicy;
use Furman\SearchSuggest\Model\CachePolicy;
use Furman\SearchSuggest\Model\Config;
use Furman\SearchSuggest\Model\PhraseNormalizer;
use Furman\SearchSuggest\Model\ProductFinder;
use Furman\SearchSuggest\Model\SuggestionProvider;
use Magento\Customer\Model\Session;
use Magento\Framework\App\Action\AbstractAction;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Request\Http as RequestHttp;
use Magento\Framework\App\Response\Http;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class ControllerTest extends TestCase
{
    private const STORE_ID = 3;
    private const ITEMS = [
        ['name' => 'Shoe 1', 'url' => 'https://shop.test/1', 'image' => 'i1', 'price' => 'p1', 'available' => true],
        ['name' => 'Shoe 7', 'url' => 'https://shop.test/7', 'image' => 'i7', 'price' => 'p7', 'available' => false],
    ];
    private const SESSION_EVENTS = ['isLoggedIn', 'getCustomerGroupId', 'writeClose'];
    private const ROBOTS = 'header X-Robots-Tag=noindex replace';

    /** @var \ArrayObject<int, string> Shared call order of all dependencies. */
    private \ArrayObject $events;

    /** @var list<array> Arguments of the finder and the provider. */
    private array $searchCalls = [];

    /** @var list<array{string, string, array}> */
    private array $logs = [];

    /** @var list<int|null> */
    private array $configStoreIds = [];

    protected function setUp(): void
    {
        $this->events = new \ArrayObject();
        $this->searchCalls = [];
        $this->logs = [];
        $this->configStoreIds = [];
    }

    /**
     * @param array<string, mixed> $config Overridden return values of Config methods.
     * @param \Closure|null $find Replaces the result of ProductFinder::find.
     * @param \Closure|null $getItems Receives the HTTP response, replaces the result of SuggestionProvider::getItems.
     */
    private function controller(
        mixed $q,
        array $config = [],
        bool $loggedIn = false,
        int $groupId = 0,
        ?\Closure $find = null,
        ?\Closure $getItems = null,
        ?\Throwable $sessionError = null,
        ?\Throwable $firstSetDataError = null,
        ?array $params = null,
        ?array $queryParams = null
    ): Index {
        $request = $this->createMock(RequestHttp::class);
        $request->method('getParam')->willReturnCallback(
            static fn ($key, $default = null): mixed => $key === 'q' ? $q : $default
        );
        $request->method('getParams')->willReturn($params ?? ['q' => $q]);
        $request->method('getQueryValue')->willReturn($queryParams ?? ['q' => $q]);

        $response = $this->response();
        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($request);
        $context->method('getResponse')->willReturn($response);

        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn((string)self::STORE_ID);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $finder = $this->createMock(ProductFinder::class);
        $finder->method('find')->willReturnCallback(function (...$args) use ($find): array {
            $this->events[] = 'find';
            $this->searchCalls[] = $args;
            return $find !== null ? $find() : ['ids' => [7, 1], 'similar' => true];
        });

        $provider = $this->createMock(SuggestionProvider::class);
        $provider->method('getItems')->willReturnCallback(function (...$args) use ($getItems, $response): array {
            $this->events[] = 'getItems';
            $this->searchCalls[] = $args;
            return $getItems !== null ? $getItems($response) : ['items' => self::ITEMS, 'ids' => [1, 7]];
        });

        return new Index(
            $context,
            $this->jsonFactory($firstSetDataError),
            $storeManager,
            $this->config($config),
            new PhraseNormalizer(),
            $finder,
            $provider,
            new AccessPolicy(),
            new CachePolicy(),
            $this->session($loggedIn, $groupId, $sessionError),
            $this->logger()
        );
    }

    /** A response that records the order of header calls. */
    private function response(): Http
    {
        return new class ($this->events) extends Http {
            public function __construct(private \ArrayObject $events)
            {
            }

            public function setHeader($name, $value, $replace = false)
            {
                $this->events[] = "header $name=$value" . ($replace ? ' replace' : '');
                return $this;
            }

            public function setPublicHeaders($ttl)
            {
                $this->events[] = "public $ttl";
            }

            public function setNoCacheHeaders()
            {
                $this->events[] = 'no-cache';
            }
        };
    }

    private function jsonFactory(?\Throwable $firstSetDataError): JsonFactory
    {
        $factory = $this->createMock(JsonFactory::class);
        $factory->method('create')->willReturnCallback(static function () use (&$firstSetDataError): Json {
            $error = $firstSetDataError;
            $firstSetDataError = null;
            return new class ($error) extends Json {
                public ?int $code = null;
                public mixed $data = null;

                public function __construct(private ?\Throwable $error)
                {
                }

                public function setHttpResponseCode($httpCode)
                {
                    $this->code = $httpCode;
                    return $this;
                }

                public function setData($data, $cycleCheck = false, $options = [])
                {
                    if ($this->error !== null) {
                        throw $this->error;
                    }
                    $this->data = $data;
                    return $this;
                }
            };
        });
        return $factory;
    }

    private function config(array $overrides): Config
    {
        $values = $overrides + [
            'isEnabled' => true,
            'getAudience' => 'everyone',
            'getLimit' => 6,
            'getMinLength' => 2,
            'getStockMode' => 'demote',
            'showImage' => true,
            'showPrice' => true,
            'getImageId' => 'thumb',
            'getCacheTtl' => 600,
            'getCacheMaxLength' => 20,
        ];
        $config = $this->createMock(Config::class);
        foreach ($values as $method => $value) {
            $config->method($method)->willReturnCallback(function (?int $storeId = null) use ($value): mixed {
                $this->configStoreIds[] = $storeId;
                return $value;
            });
        }
        return $config;
    }

    private function session(bool $loggedIn, int $groupId, ?\Throwable $error): Session
    {
        $session = $this->createMock(Session::class);
        $session->method('isLoggedIn')->willReturnCallback(function () use ($loggedIn, $error): bool {
            $this->events[] = 'isLoggedIn';
            if ($error !== null) {
                throw $error;
            }
            return $loggedIn;
        });
        $session->method('getCustomerGroupId')->willReturnCallback(function () use ($groupId): string {
            $this->events[] = 'getCustomerGroupId';
            return (string)$groupId;
        });
        $session->method('writeClose')->willReturnCallback(function (): void {
            $this->events[] = 'writeClose';
        });
        return $session;
    }

    private function logger(): LoggerInterface
    {
        $logger = $this->createMock(LoggerInterface::class);
        foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'] as $level) {
            $logger->method($level)->willReturnCallback(
                function ($message, array $context = []) use ($level): void {
                    $this->logs[] = [$level, (string)$message, $context];
                }
            );
        }
        $logger->method('log')->willReturnCallback(function ($level, $message, array $context = []): void {
            $this->logs[] = [(string)$level, (string)$message, $context];
        });
        return $logger;
    }

    /** @param list<string> $expected */
    private function assertEvents(array $expected): void
    {
        self::assertSame($expected, $this->events->getArrayCopy());
    }

    private function assertResult(int $code, array $data, Json $result): void
    {
        self::assertSame($code, $result->code);
        self::assertSame($data, $result->data);
    }

    private function assertErrorResult(string $phrase, Json $result): void
    {
        $this->assertResult(200, ['q' => $phrase, 'similar' => false, 'items' => [], 'error' => true], $result);
    }

    // A disabled module gives 404 without cache, session or search.
    public function testDisabledModuleGives404(): void
    {
        $result = $this->controller('shoe', ['isEnabled' => false])->execute();

        $this->assertResult(404, ['q' => '', 'similar' => false, 'items' => []], $result);
        $this->assertEvents([self::ROBOTS, 'no-cache']);
        self::assertSame([self::STORE_ID], $this->configStoreIds);
        self::assertSame([], $this->logs);
    }

    // The route searchsuggest/ajax/index exists and handles GET.
    public function testRouteIsDeclared(): void
    {
        $xml = simplexml_load_file(__DIR__ . '/../../etc/frontend/routes.xml');
        self::assertNotFalse($xml);
        self::assertSame('standard', (string)$xml->router['id']);
        self::assertSame('searchsuggest', (string)$xml->router->route['id']);
        self::assertSame('searchsuggest', (string)$xml->router->route['frontName']);
        self::assertSame('Furman_SearchSuggest', (string)$xml->router->route->module['name']);
        self::assertInstanceOf(HttpGetActionInterface::class, $this->controller('shoe'));
    }

    // The controller must be an AbstractAction, or the context plugins do not set X-Magento-Vary.
    public function testControllerIsAnAbstractAction(): void
    {
        self::assertInstanceOf(AbstractAction::class, $this->controller('shoe'));
    }

    // An extra parameter, q as a path parameter and no products rule out the public cache.
    public function testExtraParamsPathParamAndNoItemsAreNotPublic(): void
    {
        $empty = static fn (): array => ['items' => [], 'ids' => []];
        $cases = [
            'extra parameter' => ['params' => ['q' => 'shoe', 'x' => '1'], 'queryParams' => ['q' => 'shoe', 'x' => '1']],
            'path parameter' => ['params' => ['q' => 'shoe'], 'queryParams' => []],
            'path and query' => ['params' => ['id' => '1', 'q' => 'shoe'], 'queryParams' => ['q' => 'shoe']],
            'no products' => ['getItems' => $empty],
        ];
        foreach ($cases as $label => $arguments) {
            $this->setUp();
            $this->controller('shoe', ...$arguments)->execute();

            self::assertSame(
                [...self::SESSION_EVENTS, 'find', 'getItems', self::ROBOTS, 'no-cache'],
                $this->events->getArrayCopy(),
                $label
            );
        }
    }

    // Correct JSON response, search arguments, public cache with product tags.
    public function testSuccessForGuest(): void
    {
        $result = $this->controller('shoe', ['getLimit' => 4, 'getStockMode' => 'hide', 'showPrice' => false])
            ->execute();

        $this->assertResult(200, ['q' => 'shoe', 'similar' => true, 'items' => self::ITEMS], $result);
        self::assertSame(
            [
                ['shoe', self::STORE_ID, 4, 'hide'],
                [[7, 1], self::STORE_ID, 'hide', true, 'thumb', false],
            ],
            $this->searchCalls
        );
        self::assertSame([self::STORE_ID], array_values(array_unique($this->configStoreIds)));
        $this->assertEvents([
            ...self::SESSION_EVENTS,
            'find',
            'getItems',
            self::ROBOTS,
            'public 600',
            'header X-Magento-Tags=cat_p_1,cat_p_7 replace',
        ]);
        self::assertSame([], $this->logs);
    }

    // A guest with audience = logged_in gets 403 without any search.
    public function testGuestIsForbiddenWithoutSearch(): void
    {
        $result = $this->controller('shoe', ['getAudience' => 'logged_in'])->execute();

        $this->assertResult(403, ['q' => 'shoe', 'similar' => false, 'items' => []], $result);
        self::assertSame([], $this->searchCalls);
        $this->assertEvents([...self::SESSION_EVENTS, self::ROBOTS, 'no-cache']);
    }

    // A logged-in customer with audience = logged_in gets results, but never publicly cached.
    public function testLoggedInCustomerIsAllowed(): void
    {
        $result = $this->controller('shoe', ['getAudience' => 'logged_in'], true, 1)->execute();

        $this->assertResult(200, ['q' => 'shoe', 'similar' => true, 'items' => self::ITEMS], $result);
        $this->assertEvents([...self::SESSION_EVENTS, 'find', 'getItems', self::ROBOTS, 'no-cache']);
    }

    // An array q is an empty phrase: no search and no cache.
    public function testArrayQueryIsEmptyPhrase(): void
    {
        $result = $this->controller(['shoe'])->execute();

        $this->assertResult(200, ['q' => '', 'similar' => false, 'items' => []], $result);
        $this->assertEvents([...self::SESSION_EVENTS, self::ROBOTS, 'no-cache']);
        self::assertSame([], $this->logs);
    }

    // A too short phrase (counted in characters) does not search; an empty list is no-store.
    public function testShortPhraseDoesNotSearch(): void
    {
        foreach (['', 'żó'] as $phrase) {
            $this->setUp();
            $result = $this->controller($phrase, ['getMinLength' => 3])->execute();

            $this->assertResult(200, ['q' => $phrase, 'similar' => false, 'items' => []], $result);
            $this->assertEvents([...self::SESSION_EVENTS, self::ROBOTS, 'no-cache']);
        }
    }

    // A phrase of exactly the minimum length is searched.
    public function testPhraseOfMinimalLengthIsSearched(): void
    {
        $this->controller('żół', ['getMinLength' => 3])->execute();

        self::assertCount(2, $this->searchCalls);
    }

    // The price layout sets public headers, yet a logged-in customer ends with no-cache.
    public function testLayoutPublicHeadersAreOverriddenForLoggedInCustomer(): void
    {
        $getItems = static function (Http $response): array {
            $response->setPublicHeaders(86400);
            return ['items' => self::ITEMS, 'ids' => [1, 7]];
        };
        $this->controller('shoe', [], true, 1, null, $getItems)->execute();

        $this->assertEvents([
            ...self::SESSION_EVENTS, 'find', 'getItems', 'public 86400', self::ROBOTS, 'no-cache',
        ]);
    }

    // Every unmet request or configuration condition ends with no-cache.
    public function testNonCacheableRequestsEndWithNoCache(): void
    {
        $cases = [
            'logged in, group 0' => ['shoe', [], true, 0],
            'guest in another group' => ['shoe', [], false, 2],
            'ttl 0' => ['shoe', ['getCacheTtl' => 0], false, 0],
            'phrase too long' => ['shoe', ['getCacheMaxLength' => 3], false, 0],
            'phrase not normalized' => [' SHOE ', [], false, 0],
        ];
        foreach ($cases as $label => $arguments) {
            $this->setUp();
            $result = $this->controller(...$arguments)->execute();

            self::assertSame('shoe', $result->data['q'], $label);
            self::assertSame(
                [...self::SESSION_EVENTS, 'find', 'getItems', self::ROBOTS, 'no-cache'],
                $this->events->getArrayCopy(),
                $label
            );
        }
    }

    // A rendering error is not cached and the log holds neither the phrase nor the exception message.
    public function testErrorIsNotCachedAndPhraseIsNotLogged(): void
    {
        $error = new \RuntimeException('engine rejected query secretphrase');
        $getItems = static function (Http $response) use ($error): array {
            $response->setPublicHeaders(86400);
            throw $error;
        };
        $result = $this->controller('secretphrase', [], false, 0, null, $getItems)->execute();

        $this->assertErrorResult('secretphrase', $result);
        $this->assertEvents([
            ...self::SESSION_EVENTS, 'find', 'getItems', 'public 86400', self::ROBOTS, 'no-cache',
        ]);
        self::assertSame(
            [[
                'error',
                'Furman_SearchSuggest: RuntimeException in ' . $error->getFile() . ':' . $error->getLine(),
                [],
            ]],
            $this->logs
        );
        self::assertStringNotContainsString('secretphrase', $this->logs[0][1]);
        self::assertStringNotContainsString('engine rejected', $this->logs[0][1]);
        self::assertStringNotContainsString('engine rejected', (string)json_encode($result->data));
    }

    // Exceptions and PHP errors from search, session and setData also end with an uncached response.
    public function testEveryStageIsGuarded(): void
    {
        $fail = static function (): array {
            throw new \TypeError('broken');
        };
        $cases = [
            'search engine' => fn (): Index => $this->controller('shoe', find: $fail),
            'session' => fn (): Index => $this->controller('shoe', sessionError: new \LogicException('broken')),
            'setData' => fn (): Index => $this->controller(
                'shoe',
                firstSetDataError: new \InvalidArgumentException('broken')
            ),
        ];
        foreach ($cases as $label => $create) {
            $this->setUp();
            $result = $create()->execute();

            $this->assertErrorResult('shoe', $result);
            $events = $this->events->getArrayCopy();
            self::assertSame([self::ROBOTS, 'no-cache'], array_slice($events, -2), $label);
            self::assertCount(1, $this->logs, $label);
            self::assertStringNotContainsString('broken', $this->logs[0][1], $label);
        }
    }

    // The session is read and released before searching and rendering.
    public function testSessionIsReleasedBeforeSearch(): void
    {
        $this->controller('shoe', [], true, 1)->execute();

        self::assertSame(
            ['isLoggedIn', 'getCustomerGroupId', 'writeClose', 'find', 'getItems'],
            array_slice($this->events->getArrayCopy(), 0, 5)
        );
        self::assertSame(['writeClose'], array_values(array_filter(
            $this->events->getArrayCopy(),
            static fn (string $event): bool => $event === 'writeClose'
        )));
    }
}
