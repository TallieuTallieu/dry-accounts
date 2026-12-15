<?php

namespace Tnt\Account\Tests;

use Tnt\Account\Authentication;
use Tnt\Account\Authorization;
use Tnt\Account\Contracts\AuthenticationInterface;
use Tnt\Account\Contracts\AuthorizationInterface;
use Tnt\Account\Facade\Gate;
use Tnt\Account\Tests\Fakes\FakeAbility;
use Tnt\Account\Tests\Fakes\FakeDenied;
use Tnt\Account\Tests\Fakes\FakeGuard;
use Tnt\Account\Tests\Fakes\FakePlainRole;
use Tnt\Account\Tests\Fakes\FakeRole;
use Tnt\Account\Tests\Fakes\FakeRoleUser;
use Tnt\Account\Tests\Fakes\FakeUser;
use Tnt\Account\Tests\Fakes\FakeUserFactory;
use Tnt\Account\Tests\Fakes\FakeUserRepository;
use Tnt\Account\Tests\Fakes\FakeUserStorage;
use Tnt\Account\Tests\Fakes\FakeDeviceCookie;
use Tnt\Account\Tests\Fakes\InMemoryAttemptCounter;
use Tnt\Account\Tests\Fakes\InMemoryChallengeStorage;
use Tnt\Account\Tests\Fakes\InMemoryDeviceRepository;
use Tnt\Account\Tests\Fakes\RecordingMailer;
use Tnt\Account\Result\AttemptResult;
use Tnt\Account\Twig\AccountExtension;
use Tnt\Account\TwoFactor\TwoFactorConfig;
use Tnt\Account\TwoFactorAuthentication;

class RolesTest extends TestCase
{
    /**
     * @var FakeUserStorage
     */
    private $storage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setAccountsConfig(['roles' => FakeRole::class]);

        $this->storage = new FakeUserStorage();
        $auth = new Authentication(
            $this->storage,
            new FakeUserRepository(),
            new FakeUserFactory()
        );
        $this->container->instance(AuthenticationInterface::class, $auth);
        $this->container->instance(
            AuthorizationInterface::class,
            new Authorization($auth)
        );
    }

    private function signIn(
        ?FakeRole $role,
        bool $activated = true
    ): FakeRoleUser {
        $user = new FakeRoleUser(7, 'jane@example.com');
        $user->setRole($role);
        $user->is_activated = $activated;
        $this->storage->user = $user;

        return $user;
    }

    public function test_get_role_throws_without_a_role_enum_in_the_config(): void
    {
        foreach ([null, \stdClass::class] as $roles) {
            $this->setAccountsConfig(['roles' => $roles]);

            try {
                (new FakeRoleUser())->getRole();
                $this->fail(
                    'No LogicException for ' . var_export($roles, true)
                );
            } catch (\LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_null_empty_or_unknown_role_grants_nothing(): void
    {
        foreach ([null, '', 'ghost'] as $value) {
            $user = new FakeRoleUser();
            $user->role = $value;

            $this->assertNull($user->getRole());
            $this->assertSame([], $user->abilities());
            $this->assertFalse($user->can(FakeAbility::OrdersPlace));
        }
    }

    public function test_set_role_stores_and_clears_the_value(): void
    {
        $user = new FakeRoleUser();

        $user->setRole(FakeRole::Cashier);
        $this->assertSame('cashier', $user->role);
        $this->assertSame(FakeRole::Cashier, $user->getRole());
        $this->assertTrue($user->can(FakeAbility::OrdersPlace));
        $this->assertFalse($user->can(FakeAbility::OrdersEdit));

        $user->setRole(null);
        $this->assertNull($user->role);
    }

    public function test_gate_denies_a_visitor(): void
    {
        $this->assertFalse(Gate::can(FakeAbility::OrdersPlace));
    }

    public function test_gate_denies_a_deactivated_account(): void
    {
        $this->signIn(FakeRole::Admin, false);

        $this->assertFalse(Gate::can(FakeAbility::OrdersPlace));
    }

    public function test_gate_denies_a_user_without_a_role_interface(): void
    {
        $this->storage->user = new FakeUser(7, 'jane@example.com');

        $this->assertFalse(Gate::can(FakeAbility::OrdersPlace));
    }

    public function test_gate_follows_the_role(): void
    {
        $this->signIn(FakeRole::Cashier);

        $this->assertTrue(Gate::can(FakeAbility::OrdersPlace));
        $this->assertFalse(Gate::can(FakeAbility::OrdersEdit));
    }

    public function test_guard_returns_the_user_whose_role_grants_the_ability(): void
    {
        $user = $this->signIn(FakeRole::Cashier);

        $this->assertSame($user, FakeGuard::guard(FakeAbility::OrdersPlace));
    }

    public function test_guard_denies_with_the_activated_user(): void
    {
        $user = $this->signIn(FakeRole::Cashier);

        $denied = $this->deniedBy(FakeAbility::OrdersEdit);

        $this->assertSame($user, $denied->user);
        $this->assertSame(FakeAbility::OrdersEdit, $denied->ability);
    }

    public function test_guard_denies_with_null_for_a_deactivated_account_or_a_visitor(): void
    {
        $this->assertNull($this->deniedBy(FakeAbility::OrdersPlace)->user);

        $this->signIn(FakeRole::Admin, false);
        $this->assertNull($this->deniedBy(FakeAbility::OrdersPlace)->user);
    }

    public function test_twig_can_takes_a_case_or_its_value(): void
    {
        $this->signIn(FakeRole::Cashier);
        $twig = new AccountExtension();

        $this->assertTrue($twig->can(FakeAbility::OrdersPlace));
        $this->assertTrue($twig->can('orders.place'));
        $this->assertFalse($twig->can(FakeAbility::OrdersEdit));
        $this->assertFalse($twig->can('orders.edit'));
        $this->assertFalse($twig->can('orders.plcae'));
    }

    public function test_twig_can_is_false_for_a_visitor(): void
    {
        $this->assertFalse((new AccountExtension())->can('orders.place'));
    }

    public function test_a_role_can_switch_two_factor_off(): void
    {
        $twoFactor = $this->twoFactor(true);

        $this->assertTrue(
            $twoFactor->isRequiredFor($this->signIn(FakeRole::Admin))
        );
        $this->assertFalse(
            $twoFactor->isRequiredFor($this->signIn(FakeRole::Cashier))
        );
    }

    public function test_without_a_role_two_factor_keeps_its_usual_rules(): void
    {
        $this->assertTrue(
            $this->twoFactor(true)->isRequiredFor($this->signIn(null))
        );
    }

    public function test_a_role_enum_without_the_interface_keeps_two_factor(): void
    {
        $this->setAccountsConfig(['roles' => FakePlainRole::class]);
        $user = new FakeRoleUser(7, 'jane@example.com');
        $user->setRole(FakePlainRole::Staff);

        $this->assertTrue($this->twoFactor(true)->isRequiredFor($user));
    }

    public function test_a_role_never_turns_two_factor_on(): void
    {
        $admin = $this->signIn(FakeRole::Admin);

        $this->assertFalse($this->twoFactor(false)->isRequiredFor($admin));

        $admin->setTwoFactorDisabled(true);
        $this->assertFalse($this->twoFactor(true)->isRequiredFor($admin));
    }

    public function test_attempt_logs_a_role_without_two_factor_in_directly(): void
    {
        $cashier = new FakeRoleUser(8, 'cashier@example.com');
        $cashier->setRole(FakeRole::Cashier);
        $users = new FakeUserRepository();
        $users->add($cashier, 'secret');
        $mailer = new RecordingMailer();
        $auth = new Authentication(
            $this->storage,
            $users,
            new FakeUserFactory(),
            new TwoFactorAuthentication(
                TwoFactorConfig::fromArray(['enabled' => true]),
                $mailer,
                new InMemoryChallengeStorage(),
                new InMemoryDeviceRepository(),
                new FakeDeviceCookie(),
                $users,
                new InMemoryAttemptCounter()
            )
        );

        $this->assertSame(
            AttemptResult::Authenticated,
            $auth->attempt('cashier@example.com', 'secret')
        );
        $this->assertSame($cashier, $this->storage->user);
        $this->assertSame([], $mailer->sent);
    }

    private function twoFactor(bool $enabled): TwoFactorAuthentication
    {
        return new TwoFactorAuthentication(
            TwoFactorConfig::fromArray(['enabled' => $enabled]),
            new RecordingMailer(),
            new InMemoryChallengeStorage(),
            new InMemoryDeviceRepository(),
            new FakeDeviceCookie(),
            new FakeUserRepository(),
            new InMemoryAttemptCounter()
        );
    }

    private function deniedBy(FakeAbility $ability): FakeDenied
    {
        try {
            FakeGuard::guard($ability);
        } catch (FakeDenied $denied) {
            return $denied;
        }

        $this->fail('The guard did not deny ' . $ability->value);
    }
}
