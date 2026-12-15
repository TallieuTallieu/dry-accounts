<?php

namespace Tnt\Account\Tests\Fakes;

use Tnt\Account\Contracts\Authorization\AbilityInterface;
use Tnt\Account\Contracts\User\UserInterface;
use Tnt\Account\Traits\RequiresAbility;

/**
 * A controller using the guard; denyAbility() throws FakeDenied.
 */
class FakeGuard
{
    /** @use RequiresAbility<FakeRoleUser> */
    use RequiresAbility;

    public static function guard(AbilityInterface $ability): FakeRoleUser
    {
        return static::requireAbility($ability);
    }

    protected static function denyAbility(
        ?UserInterface $user,
        AbilityInterface $ability
    ): never {
        throw new FakeDenied($user, $ability);
    }
}
