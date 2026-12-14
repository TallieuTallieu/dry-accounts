<?php

namespace Tnt\Account\Tests\Fakes;

use Tnt\Account\Contracts\User\UserInterface;
use Tnt\Account\Traits\User\ActivatableTrait;
use Tnt\Account\Traits\User\AuthenticatableTrait;
use Tnt\Account\Traits\User\RefreshableTrait;
use Tnt\Account\Traits\User\ResetableTrait;

/**
 * A custom user model that does not opt in to two factor authentication.
 */
class FakeUserWithoutTwoFactor implements UserInterface
{
    use ActivatableTrait,
        AuthenticatableTrait,
        RefreshableTrait,
        ResetableTrait;

    public $id;
    public $email;
    public $password;
    public $is_activated = true;
    public $temp_token;
    public $temp_token_created;
    public $reset_token;
    public $reset_token_created;
    public $refresh_token;
    public $refresh_token_expiry_time;

    public function __construct(int $id, string $email)
    {
        $this->id = $id;
        $this->email = $email;
    }

    public function save(): void {}
}
