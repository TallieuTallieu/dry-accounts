<?php

namespace Tnt\Account\Tests;

use Tnt\Account\Authentication;
use Tnt\Account\Events\Authenticated;
use Tnt\Account\Events\Logout;
use Tnt\Account\Result\AttemptResult;
use Tnt\Account\Result\TwoFactorResult;
use Tnt\Account\Tests\Fakes\FakeDeviceCookie;
use Tnt\Account\Tests\Fakes\FakeUser;
use Tnt\Account\Tests\Fakes\FakeUserFactory;
use Tnt\Account\Tests\Fakes\FakeUserRepository;
use Tnt\Account\Tests\Fakes\FakeUserStorage;
use Tnt\Account\Tests\Fakes\InMemoryChallengeStorage;
use Tnt\Account\Tests\Fakes\InMemoryAttemptCounter;
use Tnt\Account\Tests\Fakes\InMemoryDeviceRepository;
use Tnt\Account\Tests\Fakes\RecordingMailer;
use Tnt\Account\TwoFactor\TwoFactorConfig;
use Tnt\Account\TwoFactor\TwoFactorMailException;
use Tnt\Account\TwoFactorAuthentication;

class AuthenticationTest extends TestCase
{
    /**
     * @var FakeUserStorage
     */
    private $storage;

    /**
     * @var FakeUserRepository
     */
    private $users;

    /**
     * @var RecordingMailer
     */
    private $mailer;

    /**
     * @var InMemoryChallengeStorage
     */
    private $challenges;

    /**
     * @var InMemoryAttemptCounter
     */
    private $attempts;

    /**
     * @var InMemoryDeviceRepository
     */
    private $devices;

    /**
     * @var FakeDeviceCookie
     */
    private $cookie;

    /**
     * @var FakeUser
     */
    private $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->storage = new FakeUserStorage();
        $this->users = new FakeUserRepository();
        $this->mailer = new RecordingMailer();
        $this->challenges = new InMemoryChallengeStorage();
        $this->devices = new InMemoryDeviceRepository();
        $this->attempts = new InMemoryAttemptCounter();
        $this->cookie = new FakeDeviceCookie();

        $this->user = new FakeUser(7, 'jane@example.com');
        $this->users->add($this->user, 'secret');

        $this->recordEvents([Authenticated::class, Logout::class]);
    }

    /**
     * Every Auth:: facade call gets a fresh Authentication from the container,
     * so the tests build a new one per step as well.
     *
     * @param bool $twoFactorEnabled
     */
    private function auth(bool $twoFactorEnabled = true): Authentication
    {
        $twoFactor = new TwoFactorAuthentication(
            TwoFactorConfig::fromArray(['enabled' => $twoFactorEnabled]),
            $this->mailer,
            $this->challenges,
            $this->devices,
            $this->cookie,
            $this->users,
            $this->attempts
        );

        return new Authentication(
            $this->storage,
            $this->users,
            new FakeUserFactory(),
            $twoFactor
        );
    }

    public function test_without_two_factor_authenticate_logs_in_as_before(): void
    {
        $this->assertTrue(
            $this->auth(false)->authenticate('jane@example.com', 'secret')
        );
        $this->assertSame($this->user, $this->storage->user);
        $this->assertSame(1, $this->dispatchCount(Authenticated::class));
        $this->assertSame([], $this->mailer->sent);
        $this->assertNull($this->challenges->data);
    }

    public function test_without_two_factor_attempt_reports_authenticated(): void
    {
        $this->assertSame(
            AttemptResult::Authenticated,
            $this->auth(false)->attempt('jane@example.com', 'secret')
        );
    }

    public function test_wrong_credentials_fail(): void
    {
        $this->assertSame(
            AttemptResult::Failed,
            $this->auth()->attempt('jane@example.com', 'wrong')
        );
        $this->assertSame(
            AttemptResult::Failed,
            $this->auth()->attempt('nobody@example.com', 'secret')
        );
        $this->assertFalse(
            $this->auth()->authenticate('jane@example.com', 'wrong')
        );
        $this->assertNull($this->storage->user);
        $this->assertSame([], $this->mailer->sent);
    }

    public function test_activated_only_refuses_an_inactive_user_before_any_code_is_mailed(): void
    {
        $this->user->is_activated = false;

        $this->assertSame(
            AttemptResult::Failed,
            $this->auth()->attempt('jane@example.com', 'secret', true)
        );
        $this->assertFalse(
            $this->auth()->authenticateActivated('jane@example.com', 'secret')
        );
        $this->assertSame([], $this->mailer->sent);
    }

    public function test_authenticate_fails_closed_when_two_factor_applies(): void
    {
        $this->assertFalse(
            $this->auth()->authenticate('jane@example.com', 'secret')
        );
        $this->assertFalse(
            $this->auth()->authenticateActivated('jane@example.com', 'secret')
        );

        $this->assertNull($this->storage->user);
        $this->assertFalse($this->auth()->isAuthenticated());
        $this->assertSame(0, $this->dispatchCount(Authenticated::class));
    }

    public function test_attempt_starts_the_second_step_without_logging_in(): void
    {
        $this->assertSame(
            AttemptResult::TwoFactorRequired,
            $this->auth()->attempt('jane@example.com', 'secret')
        );

        $this->assertNull($this->storage->user);
        $this->assertSame(0, $this->dispatchCount(Authenticated::class));
        $this->assertTrue($this->auth()->isTwoFactorPending());
        $this->assertCount(1, $this->mailer->sent);
    }

    public function test_verifying_the_code_logs_in_and_fires_authenticated_once(): void
    {
        $this->auth()->attempt('jane@example.com', 'secret');

        $this->assertSame(
            TwoFactorResult::Verified,
            $this->auth()->verifyTwoFactor($this->mailer->lastCode())
        );

        $this->assertSame($this->user, $this->storage->user);
        $this->assertSame(1, $this->dispatchCount(Authenticated::class));
        $this->assertFalse($this->auth()->isTwoFactorPending());
    }

    public function test_a_wrong_code_does_not_log_in(): void
    {
        $this->auth()->attempt('jane@example.com', 'secret');
        $wrong = $this->mailer->lastCode() === '000000' ? '000001' : '000000';

        $this->assertSame(
            TwoFactorResult::Invalid,
            $this->auth()->verifyTwoFactor($wrong)
        );
        $this->assertNull($this->storage->user);
        $this->assertSame(0, $this->dispatchCount(Authenticated::class));
    }

    public function test_verify_without_attempt_reports_no_challenge(): void
    {
        $this->assertSame(
            TwoFactorResult::NoChallenge,
            $this->auth()->verifyTwoFactor('123456')
        );
        $this->assertNull($this->storage->user);
    }

    public function test_verify_for_a_user_that_was_deleted_meanwhile(): void
    {
        $this->auth()->attempt('jane@example.com', 'secret');
        $this->users->remove(7);

        $this->assertSame(
            TwoFactorResult::NoChallenge,
            $this->auth()->verifyTwoFactor($this->mailer->lastCode())
        );
        $this->assertNull($this->storage->user);
        $this->assertFalse($this->auth()->isTwoFactorPending());
    }

    public function test_a_user_who_switched_two_factor_off_logs_in_directly(): void
    {
        $this->user->setTwoFactorDisabled(true);

        $this->assertTrue(
            $this->auth()->authenticate('jane@example.com', 'secret')
        );
        $this->assertSame([], $this->mailer->sent);
    }

    public function test_a_remembered_device_skips_the_second_step(): void
    {
        $this->auth()->attempt('jane@example.com', 'secret');
        $this->auth()->verifyTwoFactor($this->mailer->lastCode(), true);
        $this->storage->clear();

        $this->assertSame(
            AttemptResult::Authenticated,
            $this->auth()->attempt('jane@example.com', 'secret')
        );
        $this->assertCount(1, $this->mailer->sent);
    }

    public function test_a_remembered_device_of_another_user_does_not_count(): void
    {
        $other = new FakeUser(8, 'joe@example.com');
        $this->users->add($other, 'secret');

        $this->auth()->attempt('joe@example.com', 'secret');
        $this->auth()->verifyTwoFactor($this->mailer->lastCode(), true);
        $this->storage->clear();

        $this->assertSame(
            AttemptResult::TwoFactorRequired,
            $this->auth()->attempt('jane@example.com', 'secret')
        );
    }

    public function test_logout_forgets_this_device_and_any_open_challenge(): void
    {
        $this->devices->add(7, hash('sha256', 'other-browser'), time() + 3600);

        $this->auth()->attempt('jane@example.com', 'secret');
        $this->auth()->verifyTwoFactor($this->mailer->lastCode(), true);

        $this->auth()->logout();

        $this->assertNull($this->storage->user);
        $this->assertNull($this->cookie->token);
        $this->assertCount(1, $this->devices->rows);
        $this->assertSame(1, $this->dispatchCount(Logout::class));

        // The device is forgotten, so the next login needs a code again (still
        // within the mail cooldown here, hence throttled rather than mailed).
        $this->assertSame(
            AttemptResult::TwoFactorThrottled,
            $this->auth()->attempt('jane@example.com', 'secret')
        );
        $this->assertNull($this->storage->user);
    }

    public function test_logout_closes_an_open_challenge(): void
    {
        $this->auth()->attempt('jane@example.com', 'secret');
        $this->assertTrue($this->auth()->isTwoFactorPending());

        $this->auth()->logout();

        $this->assertFalse($this->auth()->isTwoFactorPending());
    }

    public function test_logout_without_two_factor_does_not_touch_devices(): void
    {
        $this->devices->add(7, hash('sha256', 'token'), time() + 3600);
        $this->cookie->token = 'token';

        $this->auth(false)->authenticate('jane@example.com', 'secret');
        $this->auth(false)->logout();

        $this->assertSame('token', $this->cookie->token);
        $this->assertCount(1, $this->devices->rows);
    }

    public function test_a_mail_failure_leaves_the_user_logged_out(): void
    {
        $this->mailer->failWith = new \RuntimeException('down');

        try {
            $this->auth()->attempt('jane@example.com', 'secret');
            $this->fail('Expected a TwoFactorMailException');
        } catch (TwoFactorMailException $exception) {
        }

        $this->assertNull($this->storage->user);
        $this->assertFalse($this->auth()->isTwoFactorPending());
    }

    public function test_resend_and_cancel_through_authentication(): void
    {
        $this->auth()->attempt('jane@example.com', 'secret');

        $this->assertSame(
            AttemptResult::TwoFactorThrottled,
            $this->auth()->resendTwoFactor()
        );

        $this->auth()->cancelTwoFactor();

        $this->assertFalse($this->auth()->isTwoFactorPending());
        $this->assertSame(
            TwoFactorResult::NoChallenge,
            $this->auth()->resendTwoFactor()
        );
    }

    public function test_a_new_login_clears_a_previous_session_user(): void
    {
        $this->storage->user = new FakeUser(99, 'someone@example.com');

        $this->assertSame(
            AttemptResult::TwoFactorRequired,
            $this->auth()->attempt('jane@example.com', 'secret')
        );
        $this->assertNull($this->storage->user);
    }
}
