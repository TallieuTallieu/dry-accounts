<?php

namespace Tnt\Account\Tests;

use Tnt\Account\Events\PasswordChanged;
use Tnt\Account\Tests\Fakes\FakeUser;

class PasswordChangedTest extends TestCase
{
    public function test_changing_the_password_of_an_existing_user_dispatches_password_changed(): void
    {
        $this->recordEvents([PasswordChanged::class]);
        $user = new FakeUser(7, 'jane@example.com');
        $user->password = password_hash('old', PASSWORD_BCRYPT);

        $user->setPassword('new');

        $this->assertSame(1, $this->dispatchCount(PasswordChanged::class));
        $this->assertSame($user, $this->dispatched[0][1]->getUser());
    }

    public function test_a_new_user_or_an_unchanged_hash_dispatches_nothing(): void
    {
        $this->recordEvents([PasswordChanged::class]);

        (new FakeUser(0, 'new@example.com'))->setPassword('secret');

        $user = new FakeUser(7, 'jane@example.com');
        $user->password = password_hash('old', PASSWORD_BCRYPT);
        $user->setPassword($user->password);

        $this->assertSame(0, $this->dispatchCount(PasswordChanged::class));
    }
}
