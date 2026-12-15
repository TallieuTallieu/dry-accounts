<?php

namespace Tnt\Account;

use Tnt\Account\Contracts\Authorization\TwoFactorRoleInterface;
use Tnt\Account\Contracts\TwoFactor\AttemptCounterInterface;
use Tnt\Account\Contracts\TwoFactor\ChallengeStorageInterface;
use Tnt\Account\Contracts\TwoFactor\DeviceCookieInterface;
use Tnt\Account\Contracts\TwoFactor\DeviceRepositoryInterface;
use Tnt\Account\Contracts\TwoFactorAuthenticationInterface;
use Tnt\Account\Contracts\TwoFactorCodeMailerInterface;
use Tnt\Account\Contracts\User\HasRoleInterface;
use Tnt\Account\Contracts\User\TwoFactorInterface;
use Tnt\Account\Contracts\User\UserInterface;
use Tnt\Account\Contracts\UserRepositoryInterface;
use Tnt\Account\Result\AttemptResult;
use Tnt\Account\Result\TwoFactorResult;
use Tnt\Account\TwoFactor\Challenge;
use Tnt\Account\TwoFactor\TwoFactorConfig;
use Tnt\Account\TwoFactor\TwoFactorMailException;

/**
 * Email based second login step, following the rules of the dry admin:
 * a six digit code from random_int(), only its SHA-256 hash in the session,
 * a constant time comparison, a limited lifetime and number of attempts, a
 * per user cooldown on code mails and an optional "remember this device".
 *
 * This class only manages the challenge. Logging the user in after a
 * successful verification is up to Authentication.
 */
class TwoFactorAuthentication implements TwoFactorAuthenticationInterface
{
    /**
     * @var TwoFactorConfig
     */
    private $config;

    /**
     * @var TwoFactorCodeMailerInterface
     */
    private $mailer;

    /**
     * @var ChallengeStorageInterface
     */
    private $challenges;

    /**
     * @var DeviceRepositoryInterface
     */
    private $devices;

    /**
     * @var DeviceCookieInterface
     */
    private $deviceCookie;

    /**
     * @var UserRepositoryInterface
     */
    private $users;

    /**
     * @var AttemptCounterInterface
     */
    private $attempts;

    /**
     * @var (callable(): int)|null
     */
    private $clock;

    /**
     * @param TwoFactorConfig $config
     * @param TwoFactorCodeMailerInterface $mailer
     * @param ChallengeStorageInterface $challenges
     * @param DeviceRepositoryInterface $devices
     * @param DeviceCookieInterface $deviceCookie
     * @param UserRepositoryInterface $users
     * @param AttemptCounterInterface $attempts
     * @param (callable(): int)|null $clock Returns the current unix timestamp, time() when null
     */
    public function __construct(
        TwoFactorConfig $config,
        TwoFactorCodeMailerInterface $mailer,
        ChallengeStorageInterface $challenges,
        DeviceRepositoryInterface $devices,
        DeviceCookieInterface $deviceCookie,
        UserRepositoryInterface $users,
        AttemptCounterInterface $attempts,
        ?callable $clock = null
    ) {
        $this->config = $config;
        $this->mailer = $mailer;
        $this->challenges = $challenges;
        $this->devices = $devices;
        $this->deviceCookie = $deviceCookie;
        $this->users = $users;
        $this->attempts = $attempts;
        $this->clock = $clock;
    }

    /**
     * {@inheritdoc}
     */
    public function isEnabled(): bool
    {
        return $this->config->isEnabled();
    }

    /**
     * {@inheritdoc}
     */
    public function isRequiredFor(UserInterface $user): bool
    {
        if (
            !$this->config->isEnabled() ||
            !$user instanceof TwoFactorInterface ||
            $user->isTwoFactorDisabled()
        ) {
            return false;
        }

        $role = $user instanceof HasRoleInterface ? $user->getRole() : null;

        return !$role instanceof TwoFactorRoleInterface ||
            $role->requiresTwoFactor();
    }

    /**
     * {@inheritdoc}
     */
    public function isDeviceRemembered(UserInterface $user): bool
    {
        if (!$this->config->isRememberDeviceEnabled()) {
            return false;
        }

        $token = $this->deviceCookie->get();

        if ($token === null) {
            return false;
        }

        return $this->devices->exists(
            $user->getIdentifier(),
            $this->hash($token),
            $this->now()
        );
    }

    /**
     * {@inheritdoc}
     */
    public function challenge(UserInterface $user): string
    {
        if (!$this->isRequiredFor($user)) {
            throw new \LogicException(
                'Two factor authentication does not apply to this user.'
            );
        }

        /** @var UserInterface&TwoFactorInterface $user */
        $now = $this->now();

        if ($this->isCoolingDown($user, $now)) {
            $pending = $this->challenges->get();

            // A second password submit within the cooldown: the code that was
            // just mailed to this user still works, so keep that challenge.
            if (
                $pending !== null &&
                $pending->getUserId() === $user->getIdentifier() &&
                $this->isLive($pending, $now)
            ) {
                return AttemptResult::TwoFactorRequired;
            }

            $this->cancel();

            return AttemptResult::TwoFactorThrottled;
        }

        $this->cancel();
        $this->attempts->reset($user->getIdentifier());
        $this->sendCode($user, $now, 0);

        return AttemptResult::TwoFactorRequired;
    }

    /**
     * {@inheritdoc}
     */
    public function verify(string $code, bool $remember = false): string
    {
        $challenge = $this->challenges->get();

        if ($challenge === null) {
            return TwoFactorResult::NoChallenge;
        }

        $now = $this->now();

        if ($challenge->isExpired($now)) {
            $this->challenges->clear();

            return TwoFactorResult::Expired;
        }

        if ($challenge->getAttempts() >= $this->config->getMaxAttempts()) {
            $this->challenges->clear();

            return TwoFactorResult::TooManyAttempts;
        }

        // The session is not locked, so parallel requests all pass the check
        // above. The atomic counter is the limit that holds.
        if (
            !$this->attempts->consume(
                $challenge->getUserId(),
                $this->config->getMaxAttempts()
            )
        ) {
            $this->challenges->clear();

            return TwoFactorResult::TooManyAttempts;
        }

        $submitted = (string) preg_replace('/\s+/', '', $code);

        if (hash_equals($challenge->getCodeHash(), $this->hash($submitted))) {
            $this->challenges->clear();

            if ($remember && $this->config->isRememberDeviceEnabled()) {
                $this->rememberDevice($challenge->getUserId(), $now);
            }

            return TwoFactorResult::Verified;
        }

        $challenge = $challenge->withFailedAttempt();

        if ($challenge->getAttempts() >= $this->config->getMaxAttempts()) {
            $this->challenges->clear();

            return TwoFactorResult::TooManyAttempts;
        }

        $this->challenges->put($challenge);

        return TwoFactorResult::Invalid;
    }

    /**
     * {@inheritdoc}
     */
    public function resend(): string
    {
        $challenge = $this->challenges->get();
        $now = $this->now();

        // An expired or used up challenge needs the password again, as in the
        // dry admin: a stale session must not be able to request new codes.
        if ($challenge === null || !$this->isLive($challenge, $now)) {
            $this->cancel();

            return TwoFactorResult::NoChallenge;
        }

        $user = $this->users->withIdentifier($challenge->getUserId());

        if ($user === null || !$this->isRequiredFor($user)) {
            $this->cancel();

            return TwoFactorResult::NoChallenge;
        }

        /** @var UserInterface&TwoFactorInterface $user */
        if ($this->isCoolingDown($user, $now)) {
            return AttemptResult::TwoFactorThrottled;
        }

        // Wrong attempts carry over, so resending does not reset the limit.
        $this->sendCode($user, $now, $challenge->getAttempts());

        return AttemptResult::TwoFactorRequired;
    }

    /**
     * {@inheritdoc}
     */
    public function isPending(): bool
    {
        return $this->challenges->get() !== null;
    }

    /**
     * {@inheritdoc}
     */
    public function getPendingUser(): ?UserInterface
    {
        $challenge = $this->challenges->get();

        if ($challenge === null) {
            return null;
        }

        return $this->users->withIdentifier($challenge->getUserId());
    }

    /**
     * {@inheritdoc}
     */
    public function cancel(): void
    {
        if ($this->challenges->get() !== null) {
            $this->challenges->clear();
        }
    }

    /**
     * {@inheritdoc}
     */
    public function forgetDevice(UserInterface $user): void
    {
        $token = $this->deviceCookie->get();

        if ($token === null) {
            return;
        }

        $this->devices->remove($user->getIdentifier(), $this->hash($token));
        $this->deviceCookie->forget();
    }

    /**
     * {@inheritdoc}
     */
    public function forgetAllDevices(UserInterface $user): void
    {
        $this->devices->removeAllForUser($user->getIdentifier());
    }

    /**
     * Mail a fresh code and only then open the challenge, so a failed mail
     * leaves no challenge behind that can never be answered.
     *
     * @param UserInterface&TwoFactorInterface $user
     * @param int $now
     * @param int $attempts Wrong attempts to carry over
     * @return void
     * @throws TwoFactorMailException
     */
    private function sendCode($user, int $now, int $attempts): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        try {
            $this->mailer->send($user, $code);
        } catch (TwoFactorMailException $exception) {
            throw $exception;
        } catch (\Exception $exception) {
            throw new TwoFactorMailException(
                'The two factor verification code could not be mailed: ' .
                    $exception->getMessage(),
                0,
                $exception
            );
        }

        // Kept on the user, not in the session, so the cooldown holds across
        // sessions and browsers.
        $user->setTwoFactorLastSent($now);

        $user->save();

        $this->challenges->put(
            new Challenge(
                $user->getIdentifier(),
                $this->hash($code),
                $now + $this->config->getCodeTtl(),
                $attempts
            )
        );
    }

    /**
     * @param int $userId
     * @param int $now
     * @return void
     */
    private function rememberDevice(int $userId, int $now): void
    {
        $token = bin2hex(random_bytes(32));
        $expiresAt = $now + $this->config->getRememberDays() * 86400;

        $this->devices->removeExpired($now);
        $this->devices->add($userId, $this->hash($token), $expiresAt);
        $this->deviceCookie->set($token, $expiresAt);
    }

    /**
     * @param TwoFactorInterface $user
     * @param int $now
     * @return bool
     */
    private function isCoolingDown(TwoFactorInterface $user, int $now): bool
    {
        $lastSent = $user->getTwoFactorLastSent();

        return $lastSent !== null &&
            $now - $lastSent < $this->config->getCooldown();
    }

    /**
     * @param Challenge $challenge
     * @param int $now
     * @return bool
     */
    private function isLive(Challenge $challenge, int $now): bool
    {
        return !$challenge->isExpired($now) &&
            $challenge->getAttempts() < $this->config->getMaxAttempts();
    }

    /**
     * @param string $value
     * @return string
     */
    private function hash(string $value): string
    {
        return hash('sha256', $value);
    }

    /**
     * @return int
     */
    private function now(): int
    {
        if ($this->clock === null) {
            return time();
        }

        return (int) call_user_func($this->clock);
    }
}
