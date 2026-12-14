<?php

namespace Tnt\Account\Tests;

use Tnt\Account\Events\PasswordChanged;
use Tnt\Account\Tests\Fakes\FakeUser;
use Tnt\Account\Tests\Fakes\FakeUserWithoutTwoFactor;

class LegacyHashPasswordChangedTest extends TestCase
{
    public function test_the_legacy_hash_path_dispatches_password_changed(): void
    {
        $this->setAccountsConfig(['use_legacy_hash' => true]);
        $this->recordEvents([PasswordChanged::class]);

        $user = new FakeUser(7, 'jane@example.com');
        $user->password = md5('old' . 'salt');
        $user->password_salt = 'salt';

        $user->setPassword('new');

        $this->assertSame(md5('new' . $user->password_salt), $user->password);
        $this->assertSame(1, $this->dispatchCount(PasswordChanged::class));
    }

    public function test_a_new_user_on_the_legacy_hash_path_dispatches_nothing(): void
    {
        $this->setAccountsConfig(['use_legacy_hash' => true]);
        $this->recordEvents([PasswordChanged::class]);

        (new FakeUser(0, 'new@example.com'))->setPassword('secret');

        $this->assertSame(0, $this->dispatchCount(PasswordChanged::class));
    }

    public function test_a_model_without_two_factor_dispatches_it_too(): void
    {
        $this->recordEvents([PasswordChanged::class]);

        $user = new FakeUserWithoutTwoFactor(7, 'jane@example.com');
        $user->password = password_hash('old', PASSWORD_BCRYPT);

        $user->setPassword('new');

        $this->assertSame(1, $this->dispatchCount(PasswordChanged::class));
    }
}
