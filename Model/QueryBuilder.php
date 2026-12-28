<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Model;

class QueryBuilder
{
    private const MAX_WORDS = 6;
    private const MIN_WORD_LENGTH = 3;
    private const SPLIT_MIN_LENGTH = 6;
    private const SPLIT_MAX_LENGTH = 20;

    public function main(string $phrase, int $size, string $stockMode): array
    {
        $words = explode(' ', $phrase);
        $singleWord = count($words) === 1;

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

        foreach (array_slice($words, 0, self::MAX_WORDS) as $word) {
            if (!$singleWord && mb_strlen($word, 'UTF-8') < self::MIN_WORD_LENGTH) {
                continue;
            }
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

        return $this->wrap($size, $should, $stockMode);
    }

    public function similar(string $phrase, int $size, string $stockMode): array
    {
        $should = [
            ['match' => ['name' => [
                'query' => $phrase,
                'fuzziness' => 'AUTO',
                'prefix_length' => 1,
                'max_expansions' => 50,
                'analyzer' => 'prefix_search',
                'minimum_should_match' => '2<75%',
            ]]],
        ];

        if (preg_match('/ae|oe|ue/', $phrase)) {
            $alt = strtr($phrase, ['ae' => 'a', 'oe' => 'o', 'ue' => 'u']);
            $should[] = ['match' => ['name' => ['query' => $alt, 'minimum_should_match' => '2<75%']]];
            $should[] = ['match' => ['_search' => ['query' => $alt, 'minimum_should_match' => '2<75%']]];
        }

        $length = mb_strlen($phrase, 'UTF-8');
        if (strpos($phrase, ' ') === false && $length >= self::SPLIT_MIN_LENGTH && $length <= self::SPLIT_MAX_LENGTH) {
            for ($i = 3; $i <= $length - 3; $i++) {
                $split = mb_substr($phrase, 0, $i, 'UTF-8') . ' ' . mb_substr($phrase, $i, null, 'UTF-8');
                $should[] = ['match_phrase' => ['name' => ['query' => $split]]];
            }
        }

        return $this->wrap($size, $should, $stockMode);
    }

    private function wrap(int $size, array $should, string $stockMode): array
    {
        $bool = [
            'bool' => [
                'filter' => [['terms' => ['visibility' => [3, 4]]]],
                'should' => $should,
                'minimum_should_match' => 1,
            ],
        ];

        switch ($stockMode) {
            case 'hide':
                $bool['bool']['must_not'] = [['term' => ['is_out_of_stock' => 1]]];
                $query = $bool;
                break;
            case 'demote':
                $query = [
                    'boosting' => [
                        'positive' => $bool,
                        'negative' => ['term' => ['is_out_of_stock' => 1]],
                        'negative_boost' => 0.2,
                    ],
                ];
                break;
            default:
                $query = $bool;
        }

        return ['size' => $size, '_source' => false, 'query' => $query];
    }
}
