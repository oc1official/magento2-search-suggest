<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Model;

class CachePolicy
{
    /**
     * Only a response for a guest, with products, to an already normalized query and without any other
     * parameters may be cached publicly.
     *
     * @param string|null $rawQuery The q parameter from the URL; null when it was not a string.
     * @param bool $onlyQueryParam q is the only request parameter and comes from the query string.
     */
    public function isPublic(
        bool $isLoggedIn,
        int $groupId,
        string $audience,
        int $ttl,
        int $maxLength,
        string $phrase,
        ?string $rawQuery,
        bool $hasError,
        bool $onlyQueryParam,
        bool $hasItems
    ): bool {
        return !$isLoggedIn
            && $groupId === 0
            && $audience === 'everyone'
            && $ttl > 0
            && mb_strlen($phrase, 'UTF-8') <= $maxLength
            && !$hasError
            && $onlyQueryParam
            && $hasItems
            && $rawQuery === $phrase;
    }
}
