<?php

namespace Tnt\Account\Contracts;

use Tnt\Account\Contracts\Authorization\AbilityInterface;

/**
 * Interface for authorization services.
 */
interface AuthorizationInterface
{
    /**
     * Check whether the signed-in user may do something.
     *
     * @param AbilityInterface $ability The ability to check
     * @return bool True if a user is signed in, activated, and their role grants the ability
     */
    public function can(AbilityInterface $ability): bool;
}
