<?php

namespace Tnt\Account\Tests\Fakes;

use Tnt\Account\Contracts\User\UserInterface;
use Tnt\Account\Traits\User\ActivatableTrait;
use Tnt\Account\Traits\User\AuthenticatableTrait;
use Tnt\Account\Traits\User\ResetableTrait;

/**
 * A custom user model that does not opt in to two factor authentication.
 */
class FakeUserWithoutTwoFactor implements UserInterface
{
    use AuthenticatableTrait, ActivatableTrait, ResetableTrait;

    public $id;
    public $email;
    public $password;
    public $is_activated = true;
    public $temp_token;
    public $reset_token;

    public function __construct(int $id, string $email)
    {
        $this->id = $id;
        $this->email = $email;
    }

    public function save()
    {
    }
}
