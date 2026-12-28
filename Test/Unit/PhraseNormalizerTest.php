<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Test\Unit;

use Furman\SearchSuggest\Model\PhraseNormalizer;
use PHPUnit\Framework\TestCase;

class PhraseNormalizerTest extends TestCase
{
    /** The phrase is normalized before the query is built. */
    public function testInvalidUtf8ReturnsEmptyString(): void
    {
        $this->assertSame('', (new PhraseNormalizer())->normalize("ab\xFF"));
    }

    public function testControlCharactersBecomeSpaces(): void
    {
        $this->assertSame('a b c', (new PhraseNormalizer())->normalize("a\x01b\tc"));
    }

    public function testCollapsesWhitespaceTrimsAndLowercasesMultibyte(): void
    {
        $this->assertSame('ślad na wodzie', (new PhraseNormalizer())->normalize("  Ślad   NA  Wodzie  "));
    }

    /** NBSP belongs to \p{Z}. */
    public function testNonBreakingSpaceIsCollapsed(): void
    {
        $this->assertSame('a b', (new PhraseNormalizer())->normalize("a\u{00A0}b"));
    }

    /** Truncated to 64 characters. */
    public function testTruncatesToSixtyFourCharacters(): void
    {
        $this->assertSame(str_repeat('a', 64), (new PhraseNormalizer())->normalize(str_repeat('a', 70)));
    }

    /** No trailing space is left after truncation. */
    public function testNoTrailingSpaceAfterTruncation(): void
    {
        $this->assertSame(str_repeat('a', 63), (new PhraseNormalizer())->normalize(str_repeat('a', 63) . ' bc'));
    }

    /** Normalization is idempotent. */
    public function testIsIdempotent(): void
    {
        $normalizer = new PhraseNormalizer();
        $once = $normalizer->normalize("  Łódź\t\x02 Buerste  " . str_repeat('x', 80));

        $this->assertSame($once, $normalizer->normalize($once));
    }
}
