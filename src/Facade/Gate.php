<?php

namespace Tnt\Account\Facade;

use Oak\Facade;
use Tnt\Account\Contracts\Authorization\AbilityInterface;
use Tnt\Account\Contracts\AuthorizationInterface;

/**
 * Authorization facade providing static access to authorization services.
 *
 * @method static bool can(AbilityInterface $ability) Check the signed-in user is activated and their role grants the ability
 *
 * @extends Facade<AuthorizationInterface>
 */
class Gate extends Facade
{
    protected static function getContract(): string
    {
        return AuthorizationInterface::class;
    }
}
