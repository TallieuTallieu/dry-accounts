<?php

namespace Tnt\Account\Tests\Fakes;

use Tnt\Account\Contracts\User\TwoFactorInterface;
use Tnt\Account\Contracts\User\UserInterface;
use Tnt\Account\Traits\User\ActivatableTrait;
use Tnt\Account\Traits\User\AuthenticatableTrait;
use Tnt\Account\Traits\User\RefreshableTrait;
use Tnt\Account\Traits\User\ResetableTrait;
use Tnt\Account\Traits\User\TwoFactorTrait;

/**
 * A user model with the package traits but without a database.
 */
class FakeUser implements UserInterface, TwoFactorInterface
{
    use ActivatableTrait,
        AuthenticatableTrait,
        RefreshableTrait,
        ResetableTrait,
        TwoFactorTrait;

    public $id;
    public $email;
    public $password;
    public $password_salt;
    public $is_activated = true;
    public $temp_token;
    public $temp_token_created;
    public $reset_token;
    public $reset_token_created;
    public $refresh_token;
    public $refresh_token_expiry_time;
    public $two_factor_disabled = 0;
    public $two_factor_last_sent;

    /**
     * @var int
     */
    public $saves = 0;

    public function __construct(int $id = 0, string $email = '')
    {
        $this->id = $id ?: null;
        $this->email = $email;
    }

    public function save(): void
    {
        $this->saves++;
    }
}
