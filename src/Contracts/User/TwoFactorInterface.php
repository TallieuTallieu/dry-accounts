<?php

namespace Tnt\Account\Contracts\User;

/**
 * Opt in contract for two factor authentication.
 *
 * A user model that implements this interface takes part in two factor
 * authentication when it is enabled in accounts.two_factor.enabled, unless
 * two factor authentication is switched off for that user.
 */
interface TwoFactorInterface
{
    /**
     * Whether two factor authentication is switched off for this user.
     *
     * @return bool
     */
    public function isTwoFactorDisabled(): bool;

    /**
     * Switch two factor authentication off (true) or on (false) for this user.
     *
     * @param bool $disabled
     * @return static The current instance for method chaining
     */
    public function setTwoFactorDisabled(bool $disabled): self;

    /**
     * The address the verification code is mailed to.
     *
     * @return string|null
     */
    public function getTwoFactorEmail(): ?string;

    /**
     * When the last verification code was mailed to this user.
     *
     * @return int|null The unix timestamp, or null if never
     */
    public function getTwoFactorLastSent(): ?int;

    /**
     * Record when a verification code was mailed to this user.
     *
     * @param int|null $timestamp
     * @return static The current instance for method chaining
     */
    public function setTwoFactorLastSent(?int $timestamp): self;

    /**
     * Get the two_factor_disabled field name
     *
     * @return string
     */
    public static function getTwoFactorDisabledField(): string;

    /**
     * Get the two_factor_last_sent field name
     *
     * @return string
     */
    public static function getTwoFactorLastSentField(): string;
}
