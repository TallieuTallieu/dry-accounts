<?php

namespace Tnt\Account\Traits\User;

/**
 * Trait providing default implementation for TwoFactorInterface.
 *
 * Meant for models that also implement AuthenticatableInterface: the code is
 * mailed to the auth identifier unless getTwoFactorEmail() is overridden.
 */
trait TwoFactorTrait
{
    /**
     * Use a custom two_factor_disabled field by overriding
     * getTwoFactorDisabledField(): redeclaring this property in the model is a
     * fatal error.
     */
    protected static string $twoFactorDisabledField = '';

    /**
     * Use a custom two_factor_last_sent field by overriding
     * getTwoFactorLastSentField(): redeclaring this property in the model is a
     * fatal error.
     */
    protected static string $twoFactorLastSentField = '';

    /**
     * Whether two factor authentication is switched off for this user.
     *
     * @return bool
     */
    public function isTwoFactorDisabled(): bool
    {
        return (bool) ($this->{static::getTwoFactorDisabledField()} ?? false);
    }

    /**
     * Switch two factor authentication off (true) or on (false) for this user.
     *
     * @param bool $disabled
     * @return static The current instance for method chaining
     */
    public function setTwoFactorDisabled(bool $disabled): self
    {
        $this->{static::getTwoFactorDisabledField()} = $disabled ? 1 : 0;

        return $this;
    }

    /**
     * The address the verification code is mailed to: the auth identifier.
     *
     * @return string|null
     */
    public function getTwoFactorEmail(): ?string
    {
        return $this->getAuthIdentifier();
    }

    /**
     * When the last verification code was mailed to this user.
     *
     * @return int|null The unix timestamp, or null if never
     */
    public function getTwoFactorLastSent(): ?int
    {
        $lastSent = $this->{static::getTwoFactorLastSentField()} ?? null;

        return $lastSent === null || $lastSent === '' ? null : (int) $lastSent;
    }

    /**
     * Record when a verification code was mailed to this user.
     *
     * @param int|null $timestamp
     * @return static The current instance for method chaining
     */
    public function setTwoFactorLastSent(?int $timestamp): self
    {
        $this->{static::getTwoFactorLastSentField()} = $timestamp;

        return $this;
    }

    /**
     * Get the two_factor_disabled field name
     *
     * @return string
     */
    public static function getTwoFactorDisabledField(): string
    {
        if (!empty(static::$twoFactorDisabledField)) {
            return static::$twoFactorDisabledField;
        }

        return 'two_factor_disabled';
    }

    /**
     * Get the two_factor_last_sent field name
     *
     * @return string
     */
    public static function getTwoFactorLastSentField(): string
    {
        if (!empty(static::$twoFactorLastSentField)) {
            return static::$twoFactorLastSentField;
        }

        return 'two_factor_last_sent';
    }
}
