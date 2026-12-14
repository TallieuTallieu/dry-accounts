<?php

namespace Tnt\Account\Facade;

use Oak\Facade;
use Tnt\Account\Contracts\TwoFactorAuthenticationInterface;
use Tnt\Account\Contracts\User\UserInterface;

/**
 * Static access to the two factor authentication service.
 *
 * Most projects only need the Auth facade (attempt(), verifyTwoFactor(),
 * resendTwoFactor()). This one gives access to the rest of the service.
 *
 * @method static bool isEnabled() Whether two factor authentication is enabled in the configuration
 * @method static bool isRequiredFor(UserInterface $user) Whether the user has to pass the second step
 * @method static bool isDeviceRemembered(UserInterface $user) Whether this browser is remembered for the user
 * @method static string challenge(UserInterface $user) Mail a new code and open a challenge
 * @method static string verify(string $code, bool $remember = false) Check a code, without logging the user in
 * @method static string resend() Mail a new code for the open challenge
 * @method static bool isPending() Whether this session has an open challenge
 * @method static UserInterface|null getPendingUser() The user of the open challenge
 * @method static void cancel() Close the open challenge
 * @method static void forgetDevice(UserInterface $user) Revoke the remembered device of this browser
 * @method static void forgetAllDevices(UserInterface $user) Revoke every remembered device of the user
 *
 * @extends Facade<TwoFactorAuthenticationInterface>
 */
class TwoFactor extends Facade
{
    protected static function getContract(): string
    {
        return TwoFactorAuthenticationInterface::class;
    }

    /**
     * The service instance behind the facade.
     *
     * @return TwoFactorAuthenticationInterface
     */
    public static function instance(): TwoFactorAuthenticationInterface
    {
        return static::getInstance();
    }
}
