<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Test\Unit;

use Furman\SearchSuggest\Model\QueryBuilder;
use PHPUnit\Framework\TestCase;

class QueryBuilderTest extends TestCase
{
    private const FILTER = [['terms' => ['visibility' => [3, 4]]]];
    private const OUT_OF_STOCK = ['term' => ['is_out_of_stock' => 1]];

    private function bool(array $should): array
    {
        return ['bool' => [
            'filter' => self::FILTER,
            'should' => $should,
            'minimum_should_match' => 1,
        ]];
    }

    private function envelope(int $size, array $query): array
    {
        return ['size' => $size, '_source' => false, 'query' => $query];
    }

    private function fuzzy(string $phrase): array
    {
        return ['match' => ['name' => [
            'query' => $phrase,
            'fuzziness' => 'AUTO',
            'prefix_length' => 1,
            'max_expansions' => 50,
            'analyzer' => 'prefix_search',
            'minimum_should_match' => '2<75%',
        ]]];
    }

    private function mainShould(string $phrase, array $words): array
    {
        $should = [
            ['match_phrase_prefix' => ['sku' => ['query' => $phrase, 'boost' => 50]]],
            ['constant_score' => [
                'filter' => ['match_phrase_prefix' => ['name' => [
                    'query' => $phrase,
                    'analyzer' => 'prefix_search',
                    'slop' => 2,
                    'max_expansions' => 50,
                ]]],
                'boost' => 20,
            ]],
        ];
        foreach ($words as $word) {
            $should[] = ['constant_score' => [
                'filter' => ['match_phrase_prefix' => ['name' => [
                    'query' => $word,
                    'analyzer' => 'prefix_search',
                ]]],
                'boost' => 10,
            ]];
        }
        $should[] = ['match' => ['name' => ['query' => $phrase, 'boost' => 2]]];
        $should[] = ['match' => ['_search' => [
            'query' => $phrase,
            'boost' => 1,
            'minimum_should_match' => '2<75%',
        ]]];

        return $should;
    }

    /** Main query: the full structure for a single-word phrase. */
    public function testMainSingleWordExactQuery(): void
    {
        $expected = $this->envelope(10, $this->bool($this->mainShould('mop', ['mop'])));

        $this->assertSame($expected, (new QueryBuilder())->main('mop', 10, 'normal'));
    }

    /** Words shorter than 3 characters are skipped; multibyte letters count as characters. */
    public function testMainSkipsShortWordsAndCountsMultibyteLetters(): void
    {
        $expected = $this->envelope(5, $this->bool($this->mainShould('łódź ab żółw', ['łódź', 'żółw'])));

        $this->assertSame($expected, (new QueryBuilder())->main('łódź ab żółw', 5, 'normal'));
    }

    /** Only the first 6 of 7 words are used; the two-letter word is skipped. */
    public function testMainUsesOnlyFirstSixWords(): void
    {
        $phrase = 'a bb ccc dddd eeee ffff gggg';
        $expected = $this->envelope(3, $this->bool($this->mainShould(
            $phrase,
            ['ccc', 'dddd', 'eeee', 'ffff']
        )));

        $this->assertSame($expected, (new QueryBuilder())->main($phrase, 3, 'normal'));
    }

    /** Similar query: fuzzy, a variant without ae/oe/ue, word splits. */
    public function testSimilarWithAlternativeSpellingAndSplits(): void
    {
        $should = [
            $this->fuzzy('buerste'),
            ['match' => ['name' => ['query' => 'burste', 'minimum_should_match' => '2<75%']]],
            ['match' => ['_search' => ['query' => 'burste', 'minimum_should_match' => '2<75%']]],
            ['match_phrase' => ['name' => ['query' => 'bue rste']]],
            ['match_phrase' => ['name' => ['query' => 'buer ste']]],
        ];

        $this->assertSame(
            $this->envelope(5, $this->bool($should)),
            (new QueryBuilder())->similar('buerste', 5, 'normal')
        );
    }

    /** Splits of a 7-letter word (antifog). */
    public function testSimilarSplitsSevenLetterWord(): void
    {
        $should = [
            $this->fuzzy('antifog'),
            ['match_phrase' => ['name' => ['query' => 'ant ifog']]],
            ['match_phrase' => ['name' => ['query' => 'anti fog']]],
        ];

        $this->assertSame(
            $this->envelope(5, $this->bool($should)),
            (new QueryBuilder())->similar('antifog', 5, 'normal')
        );
    }

    /** Length 6 gives one split, length 5 none. */
    public function testSplitBoundaryLengthSixAndFive(): void
    {
        $builder = new QueryBuilder();

        $this->assertSame(
            $this->envelope(5, $this->bool([
                $this->fuzzy('abcdef'),
                ['match_phrase' => ['name' => ['query' => 'abc def']]],
            ])),
            $builder->similar('abcdef', 5, 'normal')
        );
        $this->assertSame(
            $this->envelope(5, $this->bool([$this->fuzzy('abcde')])),
            $builder->similar('abcde', 5, 'normal')
        );
    }

    /** Length 20 gives splits i=3..17 (15 clauses), length 21 none. */
    public function testSplitBoundaryLengthTwentyAndTwentyOne(): void
    {
        $builder = new QueryBuilder();
        $word20 = 'abcdefghijklmnopqrst';
        $result20 = $builder->similar($word20, 5, 'normal');
        $should20 = $result20['query']['bool']['should'];

        $this->assertCount(16, $should20);
        $this->assertSame(['match_phrase' => ['name' => ['query' => 'abc defghijklmnopqrst']]], $should20[1]);
        $this->assertSame(['match_phrase' => ['name' => ['query' => 'abcdefghijklmnopq rst']]], $should20[15]);

        $word21 = 'abcdefghijklmnopqrstu';
        $this->assertSame(
            $this->envelope(5, $this->bool([$this->fuzzy($word21)])),
            $builder->similar($word21, 5, 'normal')
        );
    }

    /** A split with multibyte letters. */
    public function testSplitsMultibyteWord(): void
    {
        $should = [
            $this->fuzzy('żółwie'),
            ['match_phrase' => ['name' => ['query' => 'żół wie']]],
        ];

        $this->assertSame(
            $this->envelope(5, $this->bool($should)),
            (new QueryBuilder())->similar('żółwie', 5, 'normal')
        );
    }

    /** Stock mode of the main query: normal, hide, demote. */
    public function testMainStockModes(): void
    {
        $builder = new QueryBuilder();
        $bool = $this->bool($this->mainShould('mop', ['mop']));

        $normal = $bool;
        $hide = $bool;
        $hide['bool']['must_not'] = [self::OUT_OF_STOCK];
        $demote = ['boosting' => [
            'positive' => $bool,
            'negative' => self::OUT_OF_STOCK,
            'negative_boost' => 0.2,
        ]];

        $this->assertSame($this->envelope(10, $normal), $builder->main('mop', 10, 'normal'));
        $this->assertSame($this->envelope(10, $hide), $builder->main('mop', 10, 'hide'));
        $this->assertSame($this->envelope(10, $demote), $builder->main('mop', 10, 'demote'));
    }

    /** Stock mode of the similar query: normal, hide, demote. */
    public function testSimilarStockModes(): void
    {
        $builder = new QueryBuilder();
        $bool = $this->bool([$this->fuzzy('mop')]);

        $hide = $bool;
        $hide['bool']['must_not'] = [self::OUT_OF_STOCK];
        $demote = ['boosting' => [
            'positive' => $bool,
            'negative' => self::OUT_OF_STOCK,
            'negative_boost' => 0.2,
        ]];

        $this->assertSame($this->envelope(4, $bool), $builder->similar('mop', 4, 'normal'));
        $this->assertSame($this->envelope(4, $hide), $builder->similar('mop', 4, 'hide'));
        $this->assertSame($this->envelope(4, $demote), $builder->similar('mop', 4, 'demote'));
    }
}
