<?php

namespace Tnt\Account\Tests;

use Tnt\Account\Result\AttemptResult;
use Tnt\Account\Result\TwoFactorResult;
use Tnt\Account\Tests\Fakes\FakeDeviceCookie;
use Tnt\Account\Tests\Fakes\FakeUser;
use Tnt\Account\Tests\Fakes\FakeUserRepository;
use Tnt\Account\Tests\Fakes\FakeUserWithoutTwoFactor;
use Tnt\Account\Tests\Fakes\InMemoryChallengeStorage;
use Tnt\Account\Tests\Fakes\InMemoryAttemptCounter;
use Tnt\Account\Tests\Fakes\InMemoryDeviceRepository;
use Tnt\Account\Tests\Fakes\RecordingMailer;
use Tnt\Account\TwoFactor\TwoFactorConfig;
use Tnt\Account\TwoFactor\TwoFactorMailException;
use Tnt\Account\TwoFactorAuthentication;

class TwoFactorAuthenticationTest extends TestCase
{
    /**
     * @var int
     */
    private $now = 1000000;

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
     * @var FakeUserRepository
     */
    private $users;

    /**
     * @var FakeUser
     */
    private $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mailer = new RecordingMailer();
        $this->challenges = new InMemoryChallengeStorage();
        $this->devices = new InMemoryDeviceRepository();
        $this->attempts = new InMemoryAttemptCounter();
        $this->cookie = new FakeDeviceCookie();
        $this->users = new FakeUserRepository();

        $this->user = new FakeUser(7, 'jane@example.com');
        $this->users->add($this->user, 'secret');
    }

    /**
     * @param array<string, mixed> $config
     */
    private function service(array $config = []): TwoFactorAuthentication
    {
        return new TwoFactorAuthentication(
            TwoFactorConfig::fromArray(
                array_merge(['enabled' => true], $config)
            ),
            $this->mailer,
            $this->challenges,
            $this->devices,
            $this->cookie,
            $this->users,
            $this->attempts,
            function () {
                return $this->now;
            }
        );
    }

    public function test_it_is_off_by_default(): void
    {
        $service = new TwoFactorAuthentication(
            TwoFactorConfig::fromArray([]),
            $this->mailer,
            $this->challenges,
            $this->devices,
            $this->cookie,
            $this->users,
            $this->attempts
        );

        $this->assertFalse($service->isEnabled());
        $this->assertFalse($service->isRequiredFor($this->user));
    }

    public function test_it_applies_only_to_users_that_opt_in_and_did_not_switch_it_off(): void
    {
        $service = $this->service();

        $this->assertTrue($service->isRequiredFor($this->user));
        $this->assertFalse(
            $service->isRequiredFor(
                new FakeUserWithoutTwoFactor(8, 'joe@example.com')
            )
        );

        $this->user->setTwoFactorDisabled(true);

        $this->assertFalse($service->isRequiredFor($this->user));
    }

    public function test_challenge_mails_a_six_digit_code_and_keeps_only_its_hash(): void
    {
        $result = $this->service()->challenge($this->user);

        $this->assertSame(AttemptResult::TwoFactorRequired, $result);
        $this->assertCount(1, $this->mailer->sent);
        $this->assertSame(
            'jane@example.com',
            $this->mailer->sent[0]['address']
        );

        $code = $this->mailer->lastCode();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        $this->assertSame(7, $this->challenges->data['user']);
        $this->assertSame(
            hash('sha256', $code),
            $this->challenges->data['code_hash']
        );
        $this->assertSame(
            $this->now + 600,
            $this->challenges->data['expires_at']
        );
        $this->assertSame(0, $this->challenges->data['attempts']);
        $this->assertStringNotContainsString(
            $code,
            serialize($this->challenges->data)
        );

        $this->assertSame($this->now, $this->user->getTwoFactorLastSent());
        $this->assertSame(1, $this->user->saves);
    }

    public function test_the_right_code_verifies_and_closes_the_challenge(): void
    {
        $service = $this->service();
        $service->challenge($this->user);

        $this->assertSame(
            TwoFactorResult::Verified,
            $service->verify($this->mailer->lastCode())
        );
        $this->assertFalse($service->isPending());
        $this->assertSame(
            TwoFactorResult::NoChallenge,
            $service->verify($this->mailer->lastCode())
        );
    }

    public function test_spaces_in_the_code_are_ignored(): void
    {
        $service = $this->service();
        $service->challenge($this->user);
        $code = $this->mailer->lastCode();

        $this->assertSame(
            TwoFactorResult::Verified,
            $service->verify(
                ' ' . substr($code, 0, 3) . ' ' . substr($code, 3) . "\n"
            )
        );
    }

    public function test_a_wrong_code_counts_an_attempt_and_keeps_the_challenge(): void
    {
        $service = $this->service();
        $service->challenge($this->user);

        $this->assertSame(
            TwoFactorResult::Invalid,
            $service->verify($this->wrongCode())
        );
        $this->assertTrue($service->isPending());
        $this->assertSame(1, $this->challenges->data['attempts']);

        $this->assertSame(
            TwoFactorResult::Verified,
            $service->verify($this->mailer->lastCode())
        );
    }

    public function test_the_fifth_wrong_code_ends_the_challenge(): void
    {
        $service = $this->service();
        $service->challenge($this->user);

        for ($i = 0; $i < 4; $i++) {
            $this->assertSame(
                TwoFactorResult::Invalid,
                $service->verify($this->wrongCode())
            );
        }

        $this->assertSame(
            TwoFactorResult::TooManyAttempts,
            $service->verify($this->wrongCode())
        );
        $this->assertFalse($service->isPending());
        $this->assertSame(
            TwoFactorResult::NoChallenge,
            $service->verify($this->mailer->lastCode())
        );
    }

    public function test_parallel_requests_cannot_get_around_the_attempt_limit(): void
    {
        $service = $this->service();
        $service->challenge($this->user);

        // Parallel requests all read the session before any of them writes it
        // back, so each sees a challenge without wrong attempts.
        $session = $this->challenges->data;

        for ($i = 0; $i < 5; $i++) {
            $this->challenges->data = $session;
            $this->assertSame(
                TwoFactorResult::Invalid,
                $service->verify($this->wrongCode())
            );
        }

        $this->challenges->data = $session;
        $this->assertSame(
            TwoFactorResult::TooManyAttempts,
            $service->verify($this->mailer->lastCode())
        );
        $this->assertFalse($service->isPending());
    }

    public function test_a_new_challenge_resets_the_attempt_count(): void
    {
        $service = $this->service();
        $service->challenge($this->user);

        for ($i = 0; $i < 5; $i++) {
            $service->verify($this->wrongCode());
        }

        $this->now += 60;
        $service->challenge($this->user);

        $this->assertSame(
            TwoFactorResult::Verified,
            $service->verify($this->mailer->lastCode())
        );
    }

    public function test_max_attempts_is_configurable(): void
    {
        $service = $this->service(['max_attempts' => 2]);
        $service->challenge($this->user);

        $this->assertSame(
            TwoFactorResult::Invalid,
            $service->verify($this->wrongCode())
        );
        $this->assertSame(
            TwoFactorResult::TooManyAttempts,
            $service->verify($this->wrongCode())
        );
    }

    public function test_a_code_expires_after_ten_minutes(): void
    {
        $service = $this->service();
        $service->challenge($this->user);

        $this->now += 599;
        $this->assertSame(
            TwoFactorResult::Invalid,
            $service->verify($this->wrongCode())
        );

        $this->now += 1;
        $this->assertSame(
            TwoFactorResult::Expired,
            $service->verify($this->mailer->lastCode())
        );
        $this->assertFalse($service->isPending());
    }

    public function test_code_ttl_is_configurable(): void
    {
        $service = $this->service(['code_ttl' => 60]);
        $service->challenge($this->user);

        $this->now += 60;

        $this->assertSame(
            TwoFactorResult::Expired,
            $service->verify($this->mailer->lastCode())
        );
    }

    public function test_verify_without_a_challenge(): void
    {
        $this->assertSame(
            TwoFactorResult::NoChallenge,
            $this->service()->verify('123456')
        );
    }

    public function test_a_second_code_within_the_cooldown_is_throttled(): void
    {
        $service = $this->service();
        $service->challenge($this->user);
        $service->cancel();

        $this->now += 59;

        $this->assertSame(
            AttemptResult::TwoFactorThrottled,
            $service->challenge($this->user)
        );
        $this->assertCount(1, $this->mailer->sent);
        $this->assertFalse($service->isPending());

        $this->now += 1;

        $this->assertSame(
            AttemptResult::TwoFactorRequired,
            $service->challenge($this->user)
        );
        $this->assertCount(2, $this->mailer->sent);
    }

    public function test_the_cooldown_lives_on_the_user_so_it_holds_across_sessions(): void
    {
        $this->service()->challenge($this->user);

        // Another browser: a fresh, empty session.
        $this->challenges = new InMemoryChallengeStorage();
        $this->now += 10;

        $this->assertSame(
            AttemptResult::TwoFactorThrottled,
            $this->service()->challenge($this->user)
        );
        $this->assertCount(1, $this->mailer->sent);
    }

    public function test_submitting_the_password_again_within_the_cooldown_keeps_the_open_challenge(): void
    {
        $service = $this->service();
        $service->challenge($this->user);
        $code = $this->mailer->lastCode();

        $this->now += 20;

        $this->assertSame(
            AttemptResult::TwoFactorRequired,
            $service->challenge($this->user)
        );
        $this->assertCount(1, $this->mailer->sent);
        $this->assertSame(TwoFactorResult::Verified, $service->verify($code));
    }

    public function test_the_cooldown_is_configurable(): void
    {
        $service = $this->service(['cooldown' => 0]);
        $service->challenge($this->user);
        $service->challenge($this->user);

        $this->assertCount(2, $this->mailer->sent);
    }

    public function test_a_failed_mail_opens_no_challenge(): void
    {
        $this->mailer->failWith = new \RuntimeException(
            'Email transport failed'
        );
        $service = $this->service();

        try {
            $service->challenge($this->user);
            $this->fail('Expected a TwoFactorMailException');
        } catch (TwoFactorMailException $exception) {
            $this->assertStringContainsString(
                'Email transport failed',
                $exception->getMessage()
            );
        }

        $this->assertFalse($service->isPending());
        $this->assertNull($this->user->getTwoFactorLastSent());
        $this->assertSame(0, $this->user->saves);
    }

    public function test_challenge_refuses_a_user_without_two_factor(): void
    {
        $this->expectException(\LogicException::class);

        $this->service()->challenge(
            new FakeUserWithoutTwoFactor(8, 'joe@example.com')
        );
    }

    public function test_resend_mails_a_new_code_and_keeps_the_attempt_count(): void
    {
        $service = $this->service();
        $service->challenge($this->user);
        $first = $this->mailer->lastCode();
        $service->verify($this->wrongCode());

        $this->now += 30;
        $this->assertSame(
            AttemptResult::TwoFactorThrottled,
            $service->resend()
        );
        $this->assertCount(1, $this->mailer->sent);

        $this->now += 30;
        $this->assertSame(AttemptResult::TwoFactorRequired, $service->resend());
        $this->assertCount(2, $this->mailer->sent);
        $this->assertSame(1, $this->challenges->data['attempts']);
        $this->assertSame(
            $this->now + 600,
            $this->challenges->data['expires_at']
        );

        if ($first !== $this->mailer->lastCode()) {
            $this->assertSame(
                TwoFactorResult::Invalid,
                $service->verify($first)
            );
        }

        $this->assertSame(
            TwoFactorResult::Verified,
            $service->verify($this->mailer->lastCode())
        );
    }

    public function test_resend_needs_a_live_challenge(): void
    {
        $service = $this->service();

        $this->assertSame(TwoFactorResult::NoChallenge, $service->resend());

        $service->challenge($this->user);
        $this->now += 600;

        $this->assertSame(TwoFactorResult::NoChallenge, $service->resend());
        $this->assertFalse($service->isPending());
        $this->assertCount(1, $this->mailer->sent);
    }

    public function test_a_failed_resend_keeps_the_open_challenge(): void
    {
        $service = $this->service();
        $service->challenge($this->user);
        $code = $this->mailer->lastCode();

        $this->now += 60;
        $this->mailer->failWith = new \RuntimeException('down');

        try {
            $service->resend();
            $this->fail('Expected a TwoFactorMailException');
        } catch (TwoFactorMailException $exception) {
        }

        $this->assertSame(TwoFactorResult::Verified, $service->verify($code));
    }

    public function test_pending_user_and_cancel(): void
    {
        $service = $this->service();

        $this->assertNull($service->getPendingUser());

        $service->challenge($this->user);

        $this->assertSame($this->user, $service->getPendingUser());

        $service->cancel();

        $this->assertFalse($service->isPending());
        $this->assertNull($service->getPendingUser());
    }

    public function test_remember_device_stores_only_a_hash_and_sets_the_cookie(): void
    {
        $service = $this->service();
        $service->challenge($this->user);
        $service->verify($this->mailer->lastCode(), true);

        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{64}$/',
            (string) $this->cookie->token
        );
        $this->assertSame($this->now + 30 * 86400, $this->cookie->expiresAt);
        $this->assertCount(1, $this->devices->rows);
        $this->assertSame(
            hash('sha256', $this->cookie->token),
            $this->devices->rows[0]['token_hash']
        );
        $this->assertSame(7, $this->devices->rows[0]['user']);

        $this->assertTrue($service->isDeviceRemembered($this->user));
        $this->assertFalse(
            $service->isDeviceRemembered(new FakeUser(8, 'joe@example.com'))
        );
    }

    public function test_without_remember_no_device_is_stored(): void
    {
        $service = $this->service();
        $service->challenge($this->user);
        $service->verify($this->mailer->lastCode(), false);

        $this->assertNull($this->cookie->token);
        $this->assertSame([], $this->devices->rows);
        $this->assertFalse($service->isDeviceRemembered($this->user));
    }

    public function test_remember_days_zero_turns_remember_device_off(): void
    {
        $service = $this->service(['remember_days' => 0]);
        $service->challenge($this->user);
        $service->verify($this->mailer->lastCode(), true);

        $this->assertNull($this->cookie->token);
        $this->assertSame([], $this->devices->rows);

        $this->cookie->token = str_repeat('a', 64);
        $this->devices->add(
            7,
            hash('sha256', $this->cookie->token),
            $this->now + 3600
        );

        $this->assertFalse($service->isDeviceRemembered($this->user));
    }

    public function test_a_remembered_device_expires(): void
    {
        $service = $this->service(['remember_days' => 1]);
        $service->challenge($this->user);
        $service->verify($this->mailer->lastCode(), true);

        $this->now += 86399;
        $this->assertTrue($service->isDeviceRemembered($this->user));

        $this->now += 1;
        $this->assertFalse($service->isDeviceRemembered($this->user));
    }

    public function test_forget_device_revokes_only_this_browser(): void
    {
        $this->devices->add(
            7,
            hash('sha256', 'other-browser'),
            $this->now + 3600
        );

        $service = $this->service();
        $service->challenge($this->user);
        $service->verify($this->mailer->lastCode(), true);

        $service->forgetDevice($this->user);

        $this->assertNull($this->cookie->token);
        $this->assertCount(1, $this->devices->rows);
        $this->assertSame(
            hash('sha256', 'other-browser'),
            $this->devices->rows[0]['token_hash']
        );
    }

    public function test_forget_all_devices_revokes_every_device_of_the_user(): void
    {
        $this->devices->add(7, hash('sha256', 'a'), $this->now + 3600);
        $this->devices->add(7, hash('sha256', 'b'), $this->now + 3600);
        $this->devices->add(8, hash('sha256', 'c'), $this->now + 3600);

        $this->service()->forgetAllDevices($this->user);

        $this->assertCount(1, $this->devices->rows);
        $this->assertSame(8, $this->devices->rows[0]['user']);
    }

    private function wrongCode(): string
    {
        return $this->mailer->lastCode() === '000000' ? '000001' : '000000';
    }
}
