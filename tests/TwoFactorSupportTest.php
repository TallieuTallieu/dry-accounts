<?php

namespace Tnt\Account\Tests;

use Tnt\Account\Tests\Fakes\FakeUser;
use Tnt\Account\TwoFactor\Challenge;
use Tnt\Account\TwoFactor\EmailCodeMailer;
use Tnt\Account\TwoFactor\TwoFactorConfig;
use Tnt\Account\TwoFactor\TwoFactorMailException;

class TwoFactorSupportTest extends TestCase
{
    public function test_the_trait_reads_the_switch_from_database_values(): void
    {
        $user = new FakeUser(1, 'jane@example.com');

        foreach ([0, '0', null, false] as $value) {
            $user->two_factor_disabled = $value;
            $this->assertFalse($user->isTwoFactorDisabled());
        }

        foreach ([1, '1', true] as $value) {
            $user->two_factor_disabled = $value;
            $this->assertTrue($user->isTwoFactorDisabled());
        }

        $user->setTwoFactorDisabled(true);
        $this->assertSame(1, $user->two_factor_disabled);

        $user->setTwoFactorDisabled(false);
        $this->assertSame(0, $user->two_factor_disabled);
    }

    public function test_the_code_goes_to_the_auth_identifier_by_default(): void
    {
        $this->assertSame(
            'jane@example.com',
            (new FakeUser(1, 'jane@example.com'))->getTwoFactorEmail()
        );
    }

    public function test_last_sent_round_trips_through_database_strings(): void
    {
        $user = new FakeUser(1, 'jane@example.com');
        $this->assertNull($user->getTwoFactorLastSent());

        $user->two_factor_last_sent = '1700000000';
        $this->assertSame(1700000000, $user->getTwoFactorLastSent());

        $user->setTwoFactorLastSent(null);
        $this->assertNull($user->getTwoFactorLastSent());
    }

    public function test_field_names(): void
    {
        $this->assertSame(
            'two_factor_disabled',
            FakeUser::getTwoFactorDisabledField()
        );
        $this->assertSame(
            'two_factor_last_sent',
            FakeUser::getTwoFactorLastSentField()
        );
    }

    public function test_config_defaults(): void
    {
        $config = TwoFactorConfig::fromArray([]);

        $this->assertFalse($config->isEnabled());
        $this->assertSame(600, $config->getCodeTtl());
        $this->assertSame(5, $config->getMaxAttempts());
        $this->assertSame(60, $config->getCooldown());
        $this->assertSame(30, $config->getRememberDays());
        $this->assertTrue($config->isRememberDeviceEnabled());
        $this->assertSame('account-2fa-code', $config->getChannel());
        $this->assertSame(EmailCodeMailer::class, $config->getMailer());
        $this->assertNull($config->getTemplate());
        $this->assertSame(
            'Your verification code: 123456',
            $config->getSubject('123456')
        );
    }

    public function test_config_from_a_project(): void
    {
        $config = TwoFactorConfig::fromArray([
            'enabled' => true,
            'code_ttl' => 300,
            'max_attempts' => 3,
            'cooldown' => 120,
            'remember_days' => 0,
            'channel' => 'auth-code',
            'template' => 'emails/two-factor.tpl',
            'subject' => 'Je code: {code}',
        ]);

        $this->assertTrue($config->isEnabled());
        $this->assertSame(300, $config->getCodeTtl());
        $this->assertSame(3, $config->getMaxAttempts());
        $this->assertSame(120, $config->getCooldown());
        $this->assertFalse($config->isRememberDeviceEnabled());
        $this->assertSame('auth-code', $config->getChannel());
        $this->assertSame('emails/two-factor.tpl', $config->getTemplate());
        $this->assertSame('Je code: 654321', $config->getSubject('654321'));
    }

    public function test_an_incomplete_challenge_in_the_session_is_ignored(): void
    {
        $this->assertNull(Challenge::fromArray([]));
        $this->assertNull(
            Challenge::fromArray([
                'user' => 1,
                'code_hash' => 'x',
                'expires_at' => 5,
            ])
        );
        $this->assertNotNull(
            Challenge::fromArray([
                'user' => 1,
                'code_hash' => 'x',
                'expires_at' => 5,
                'attempts' => 0,
            ])
        );
    }

    public function test_the_mailer_refuses_a_user_without_an_address(): void
    {
        // dry3 always has send_now(), so the address check is the first one
        // that can fail. It runs before any channel or database access.
        $mailer = new EmailCodeMailer(TwoFactorConfig::fromArray([]));

        $this->expectException(TwoFactorMailException::class);
        $this->expectExceptionMessage('no address');

        $mailer->send(new FakeUser(1, ''), '123456');
    }

    public function test_the_default_template_shows_the_code_and_lifetime(): void
    {
        $render = static function (array $variables): string {
            extract($variables);
            ob_start();
            include __DIR__ . '/../templates/two-factor-code.php';

            return (string) ob_get_clean();
        };

        $html = $render([
            'code' => '042917',
            'ttl_minutes' => 10,
            'user' => null,
            'email' => 'jane@example.com',
        ]);

        $this->assertStringContainsString('042917', $html);
        $this->assertStringContainsString('valid for 10 minutes', $html);
    }
}
