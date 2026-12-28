<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Test\Unit;

use Furman\SearchSuggest\Block\Init;
use Furman\SearchSuggest\Model\Config;
use Magento\Framework\View\Element\Template\Context;
use PHPUnit\Framework\TestCase;

final class InitBlockTest extends TestCase
{
    /** @param array<string, string> $colors Config method => returned color; unset methods give ''. */
    private function block(string $inputSelector = '#search', array $colors = []): Init
    {
        $config = $this->createMock(Config::class);
        $config->method('getInputSelector')->willReturn($inputSelector);
        $config->method('getMinLength')->willReturn(3);
        $config->method('getDelay')->willReturn(250);
        foreach ($colors as $method => $color) {
            $config->method($method)->willReturn($color);
        }

        return new Init(new Context(), $config);
    }

    /** @return array<string, mixed> */
    private function component(string $inputSelector = '#search', array $colors = []): array
    {
        $decoded = json_decode($this->block($inputSelector, $colors)->getInitJson(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::assertSame(['*'], array_keys($decoded));
        self::assertSame(['Furman_SearchSuggest/js/suggest'], array_keys($decoded['*']));

        return $decoded['*']['Furman_SearchSuggest/js/suggest'];
    }

    public function testJsonHasComponentKeys(): void
    {
        self::assertSame(
            ['url', 'inputSelector', 'minLength', 'delay', 'cssUrl', 'colors', 'texts'],
            array_keys($this->component())
        );
    }

    public function testJsonValues(): void
    {
        $cfg = $this->component('form.minisearch input[name="q"]');

        self::assertSame('https://shop.example/searchsuggest/ajax/index', $cfg['url']);
        self::assertSame('form.minisearch input[name="q"]', $cfg['inputSelector']);
        self::assertSame(3, $cfg['minLength']);
        self::assertSame(250, $cfg['delay']);
        self::assertSame('https://shop.example/static/frontend/Furman_SearchSuggest::css/suggest.css', $cfg['cssUrl']);
    }

    public function testJsonColors(): void
    {
        self::assertSame(
            ['accent' => '#112233', 'buttonBackground' => '#445566', 'buttonText' => '#778899'],
            $this->component('#search', [
                'getAccentColor' => '#112233',
                'getButtonBackground' => '#445566',
                'getButtonTextColor' => '#778899',
            ])['colors']
        );
    }

    public function testJsonColorsAreEmptyWhenNotConfigured(): void
    {
        self::assertSame(
            ['accent' => '', 'buttonBackground' => '', 'buttonText' => ''],
            $this->component()['colors']
        );
    }

    public function testJsonTexts(): void
    {
        self::assertSame(
            [
                'all' => 'See all results',
                'similar' => 'No exact results for "%1". Similar products:',
                'none' => 'No products for "%1"',
                'unavailable' => 'Temporarily unavailable',
                'count' => 'Number of results: %1',
                'listLabel' => 'Search suggestions',
            ],
            $this->component()['texts']
        );
    }

    public function testMarkupCharactersAreEscaped(): void
    {
        $json = $this->block('</script><script>alert(1)//&')->getInitJson();

        self::assertStringNotContainsString('<', $json);
        self::assertStringNotContainsString('>', $json);
        self::assertStringNotContainsString('&', $json);
        self::assertSame('</script><script>alert(1)//&', $this->component('</script><script>alert(1)//&')['inputSelector']);
    }
}
