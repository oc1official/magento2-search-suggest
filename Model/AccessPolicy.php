<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Model;

class AccessPolicy
{
    public function isAllowed(string $audience, bool $isLoggedIn): bool
    {
        return $audience === 'everyone' || $isLoggedIn;
    }
}
