<?php

namespace Tnt\Account\Tests\Fakes;

use Tnt\Account\Contracts\User\UserInterface;
use Tnt\Account\Traits\User\ActivatableTrait;
use Tnt\Account\Traits\User\AuthenticatableTrait;
use Tnt\Account\Traits\User\ResetableTrait;

/**
 * A user model with the package's base traits, without a database.
 */
class PlainUser implements UserInterface
{
    use AuthenticatableTrait, ActivatableTrait, ResetableTrait;

    public $id;
    public $email;
    public $password;
    public $password_salt;
    public $is_activated = false;
    public $temp_token;
    public $temp_token_created;
    public $reset_token;
    public $reset_token_created;

    public function save()
    {
    }
}
