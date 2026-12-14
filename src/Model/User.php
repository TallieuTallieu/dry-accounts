<?php

namespace Tnt\Account\Model;

use dry\orm\Model;
use dry\orm\special\Boolean;
use Oak\Dispatcher\Facade\Dispatcher;
use Tnt\Account\Contracts\User\TwoFactorInterface;
use Tnt\Account\Contracts\User\UserInterface;
use Tnt\Account\Events\Created;
use Tnt\Account\Traits\User\ActivatableTrait;
use Tnt\Account\Traits\User\AuthenticatableTrait;
use Tnt\Account\Traits\User\RefreshableTrait;
use Tnt\Account\Traits\User\ResetableTrait;
use Tnt\Account\Traits\User\TwoFactorTrait;

/**
 * User model class representing an account user.
 *
 * @property int $id User unique identifier
 * @property string $email User email address
 * @property string $password Hashed password
 * @property string $password_salt Password salt for hashing
 * @property string|null $temp_token Temporary activation token
 * @property int|null $temp_token_created Timestamp the activation token was minted
 * @property string $reset_token Password reset token
 * @property int|null $reset_token_created Timestamp the reset token was minted
 * @property bool $is_activated Whether the user account is activated
 * @property int $two_factor_disabled Whether two factor authentication is switched off for this user
 * @property int|null $two_factor_last_sent Timestamp the last two factor code was mailed
 * @property int $created Timestamp when user was created
 * @property int $updated Timestamp when user was last updated
 * @property string|null $refresh_token JWT refresh token
 * @property int|null $refresh_token_expiry_time Refresh token expiry timestamp
 */
class User extends Model implements UserInterface, TwoFactorInterface
{
    use ActivatableTrait,
        AuthenticatableTrait,
        RefreshableTrait,
        ResetableTrait,
        TwoFactorTrait;

    const TABLE = 'account_user';

    public static $special_fields = [
        'is_activated' => Boolean::class,
    ];

    public function save(): void
    {
        if (!$this->id) {
            $this->created = time();
            $this->updated = time();

            $this->setPassword($this->password);
            $this->prepActivate();
            parent::save();

            Dispatcher::dispatch(Created::class, new Created($this));
            return;
        }

        $this->updated = time();
        parent::save();
    }
}
