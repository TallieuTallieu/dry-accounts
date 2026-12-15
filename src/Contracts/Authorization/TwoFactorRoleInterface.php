<?php

namespace Tnt\Account\Contracts\Authorization;

/**
 * Optional on a role enum: lets a role switch the second login step off.
 * Without it, a role keeps the usual two factor rules.
 */
interface TwoFactorRoleInterface extends RoleInterface
{
    /**
     * Whether accounts with this role pass the second step. False switches it
     * off; true leaves the usual rules (enabled, opted in, not switched off
     * for the user).
     *
     * @return bool
     */
    public function requiresTwoFactor(): bool;
}
