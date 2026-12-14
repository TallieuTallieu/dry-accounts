<?php

namespace Tnt\Account\Contracts\Authorization;

/**
 * A project's string-backed role enum, named by `accounts.roles`. One role per
 * account; check its abilities, never the role itself.
 */
interface RoleInterface extends \BackedEnum
{
    /**
     * The abilities this role grants: the one map, in code.
     *
     * @return array<int, AbilityInterface>
     */
    public function abilities(): array;
}
