<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Test\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class I18nTest extends TestCase
{
    private const LOCALES = ['en_US', 'en_GB', 'pl_PL', 'de_DE', 'nl_NL', 'sv_SE'];

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    private static function xml(string $relative): \SimpleXMLElement
    {
        $xml = simplexml_load_file(self::root() . '/' . $relative);
        self::assertNotFalse($xml, $relative);

        return $xml;
    }

    /** @return list<string> Literal arguments of __() in a PHP file, in file order. */
    private static function phrases(string $relative): array
    {
        $source = (string) file_get_contents(self::root() . '/' . $relative);
        preg_match_all('/__\(\'((?:[^\'\\\\]|\\\\.)*)\'/', $source, $matches);
        self::assertNotEmpty($matches[1], $relative);

        return array_map('stripslashes', $matches[1]);
    }

    /**
     * Every translatable string of the module once, in the order: system.xml, acl.xml, option sources, block.
     * The "Furman" tab is a vendor name and is not translated.
     *
     * @return list<string>
     */
    private static function sources(): array
    {
        $strings = [];
        foreach (self::xml('etc/adminhtml/system.xml')->xpath('//*[@translate][local-name()!="tab"]') as $node) {
            foreach (explode(' ', (string) $node['translate']) as $child) {
                $strings[] = (string) $node->{$child};
            }
        }
        foreach (self::xml('etc/acl.xml')->xpath('//resource[@translate="title"]') as $resource) {
            $strings[] = (string) $resource['title'];
        }
        $strings = [
            ...$strings,
            ...self::phrases('Model/Config/Source/Audience.php'),
            ...self::phrases('Model/Config/Source/StockMode.php'),
            ...self::phrases('Block/Init.php'),
        ];

        return array_values(array_unique($strings));
    }

    /** @return list<array{string, string}> */
    private static function rows(string $locale): array
    {
        $lines = file(self::root() . '/i18n/' . $locale . '.csv', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        self::assertIsArray($lines, $locale);

        $rows = [];
        foreach ($lines as $line) {
            $fields = str_getcsv($line, ',', '"', '');
            self::assertCount(2, $fields, $locale . ': ' . $line);
            $rows[] = [$fields[0], $fields[1]];
        }

        return $rows;
    }

    // A label or comment without translate="..." would silently stay in English.
    public function testEveryLabelAndCommentIsMarkedForTranslation(): void
    {
        foreach (self::xml('etc/adminhtml/system.xml')->xpath('//*[label or comment]') as $node) {
            $marked = explode(' ', (string) $node['translate']);
            foreach (['label', 'comment'] as $child) {
                if (isset($node->{$child})) {
                    self::assertContains($child, $marked, $node['id'] . ': ' . $child);
                }
            }
        }
        foreach (self::xml('etc/acl.xml')->xpath('//resource[@id="Furman_SearchSuggest::config"]') as $resource) {
            self::assertSame('title', (string) $resource['translate']);
        }
    }

    /** @return array<string, array{string}> */
    public static function locales(): array
    {
        return array_combine(self::LOCALES, array_map(static fn (string $locale): array => [$locale], self::LOCALES));
    }

    #[DataProvider('locales')]
    public function testCsvHasExactlyTheModuleStrings(string $locale): void
    {
        $rows = self::rows($locale);

        self::assertSame(self::sources(), array_column($rows, 0));
        foreach ($rows as [$source, $translation]) {
            self::assertNotSame('', trim($translation), $source);
            self::assertSame(substr_count($source, '%1'), substr_count($translation, '%1'), $source);
        }
    }

    public function testAmericanEnglishEqualsTheSourceStrings(): void
    {
        self::assertSame(self::sources(), array_column(self::rows('en_US'), 1));
    }

    public function testBritishEnglishUsesBritishSpelling(): void
    {
        $translations = implode("\n", array_column(self::rows('en_GB'), 1));

        self::assertStringContainsString('Accent colour', $translations);
        self::assertDoesNotMatchRegularExpression('/\bcolors?\b/i', $translations);
    }

    public function testNoOtherCsvFiles(): void
    {
        $files = array_map(
            static fn (string $path): string => basename($path, '.csv'),
            glob(self::root() . '/i18n/*.csv') ?: []
        );

        self::assertEqualsCanonicalizing(self::LOCALES, $files);
    }
}
