<?php

namespace Tnt\Account\Facade;

use Oak\Facade;
use Tnt\Account\Contracts\AuthenticationInterface;
use Tnt\Account\Contracts\User\UserInterface;

/**
 * Authentication facade providing static access to authentication services.
 *
 * @method static bool resetPassword(string $authIdentifier) Reset password for a user by setting a reset token
 * @method static UserInterface|null register(string $authIdentifier, string $password) Register a new user with credentials
 * @method static string attempt(string $authIdentifier, string $password, bool $activatedOnly = false) Check credentials and log in or start the second step; returns an AttemptResult constant
 * @method static string verifyTwoFactor(string $code, bool $remember = false) Finish the second step; returns a TwoFactorResult constant
 * @method static string resendTwoFactor() Mail a new code for the open challenge
 * @method static bool isTwoFactorPending() Whether a code was mailed and still has to be entered
 * @method static void cancelTwoFactor() Abandon the second step
 * @method static bool authenticate(string $authIdentifier, string $password) Authenticate user with any activation status; false while the second step is pending
 * @method static bool authenticateActivated(string $authIdentifier, string $password) Authenticate only activated users; false while the second step is pending
 * @method static void logout() Log out the current user, forget this remembered device and dispatch logout event
 * @method static bool isAuthenticated() Check if a user is currently authenticated
 * @method static bool isAuthenticatedAndActivated() Check if user is authenticated and their account is activated
 * @method static UserInterface|null getUser() Get the currently authenticated user
 * @method static UserInterface|null getActivatedUser(string $authIdentifier) Get an activated user by their identifier
 *
 * @extends Facade<AuthenticationInterface>
 */
class Auth extends Facade
{
    protected static function getContract(): string
    {
        return AuthenticationInterface::class;
    }
}
