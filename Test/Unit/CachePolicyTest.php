<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Test\Unit;

use Furman\SearchSuggest\Model\CachePolicy;
use PHPUnit\Framework\TestCase;

final class CachePolicyTest extends TestCase
{
    /** 4 characters, 8 bytes: the length has to be counted in characters. */
    private const PHRASE = 'żółć';

    /** For each condition: [value that meets it, value that breaks it]. */
    private const CONDITIONS = [
        'isLoggedIn' => [false, true],
        'groupId' => [0, 1],
        'audience' => ['everyone', 'logged_in'],
        'ttl' => [600, 0],
        'maxLength' => [4, 3],
        'rawQuery' => [self::PHRASE, 'ŻÓŁĆ'],
        'hasError' => [false, true],
        'onlyQueryParam' => [true, false],
        'hasItems' => [true, false],
    ];

    /** @param array<string, mixed> $overrides */
    private function isPublic(array $overrides = []): bool
    {
        $arguments = $overrides + array_map(static fn (array $pair): mixed => $pair[0], self::CONDITIONS);

        return (new CachePolicy())->isPublic(...($arguments + ['phrase' => self::PHRASE]));
    }

    // Full truth table: public only when all conditions are met at once.
    public function testFullTruthTable(): void
    {
        $names = array_keys(self::CONDITIONS);
        $rows = 2 ** count($names);
        self::assertSame(512, $rows);

        for ($mask = 0; $mask < $rows; $mask++) {
            $arguments = [];
            $broken = [];
            foreach ($names as $bit => $name) {
                $isBroken = ($mask >> $bit) & 1;
                $arguments[$name] = self::CONDITIONS[$name][$isBroken];
                if ($isBroken === 1) {
                    $broken[] = $name;
                }
            }

            self::assertSame($broken === [], $this->isPublic($arguments), 'not met: ' . implode(', ', $broken));
        }
    }

    // Edge values and a q that was not a string.
    public function testEdgeValues(): void
    {
        self::assertTrue($this->isPublic(['ttl' => 1]));
        self::assertFalse($this->isPublic(['ttl' => -1]));
        self::assertFalse($this->isPublic(['rawQuery' => null]));
        self::assertFalse($this->isPublic(['rawQuery' => null, 'phrase' => '']));
        self::assertFalse($this->isPublic(['rawQuery' => self::PHRASE . ' ']));
        self::assertTrue($this->isPublic(['rawQuery' => '', 'phrase' => '', 'maxLength' => 0]));
    }
}
