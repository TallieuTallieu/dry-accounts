<?php

namespace Tnt\Account\Tests\Fakes;

use Tnt\Account\Contracts\User\UserInterface;
use Tnt\Account\Contracts\UserStorageInterface;

class FakeUserStorage implements UserStorageInterface
{
    /**
     * @var UserInterface|null
     */
    public $user;

    public function store(UserInterface $user)
    {
        $this->user = $user;
    }

    public function retrieve(): ?UserInterface
    {
        return $this->user;
    }

    public function isValid(): bool
    {
        return $this->user !== null;
    }

    public function isEmpty(): bool
    {
        return $this->user === null;
    }

    public function clear()
    {
        $this->user = null;
    }
}
