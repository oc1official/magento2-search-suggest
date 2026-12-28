<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Test\Unit;

use PHPUnit\Framework\TestCase;

final class ViewFilesTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    private function read(string $relative): string
    {
        $content = file_get_contents($this->root . '/' . $relative);
        self::assertIsString($content, $relative);

        return $content;
    }

    private function layout(string $file): \SimpleXMLElement
    {
        $xml = simplexml_load_file($this->root . '/view/frontend/layout/' . $file);
        self::assertNotFalse($xml, $file);

        return $xml;
    }

    // The init block is in before.body.end and works only when the module is enabled.
    public function testInitBlockIsInBeforeBodyEndWhenEnabled(): void
    {
        $nodes = $this->layout('default.xml')->xpath(
            '//referenceContainer[@name="before.body.end"]/block[@name="furman.searchsuggest.init"]'
        );
        self::assertIsArray($nodes);
        self::assertCount(1, $nodes);
        self::assertSame('Furman\SearchSuggest\Block\Init', (string) $nodes[0]['class']);
        self::assertSame('Furman_SearchSuggest::init.phtml', (string) $nodes[0]['template']);
        self::assertSame('furman_search_suggest/general/enabled', (string) $nodes[0]['ifconfig']);
    }

    // The block is removed from the checkout page layout.
    public function testInitBlockIsRemovedOnCheckout(): void
    {
        $nodes = $this->layout('checkout_index_index.xml')->xpath(
            '//referenceBlock[@name="furman.searchsuggest.init"][@remove="true"]'
        );
        self::assertIsArray($nodes);
        self::assertCount(1, $nodes);
    }

    // The template is one x-magento-init script with JSON, no other JS and no inline styles.
    public function testTemplateHasOnlyTheMagentoInitScript(): void
    {
        $template = $this->read('view/frontend/templates/init.phtml');

        self::assertSame(1, substr_count(strtolower($template), '<script'));
        self::assertStringContainsString('<script type="text/x-magento-init"><?= /* @noEscape */ $block->getInitJson() ?></script>', $template);
        self::assertStringNotContainsString('style=', $template);
        self::assertDoesNotMatchRegularExpression('/\beval\s*\(/', $template);
    }

    // The CSS has all fss-* classes and the panel is pinned with position:fixed.
    public function testCssHasFssClassesAndFixedPanel(): void
    {
        $css = $this->read('view/frontend/web/css/suggest.css');

        foreach (['fss-panel', 'fss-note', 'fss-list', 'fss-item', 'fss-link', 'fss-img', 'fss-name', 'fss-stock', 'fss-price', 'fss-all', 'fss-live'] as $class) {
            self::assertStringContainsString('.' . $class, $css, $class);
        }
        self::assertMatchesRegularExpression('/\.fss-panel\{[^}]*position:fixed;/', $css);
        self::assertDoesNotMatchRegularExpression('/\.fss-panel\{[^}]*position:absolute/', $css);
    }

    // Every theme color goes through the module's own variable first.
    public function testCssUsesConfigurableColorsWithFallbacks(): void
    {
        $css = $this->read('view/frontend/web/css/suggest.css');

        self::assertSame(
            substr_count($css, 'var(--a2-main-color'),
            substr_count($css, 'var(--fss-accent,var(--a2-main-color')
        );
        self::assertStringContainsString('background:var(--fss-button-bg,#111);color:var(--fss-button-text,#fff)', $css);
        self::assertMatchesRegularExpression(
            '/\.fss-all \.fss-link:hover\{background:var\(--fss-button-bg,#000\);color:var\(--fss-button-text,#fff\);'
            . 'text-decoration:underline;box-shadow:inset/',
            $css
        );
        self::assertDoesNotMatchRegularExpression('/\.fss-panel\{[^}]*--fss-/', $css);
    }

    // The tinted row highlight must come before the button rules, or it would repaint the button.
    public function testRowHighlightIsNeutralAndTintedWhenSupported(): void
    {
        $css = $this->read('view/frontend/web/css/suggest.css');

        self::assertStringNotContainsString('#f3f7dc', $css);
        self::assertStringContainsString('.fss-item .fss-link:hover{background:#f3f3f3;', $css);
        $tint = strpos($css, '@supports (background:color-mix(in srgb,red 15%,#fff)){');
        self::assertIsInt($tint);
        self::assertStringContainsString(
            'background:color-mix(in srgb,var(--fss-accent,var(--a2-main-color,#999)) 15%,#fff)',
            $css
        );
        self::assertLessThan(strpos($css, '.fss-all'), $tint);
    }
}
