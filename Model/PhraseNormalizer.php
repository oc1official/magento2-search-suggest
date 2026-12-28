<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Model;

class PhraseNormalizer
{
    private const MAX_LENGTH = 64;

    public function normalize(string $phrase): string
    {
        if (!mb_check_encoding($phrase, 'UTF-8')) {
            return '';
        }

        $result = preg_replace('/\p{Cc}+/u', ' ', $phrase);
        $result = preg_replace('/[\s\p{Z}]+/u', ' ', (string) $result);
        $result = trim((string) $result);
        $result = mb_strtolower($result, 'UTF-8');
        $result = mb_substr($result, 0, self::MAX_LENGTH, 'UTF-8');

        return rtrim($result);
    }
}
