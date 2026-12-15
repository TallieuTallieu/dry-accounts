<?php

namespace Tnt\Account;

use Tnt\Account\Contracts\Authorization\AbilityInterface;
use Tnt\Account\Contracts\AuthenticationInterface;
use Tnt\Account\Contracts\AuthorizationInterface;
use Tnt\Account\Contracts\User\HasRoleInterface;

class Authorization implements AuthorizationInterface
{
    /**
     * @var AuthenticationInterface
     */
    private $auth;

    /**
     * Authorization constructor.
     *
     * @param AuthenticationInterface $auth Authentication service holding the signed-in user
     */
    public function __construct(AuthenticationInterface $auth)
    {
        $this->auth = $auth;
    }

    /**
     * Check whether the signed-in user may do something.
     *
     * @param AbilityInterface $ability The ability to check
     * @return bool True if a user is signed in, activated, and their role grants the ability
     */
    public function can(AbilityInterface $ability): bool
    {
        $user = $this->auth->getUser();

        return $user instanceof HasRoleInterface &&
            $user->isActivated() &&
            $user->can($ability);
    }
}
