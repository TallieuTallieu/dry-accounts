<?php

namespace Tnt\Account\Tests\Fakes;

use Tnt\Account\Contracts\User\HasRoleInterface;
use Tnt\Account\Traits\User\HasRoleTrait;

/**
 * A fake user with a role.
 */
class FakeRoleUser extends FakeUser implements HasRoleInterface
{
    use HasRoleTrait;

    public $role;
}
