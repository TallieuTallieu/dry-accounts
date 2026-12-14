<?php

namespace Tnt\Account\Tests\Fakes;

use Tnt\Account\Contracts\User\UserInterface;
use Tnt\Account\Contracts\UserFactoryInterface;

class FakeUserFactory implements UserFactoryInterface
{
    public function register(
        string $authIdentifier,
        string $password,
        array $data = []
    ): ?UserInterface {
        return null;
    }
}
