<?php

namespace Tnt\Account\Traits;

use Tnt\Account\Contracts\Authorization\AbilityInterface;
use Tnt\Account\Contracts\User\HasRoleInterface;
use Tnt\Account\Contracts\User\UserInterface;
use Tnt\Account\Facade\Auth;

/**
 * Guard for controllers: the signed-in user when their role grants an ability,
 * otherwise the project's `denyAbility()`.
 *
 * @template TUser of UserInterface&HasRoleInterface
 */
trait RequiresAbility
{
    /**
     * Get the signed-in, activated user whose role grants the ability, or deny.
     *
     * @param AbilityInterface $ability The ability to require
     * @return TUser
     */
    protected static function requireAbility(
        AbilityInterface $ability
    ): UserInterface&HasRoleInterface {
        $user = Auth::getUser();

        if ($user !== null && !$user->isActivated()) {
            $user = null;
        }

        if ($user instanceof HasRoleInterface && $user->can($ability)) {
            /** @var TUser $user */
            return $user;
        }

        static::denyAbility($user, $ability);
    }

    /**
     * Refuse a request: redirect, 403 or 404, the project's call.
     *
     * @param UserInterface|null $user The activated user, or null when none is signed in or the account is deactivated
     * @param AbilityInterface $ability The ability the user lacks
     * @return never
     */
    abstract protected static function denyAbility(
        ?UserInterface $user,
        AbilityInterface $ability
    ): never;
}
