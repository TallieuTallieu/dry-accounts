<?php

namespace Tnt\Account\Contracts;

use Tnt\Account\Contracts\User\UserInterface;
use Tnt\Account\TwoFactor\TwoFactorMailException;

/**
 * Email based second login step.
 *
 * The pending challenge lives in the session of the browser that entered the
 * password. Only a SHA-256 hash of the code is kept there.
 */
interface TwoFactorAuthenticationInterface
{
    /**
     * Whether two factor authentication is enabled in the configuration.
     *
     * @return bool
     */
    public function isEnabled(): bool;

    /**
     * Whether this user has to pass the second step: enabled in the
     * configuration, the model implements TwoFactorInterface, two factor
     * authentication is not switched off for the user, and the user's role
     * (when it implements TwoFactorRoleInterface) requires it.
     *
     * @param UserInterface $user
     * @return bool
     */
    public function isRequiredFor(UserInterface $user): bool;

    /**
     * Whether this browser carries a valid "remember this device" token for the user.
     *
     * @param UserInterface $user
     * @return bool
     */
    public function isDeviceRemembered(UserInterface $user): bool;

    /**
     * Mail a new code to the user and open a challenge in the session.
     *
     * @param UserInterface $user A user for which isRequiredFor() is true
     * @return string AttemptResult::TwoFactorRequired or AttemptResult::TwoFactorThrottled
     * @throws TwoFactorMailException When the code could not be mailed; no challenge is opened then
     */
    public function challenge(UserInterface $user): string;

    /**
     * Check a code against the open challenge.
     *
     * @param string $code The code the user typed
     * @param bool $remember Remember this device when the code is right
     * @return string One of the TwoFactorResult constants
     */
    public function verify(string $code, bool $remember = false): string;

    /**
     * Mail a new code for the open challenge.
     *
     * @return string AttemptResult::TwoFactorRequired, AttemptResult::TwoFactorThrottled or TwoFactorResult::NoChallenge
     * @throws TwoFactorMailException When the code could not be mailed; the open challenge is kept then
     */
    public function resend(): string;

    /**
     * Whether this session has an open challenge.
     *
     * @return bool
     */
    public function isPending(): bool;

    /**
     * The user of the open challenge.
     *
     * @return UserInterface|null
     */
    public function getPendingUser(): ?UserInterface;

    /**
     * Close the open challenge, if any.
     *
     * @return void
     */
    public function cancel(): void;

    /**
     * Revoke the "remember this device" token of this browser.
     *
     * @param UserInterface $user
     * @return void
     */
    public function forgetDevice(UserInterface $user): void;

    /**
     * Revoke every "remember this device" token of the user.
     *
     * @param UserInterface $user
     * @return void
     */
    public function forgetAllDevices(UserInterface $user): void;
}
