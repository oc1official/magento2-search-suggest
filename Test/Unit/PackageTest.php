<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Test\Unit;

use PHPUnit\Framework\TestCase;

final class PackageTest extends TestCase
{
    private const MODULE_NAME = 'Furman_SearchSuggest';

    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    /** @return array<string, mixed> */
    private function composer(): array
    {
        return json_decode(
            (string) file_get_contents($this->root . '/composer.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    public function testComposerName(): void
    {
        $this->assertSame('furman/module-search-suggest', $this->composer()['name']);
    }

    public function testComposerVersion(): void
    {
        $this->assertSame('1.1.0', $this->composer()['version']);
    }

    public function testComposerPsr4(): void
    {
        $this->assertSame(
            ['Furman\\SearchSuggest\\' => ''],
            $this->composer()['autoload']['psr-4']
        );
    }

    public function testModuleNameInModuleXml(): void
    {
        $xml = simplexml_load_file($this->root . '/etc/module.xml');
        $this->assertNotFalse($xml);
        $this->assertSame(self::MODULE_NAME, (string) $xml->module['name']);
    }

    public function testModuleNameInRegistration(): void
    {
        $content = (string) file_get_contents($this->root . '/registration.php');
        $this->assertStringContainsString("'" . self::MODULE_NAME . "'", $content);
    }

    public function testLicenseExists(): void
    {
        $this->assertFileExists($this->root . '/LICENSE');
    }

    public function testNoFileStartsWithBom(): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $handle = fopen($file->getPathname(), 'rb');
            $start = fread($handle, 3);
            fclose($handle);
            $this->assertNotSame("\xEF\xBB\xBF", $start, $file->getPathname() . ' starts with a BOM');
        }
    }

    // Every module loaded before this one is also a composer requirement.
    public function testModuleSequenceMatchesComposerRequire(): void
    {
        $xml = simplexml_load_file($this->root . '/etc/module.xml');
        self::assertNotFalse($xml);

        $sequence = [];
        foreach ($xml->module->sequence->module as $module) {
            $name = str_replace('Magento_', '', (string) $module['name']);
            $sequence[] = 'magento/module-' . strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $name));
        }
        $required = array_values(array_filter(
            array_keys($this->composer()['require']),
            static fn (string $package): bool => str_starts_with($package, 'magento/module-')
        ));
        sort($sequence);
        sort($required);

        self::assertSame($sequence, $required);
    }
}
