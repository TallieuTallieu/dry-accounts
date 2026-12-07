<?php

namespace Tnt\Account;

use dry\db\FetchException;
use Oak\Dispatcher\Facade\Dispatcher;
use Tnt\Account\Contracts\AuthenticationInterface;
use Tnt\Account\Contracts\TwoFactorAuthenticationInterface;
use Tnt\Account\Contracts\User\UserInterface;
use Tnt\Account\Contracts\UserFactoryInterface;
use Tnt\Account\Contracts\UserRepositoryInterface;
use Tnt\Account\Contracts\UserStorageInterface;
use Tnt\Account\Events\Authenticated;
use Tnt\Account\Events\Logout;
use Tnt\Account\Events\ResetPassword;
use Tnt\Account\Facade\TwoFactor;
use Tnt\Account\Result\AttemptResult;
use Tnt\Account\Result\TwoFactorResult;
use Tnt\Account\TwoFactor\TwoFactorMailException;

/**
 * Class Authentication
 * @package Tnt\Account
 */
class Authentication implements AuthenticationInterface
{
    /**
     * @var class-string<UserInterface>
     */
    private $model;

    /**
     * @var UserStorageInterface $userStorage
     */
    private $userStorage;

    /**
     * @var UserRepositoryInterface
     */
    private $userRepository;

    /**
     * @var UserFactoryInterface
     */
    private $userFactory;

    /**
     * @var TwoFactorAuthenticationInterface|null
     */
    private $twoFactor;

    /**
     * Authentication constructor.
     *
     * @param UserStorageInterface $userStorage User storage implementation
     * @param UserRepositoryInterface $userRepository User repository for data access
     * @param UserFactoryInterface $userFactory Factory for creating users
     * @param string $model User model class name
     * @param TwoFactorAuthenticationInterface|null $twoFactor Second login step, taken from the container when null
     */
    public function __construct(
        UserStorageInterface $userStorage,
        UserRepositoryInterface $userRepository,
        UserFactoryInterface $userFactory,
        string $model,
        ?TwoFactorAuthenticationInterface $twoFactor = null
    ) {
        $this->model = $model;
        $this->userStorage = $userStorage;
        $this->userRepository = $userRepository;
        $this->userFactory = $userFactory;
        $this->twoFactor = $twoFactor;
    }

    /**
     * Reset password for a user by setting a reset token.
     *
     * @param string $authIdentifier User's authentication identifier
     * @return bool True if reset token was set successfully, false otherwise
     */
    public function resetPassword(string $authIdentifier): bool
    {
        $authIdentifierField = $this->model::getAuthIdentifierField();

        try {
            /** @var UserInterface $user */
            $user = $this->model::load_by(
                $authIdentifierField,
                $authIdentifier
            );
            $user->setResetToken();
            $user->save();

            Dispatcher::dispatch(ResetPassword::class, new ResetPassword($user));
            return true;
        } catch (FetchException $exception) {
            return false;
        }
    }

    /**
     * Register a new user with the provided credentials.
     *
     * @param string $authIdentifier User's authentication identifier (email, username, etc.)
     * @param string $password User's password
     * @param array $data This data is passed to the userfactory data param
     * @return UserInterface|null The created user instance or null if registration failed
     */
    public function register(
        string $authIdentifier,
        string $password,
        array $data = []
    ): ?UserInterface {
        return $this->userFactory->register($authIdentifier, $password, $data);
    }

    /**
     * Check the credentials and log the user in, or start the second step.
     *
     * When two factor authentication applies to the user and this browser is
     * not remembered, a code is mailed and the user is not logged in yet:
     * call verifyTwoFactor() with the code to finish.
     *
     * @param string $authIdentifier User's authentication identifier
     * @param string $password User's password
     * @param bool $activatedOnly Only accept activated users
     * @return string One of the AttemptResult constants
     * @throws TwoFactorMailException When the code could not be mailed
     */
    public function attempt(
        string $authIdentifier,
        string $password,
        bool $activatedOnly = false
    ): string {
        if (!$this->userStorage->isEmpty()) {
            $this->userStorage->clear();
        }

        $user = $this->userRepository->withCredentials(
            $authIdentifier,
            $password
        );

        if ($user === null || ($activatedOnly && !$user->isActivated())) {
            return AttemptResult::Failed;
        }

        $twoFactor = $this->twoFactor();

        if (
            !$twoFactor->isRequiredFor($user) ||
            $twoFactor->isDeviceRemembered($user)
        ) {
            $this->login($user);

            return AttemptResult::Authenticated;
        }

        return $twoFactor->challenge($user);
    }

    /**
     * Finish the second step with the code from the mail.
     *
     * @param string $code The code the user typed
     * @param bool $remember Skip the second step on this device for accounts.two_factor.remember_days
     * @return string One of the TwoFactorResult constants; the user is logged in on TwoFactorResult::Verified
     */
    public function verifyTwoFactor(string $code, bool $remember = false): string
    {
        $twoFactor = $this->twoFactor();

        if (!$twoFactor->isPending()) {
            return TwoFactorResult::NoChallenge;
        }

        $user = $twoFactor->getPendingUser();

        if ($user === null) {
            $twoFactor->cancel();

            return TwoFactorResult::NoChallenge;
        }

        $result = $twoFactor->verify($code, $remember);

        if ($result === TwoFactorResult::Verified) {
            $this->login($user);
        }

        return $result;
    }

    /**
     * Mail a new code for the open challenge.
     *
     * @return string AttemptResult::TwoFactorRequired, AttemptResult::TwoFactorThrottled or TwoFactorResult::NoChallenge
     * @throws TwoFactorMailException When the code could not be mailed
     */
    public function resendTwoFactor(): string
    {
        return $this->twoFactor()->resend();
    }

    /**
     * Whether a code was mailed and the user still has to enter it.
     *
     * @return bool
     */
    public function isTwoFactorPending(): bool
    {
        return $this->twoFactor()->isEnabled() &&
            $this->twoFactor()->isPending();
    }

    /**
     * Abandon the second step.
     *
     * @return void
     */
    public function cancelTwoFactor()
    {
        $this->twoFactor()->cancel();
    }

    /**
     * Authenticate a user with the provided credentials.
     *
     * Returns true only when the user is fully logged in. When the second
     * step applies, a code is mailed and this returns false; use attempt()
     * and verifyTwoFactor() to support two factor authentication.
     *
     * @param string $authIdentifier User's authentication identifier
     * @param string $password User's password
     * @return bool True if authentication was successful, false otherwise
     */
    public function authenticate(string $authIdentifier, string $password): bool
    {
        return $this->attempt($authIdentifier, $password) ===
            AttemptResult::Authenticated;
    }

    /**
     * Authenticate a user with the provided credentials, but only if the user is activated.
     *
     * Returns true only when the user is fully logged in, see authenticate().
     *
     * @param string $authIdentifier User's authentication identifier
     * @param string $password User's password
     * @return bool True if authentication was successful and user is activated, false otherwise
     */
    public function authenticateActivated(
        string $authIdentifier,
        string $password
    ): bool {
        return $this->attempt($authIdentifier, $password, true) ===
            AttemptResult::Authenticated;
    }

    /**
     * Log out the currently authenticated user.
     * Clears the user storage and dispatches logout event.
     *
     * @return void
     */
    public function logout()
    {
        $twoFactor = $this->twoFactor();

        if ($twoFactor->isEnabled()) {
            $twoFactor->cancel();
        }

        if ($this->isAuthenticated()) {
            $user = $this->userStorage->retrieve();

            // Only this browser: other remembered devices stay trusted.
            if ($twoFactor->isEnabled()) {
                $twoFactor->forgetDevice($user);
            }

            $this->userStorage->clear();

            // Dispatch the Logout event
            Dispatcher::dispatch(Logout::class, new Logout($user));
        }
    }

    /**
     * Check if a user is currently authenticated.
     *
     * @return bool True if user is authenticated, false otherwise
     */
    public function isAuthenticated(): bool
    {
        return $this->userStorage->isValid();
    }

    /**
     * Check if a user is authenticated and their account is activated.
     *
     * @return bool True if user is authenticated and activated, false otherwise
     */
    public function isAuthenticatedAndActivated(): bool
    {
        $user = $this->userStorage->retrieve();

        if (empty($user)) {
            return false;
        }

        return $user->isActivated();
    }

    /**
     * Get the currently authenticated user.
     *
     * @return UserInterface|null The authenticated user or null if not authenticated
     */
    public function getUser(): ?UserInterface
    {
        return $this->userStorage->retrieve();
    }

    /**
     * Get an activated user by their authentication identifier.
     *
     * @param string $authIdentifier User's authentication identifier
     * @return UserInterface|null The activated user or null if not found
     */
    public function getActivatedUser(string $authIdentifier): ?UserInterface
    {
        return $this->userRepository->getActivated($authIdentifier);
    }

    /**
     * Log the user in: fire Authenticated and store the user.
     *
     * @param UserInterface $user
     * @return void
     */
    private function login(UserInterface $user)
    {
        $twoFactor = $this->twoFactor();

        if ($twoFactor->isEnabled()) {
            $twoFactor->cancel();
        }

        Dispatcher::dispatch(Authenticated::class, new Authenticated($user));

        $this->userStorage->store($user);
    }

    /**
     * @return TwoFactorAuthenticationInterface
     */
    private function twoFactor(): TwoFactorAuthenticationInterface
    {
        if ($this->twoFactor === null) {
            $this->twoFactor = TwoFactor::instance();
        }

        return $this->twoFactor;
    }
}
