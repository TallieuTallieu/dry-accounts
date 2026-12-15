<?php

namespace Tnt\Account\Tests\Fakes;

use Tnt\Account\Contracts\Authorization\RoleInterface;

/**
 * A role enum without TwoFactorRoleInterface.
 */
enum FakePlainRole: string implements RoleInterface
{
    case Staff = 'staff';

    /**
     * @return array<int, FakeAbility>
     */
    public function abilities(): array
    {
        return [];
    }
}
