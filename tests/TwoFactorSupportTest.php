<?php

namespace Tnt\Account\Tests;

use Tnt\Account\AccountServiceProvider;
use Tnt\Account\Contracts\TwoFactorAuthenticationInterface;
use Tnt\Account\Contracts\TwoFactorCodeMailerInterface;
use Tnt\Account\Contracts\TwoFactor\AttemptCounterInterface;
use Tnt\Account\Contracts\TwoFactor\ChallengeStorageInterface;
use Tnt\Account\Contracts\TwoFactor\DeviceCookieInterface;
use Tnt\Account\Contracts\TwoFactor\DeviceRepositoryInterface;
use Tnt\Account\Contracts\UserRepositoryInterface;
use Tnt\Account\Tests\Fakes\FakeDeviceCookie;
use Tnt\Account\Tests\Fakes\FakeUser;
use Tnt\Account\Tests\Fakes\FakeUserRepository;
use Tnt\Account\Tests\Fakes\InMemoryAttemptCounter;
use Tnt\Account\Tests\Fakes\InMemoryChallengeStorage;
use Tnt\Account\Tests\Fakes\InMemoryDeviceRepository;
use Tnt\Account\Tests\Fakes\RecordingMailer;
use Tnt\Account\TwoFactor\Challenge;
use Tnt\Account\TwoFactor\TwoFactorConfig;
use Tnt\Account\TwoFactor\UnconfiguredCodeMailer;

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
    }

    public function test_the_mailer_has_no_default(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'Set accounts.two_factor.mailer to a class implementing ' .
                TwoFactorCodeMailerInterface::class
        );

        TwoFactorConfig::fromArray(['enabled' => true])->getMailer();
    }

    public function test_the_provider_needs_no_mailer_while_two_factor_is_off(): void
    {
        $this->setAccountsConfig(['two_factor' => ['enabled' => false]]);

        (new AccountServiceProvider())->register($this->container);

        $this->assertFalse(
            $this->container->get(TwoFactorConfig::class)->isEnabled()
        );
    }

    public function test_the_two_factor_service_builds_without_a_mailer_while_two_factor_is_off(): void
    {
        $this->setAccountsConfig(['two_factor' => ['enabled' => false]]);

        (new AccountServiceProvider())->register($this->container);

        // Only the mailer is under test: the stores and the user repository the service also takes
        // are swapped for the in-memory fakes, which need no database.
        $this->container->set(
            ChallengeStorageInterface::class,
            InMemoryChallengeStorage::class
        );
        $this->container->set(
            DeviceRepositoryInterface::class,
            InMemoryDeviceRepository::class
        );
        $this->container->set(
            AttemptCounterInterface::class,
            InMemoryAttemptCounter::class
        );
        $this->container->set(
            DeviceCookieInterface::class,
            FakeDeviceCookie::class
        );
        $this->container->set(
            UserRepositoryInterface::class,
            FakeUserRepository::class
        );

        // Authentication and the API take the service on every request, so it
        // has to be built even when two factor is off and no mailer is set.
        $twoFactor = $this->container->get(
            TwoFactorAuthenticationInterface::class
        );

        $this->assertFalse($twoFactor->isEnabled());
        $this->assertInstanceOf(
            UnconfiguredCodeMailer::class,
            $this->container->get(TwoFactorCodeMailerInterface::class)
        );
    }

    public function test_the_stand_in_mailer_refuses_to_send(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            'Set accounts.two_factor.mailer to a class implementing ' .
                TwoFactorCodeMailerInterface::class
        );

        (new UnconfiguredCodeMailer())->send(new FakeUser(), '123456');
    }

    public function test_the_provider_resolves_the_project_mailer(): void
    {
        $this->setAccountsConfig([
            'two_factor' => [
                'enabled' => true,
                'mailer' => RecordingMailer::class,
            ],
        ]);

        (new AccountServiceProvider())->register($this->container);

        $this->assertInstanceOf(
            RecordingMailer::class,
            $this->container->get(TwoFactorCodeMailerInterface::class)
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
            'mailer' => RecordingMailer::class,
        ]);

        $this->assertTrue($config->isEnabled());
        $this->assertSame(300, $config->getCodeTtl());
        $this->assertSame(3, $config->getMaxAttempts());
        $this->assertSame(120, $config->getCooldown());
        $this->assertFalse($config->isRememberDeviceEnabled());
        $this->assertSame(RecordingMailer::class, $config->getMailer());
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
}
