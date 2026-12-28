<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Test\Unit;

use Furman\SearchSuggest\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    /** @param array<string, mixed> $values Configuration path => raw configured value. */
    private function configWith(array $values): Config
    {
        $scope = $this->createMock(ScopeConfigInterface::class);
        $scope->method('getValue')->willReturnCallback(
            static fn (string $path): mixed => $values[$path] ?? null
        );
        return new Config($scope);
    }

    private function configWithValue(string $field, mixed $raw): Config
    {
        return $this->configWith(['furman_search_suggest/' . $field => $raw]);
    }

    private function assertDefaults(Config $config): void
    {
        self::assertFalse($config->isEnabled());
        self::assertTrue($config->showImage());
        self::assertTrue($config->showPrice());
        self::assertSame('logged_in', $config->getAudience());
        self::assertSame(6, $config->getLimit());
        self::assertSame(2, $config->getMinLength());
        self::assertSame(180, $config->getDelay());
        self::assertSame('demote', $config->getStockMode());
        self::assertSame('cart_page_product_thumbnail', $config->getImageId());
        self::assertSame('form.minisearch input[name="q"], #search', $config->getInputSelector());
        self::assertSame(600, $config->getCacheTtl());
        self::assertSame(20, $config->getCacheMaxLength());
        self::assertSame('', $config->getAccentColor());
        self::assertSame('', $config->getButtonBackground());
        self::assertSame('', $config->getButtonTextColor());
    }

    // An empty configuration gives the defaults.
    public function testEmptyConfigGivesDefaults(): void
    {
        $this->assertDefaults($this->configWith([]));
    }

    // The values in config.xml equal the defaults.
    public function testConfigXmlValuesEqualDefaults(): void
    {
        $xml = simplexml_load_file(__DIR__ . '/../../etc/config.xml');
        self::assertNotFalse($xml);

        $values = [];
        foreach ($xml->default->furman_search_suggest->children() as $group) {
            foreach ($group->children() as $field) {
                $values['furman_search_suggest/' . $group->getName() . '/' . $field->getName()] = (string) $field;
            }
        }
        self::assertCount(15, $values);

        $this->assertDefaults($this->configWith($values));
    }

    // limit is 1 to 12; values outside are clamped.
    public function testLimitIsClampedToRange(): void
    {
        $cases = [
            '0' => 1, '-5' => 1, '1' => 1, '12' => 12, '13' => 12,
            '99999999999999999999999' => 12, '-99999999999999999999999' => 1,
        ];
        foreach ($cases as $raw => $expected) {
            self::assertSame($expected, $this->configWithValue('general/limit', $raw)->getLimit(), "limit=$raw");
        }
    }

    // min_length is 1 to 5; values outside are clamped.
    public function testMinLengthIsClampedToRange(): void
    {
        $cases = ['0' => 1, '1' => 1, '5' => 5, '6' => 5, '-3' => 1];
        foreach ($cases as $raw => $expected) {
            self::assertSame($expected, $this->configWithValue('general/min_length', $raw)->getMinLength(), "min_length=$raw");
        }
    }

    // delay is 50 to 1000 ms; values outside are clamped.
    public function testDelayIsClampedToRange(): void
    {
        $cases = ['49' => 50, '50' => 50, '1000' => 1000, '1001' => 1000, '0' => 50];
        foreach ($cases as $raw => $expected) {
            self::assertSame($expected, $this->configWithValue('general/delay', $raw)->getDelay(), "delay=$raw");
        }
    }

    // ttl is 0 to 86400; values outside are clamped.
    public function testCacheTtlIsClampedToRange(): void
    {
        $cases = [
            '-1' => 0, '0' => 0, '3600' => 3600, '86400' => 86400, '86401' => 86400,
            '99999999999999999999999' => 86400, '-99999999999999999999999' => 0,
        ];
        foreach ($cases as $raw => $expected) {
            self::assertSame($expected, $this->configWithValue('cache/ttl', $raw)->getCacheTtl(), "ttl=$raw");
        }
    }

    // max_length is 0 to 64; values outside are clamped.
    public function testCacheMaxLengthIsClampedToRange(): void
    {
        $cases = ['-1' => 0, '0' => 0, '64' => 64, '65' => 64];
        foreach ($cases as $raw => $expected) {
            self::assertSame($expected, $this->configWithValue('cache/max_length', $raw)->getCacheMaxLength(), "max_length=$raw");
        }
    }

    // Non-numeric values and null give the defaults.
    public function testNonNumericInputUsesDefaults(): void
    {
        foreach (['', '   ', 'abc', '6.5', '6 items', '1e2', null] as $raw) {
            $label = var_export($raw, true);
            self::assertSame(6, $this->configWithValue('general/limit', $raw)->getLimit(), "limit=$label");
            self::assertSame(2, $this->configWithValue('general/min_length', $raw)->getMinLength(), "min_length=$label");
            self::assertSame(180, $this->configWithValue('general/delay', $raw)->getDelay(), "delay=$label");
            self::assertSame(600, $this->configWithValue('cache/ttl', $raw)->getCacheTtl(), "ttl=$label");
            self::assertSame(20, $this->configWithValue('cache/max_length', $raw)->getCacheMaxLength(), "max_length=$label");
        }
    }

    // everyone only for the exact 'everyone'; missing, empty or unknown is logged_in.
    public function testUnknownAudienceFailsClosed(): void
    {
        self::assertSame('everyone', $this->configWithValue('general/audience', 'everyone')->getAudience());
        foreach (['logged_in', '', null, 'admins', 'EVERYONE', 'everyone ', 'nobody'] as $raw) {
            self::assertSame(
                'logged_in',
                $this->configWithValue('general/audience', $raw)->getAudience(),
                'audience=' . var_export($raw, true)
            );
        }
    }

    // An unknown stock mode gives demote.
    public function testUnknownStockModeFallsBackToDemote(): void
    {
        self::assertSame('demote', $this->configWithValue('general/out_of_stock', 'demote')->getStockMode());
        self::assertSame('hide', $this->configWithValue('general/out_of_stock', 'hide')->getStockMode());
        self::assertSame('normal', $this->configWithValue('general/out_of_stock', 'normal')->getStockMode());
        foreach (['', 'HIDE', 'bogus', null] as $raw) {
            self::assertSame('demote', $this->configWithValue('general/out_of_stock', $raw)->getStockMode(), 'stock=' . var_export($raw, true));
        }
    }

    // Flags are true only for '1'; a missing value gives the default.
    public function testFlagsAreTrueOnlyForOne(): void
    {
        self::assertTrue($this->configWithValue('general/enabled', '1')->isEnabled());
        self::assertTrue($this->configWithValue('general/enabled', true)->isEnabled());
        foreach (['0', 'yes', '', 'true'] as $raw) {
            self::assertFalse($this->configWithValue('general/enabled', $raw)->isEnabled(), "enabled=$raw");
        }
        self::assertFalse($this->configWithValue('display/show_image', '0')->showImage());
        self::assertFalse($this->configWithValue('display/show_price', '')->showPrice());
    }

    // image_id and input_selector are trimmed; an empty value gives the default.
    public function testTextValuesAreTrimmedOrDefault(): void
    {
        self::assertSame('thumb', $this->configWithValue('display/image_id', '  thumb  ')->getImageId());
        self::assertSame('cart_page_product_thumbnail', $this->configWithValue('display/image_id', '   ')->getImageId());
        self::assertSame('#q', $this->configWithValue('display/input_selector', ' #q ')->getInputSelector());
        self::assertSame(
            'form.minisearch input[name="q"], #search',
            $this->configWithValue('display/input_selector', '')->getInputSelector()
        );
    }

    /** @return array<string, array{string, string}> */
    public static function colorFields(): array
    {
        return [
            'accent' => ['style/accent_color', 'getAccentColor'],
            'button background' => ['style/button_background', 'getButtonBackground'],
            'button text' => ['style/button_text', 'getButtonTextColor'],
        ];
    }

    // A valid #RRGGBB is returned trimmed and lower-cased.
    #[DataProvider('colorFields')]
    public function testValidColorIsTrimmedAndLowercased(string $field, string $getter): void
    {
        $cases = [
            '#1a2b3c' => '#1a2b3c',
            '#A0B1C2' => '#a0b1c2',
            "  #FFffFF \t" => '#ffffff',
            "#123456\n" => '#123456',
        ];
        foreach ($cases as $raw => $expected) {
            self::assertSame($expected, $this->configWithValue($field, $raw)->$getter(), var_export($raw, true));
        }
    }

    // Anything else is never passed on, because the value ends up in CSS.
    #[DataProvider('colorFields')]
    public function testInvalidColorGivesEmptyString(string $field, string $getter): void
    {
        $invalid = [
            'red', '#fff', '123456', '#12345g', '#1234567', '#123456;x', "#123456\nx", "#123\n456",
            '#123456}body{', 'var(--x)', '', '   ', null, ['#123456'],
        ];
        foreach ($invalid as $raw) {
            self::assertSame('', $this->configWithValue($field, $raw)->$getter(), var_export($raw, true));
        }
    }

    // Reads use the store scope and the given store id.
    public function testReadsStoreScopeWithStoreId(): void
    {
        $scope = $this->createMock(ScopeConfigInterface::class);
        $scope->expects(self::once())
            ->method('getValue')
            ->with('furman_search_suggest/general/enabled', ScopeInterface::SCOPE_STORE, 7)
            ->willReturn('1');

        self::assertTrue((new Config($scope))->isEnabled(7));
    }
}
