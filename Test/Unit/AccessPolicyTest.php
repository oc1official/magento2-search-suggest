<?php
declare(strict_types=1);

namespace Furman\SearchSuggest\Test\Unit;

use Furman\SearchSuggest\Model\AccessPolicy;
use PHPUnit\Framework\TestCase;

final class AccessPolicyTest extends TestCase
{
    // A guest has access only with audience = everyone, a logged-in customer always.
    public function testAccessDependsOnAudienceAndLogin(): void
    {
        $policy = new AccessPolicy();

        self::assertTrue($policy->isAllowed('everyone', false));
        self::assertTrue($policy->isAllowed('everyone', true));
        self::assertTrue($policy->isAllowed('logged_in', true));
        self::assertFalse($policy->isAllowed('logged_in', false));
        self::assertFalse($policy->isAllowed('', false));
    }
}
