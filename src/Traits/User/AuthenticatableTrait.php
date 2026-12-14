<?php

namespace Tnt\Account\Traits\User;

use dry\util\Str;
use Oak\Config\Facade\Config;
use Oak\Dispatcher\Facade\Dispatcher;
use Tnt\Account\Contracts\User\UserInterface;
use Tnt\Account\Events\PasswordChanged;

/**
 * Trait providing default implementation for AuthenticatableInterface.
 */
trait AuthenticatableTrait
{
    /**
     * Use a custom auth identifier field by overriding
     * getAuthIdentifierField(): redeclaring this property in the model is a
     * fatal error.
     */
    protected static string $authIdentifierField = '';

    /**
     * Use a custom password field by overriding getPasswordField(): redeclaring
     * this property in the model is a fatal error.
     */
    protected static string $passwordField = '';

    /**
     * Get the unique identifier for the user.
     *
     * @return int The user's unique identifier
     */
    public function getIdentifier(): int
    {
        return $this->id;
    }

    /**
     * Get the user's hashed password.
     *
     * @return string The hashed password
     */
    public function getPassword(): string
    {
        return $this->{static::getPasswordField()};
    }

    /**
     * Get the authentication identifier for the user.
     *
     * @return string|null The authentication identifier, or null if not set
     */
    public function getAuthIdentifier(): ?string
    {
        if (!isset($this->{static::getAuthIdentifierField()})) {
            return null;
        }

        return $this->{static::getAuthIdentifierField()};
    }

    /**
     * Set the user's password using secure hashing.
     *
     * Only hashes the password if it's not already hashed to prevent double hashing.
     * Dispatches PasswordChanged when the password of an existing user changes.
     *
     * @param string $password The new password to set
     * @return static The current instance for method chaining
     */
    public function setPassword(string $password): self
    {
        $field = static::getPasswordField();
        $previous = $this->{$field};
        $useLegacyHash = Config::get('accounts.use_legacy_hash', false);

        if ($useLegacyHash) {
            $this->password_salt = Str::random(10);
            $this->{$field} = md5($password . $this->password_salt);
        } elseif (!$this->isPasswordHashed($password)) {
            $this->{$field} = password_hash($password, PASSWORD_BCRYPT);
        } else {
            $this->{$field} = $password;
        }

        if (
            !empty($this->id) &&
            $this->{$field} !== $previous &&
            $this instanceof UserInterface
        ) {
            Dispatcher::dispatch(
                PasswordChanged::class,
                new PasswordChanged($this)
            );
        }

        return $this;
    }

    /**
     * Check if a password string is already hashed.
     *
     * @param string $password The password string to check
     * @return bool True if already hashed, false otherwise
     */
    private function isPasswordHashed(string $password): bool
    {
        // A length/prefix check would mistake a long passphrase for a hash.
        return password_get_info($password)['algo'] !== null;
    }

    /**
     * Get the email field name
     *
     * @return string
     */
    public static function getAuthIdentifierField(): string
    {
        if (!empty(static::$authIdentifierField)) {
            return static::$authIdentifierField;
        }
        return 'email';
    }

    /**
     * Get the password field name
     *
     * @return string
     */
    public static function getPasswordField(): string
    {
        if (!empty(static::$passwordField)) {
            return static::$passwordField;
        }

        return 'password';
    }
}
