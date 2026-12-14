<?php

namespace Tnt\Account\Tests\Fakes;

use Tnt\Account\Contracts\User\UserInterface;
use Tnt\Account\Contracts\UserRepositoryInterface;

class FakeUserRepository implements UserRepositoryInterface
{
    /**
     * @var array<int, array{0: UserInterface, 1: string}>
     */
    private $users = [];

    public function add(UserInterface $user, string $password): void
    {
        $this->users[$user->getIdentifier()] = [$user, $password];
    }

    public function withCredentials(
        string $authIdentifier,
        string $password
    ): ?UserInterface {
        foreach ($this->users as $entry) {
            if (
                $entry[0]->getAuthIdentifier() === $authIdentifier &&
                $entry[1] === $password
            ) {
                return $entry[0];
            }
        }

        return null;
    }

    public function withAuthIdentifier(string $authIdentifier): ?UserInterface
    {
        foreach ($this->users as $entry) {
            if ($entry[0]->getAuthIdentifier() === $authIdentifier) {
                return $entry[0];
            }
        }

        return null;
    }

    public function withIdentifier(int $id): ?UserInterface
    {
        return isset($this->users[$id]) ? $this->users[$id][0] : null;
    }

    public function withValidRefreshToken(string $refreshToken): ?UserInterface
    {
        return null;
    }

    public function withValidResetToken(string $token): ?UserInterface
    {
        foreach ($this->users as $entry) {
            if (
                $entry[0]->isResetTokenValid() &&
                $entry[0]->getResetToken() === $token
            ) {
                return $entry[0];
            }
        }

        return null;
    }

    public function withValidTempToken(string $token): ?UserInterface
    {
        foreach ($this->users as $entry) {
            if (
                $entry[0]->isTempTokenValid() &&
                $entry[0]->getTempToken() === $token
            ) {
                return $entry[0];
            }
        }

        return null;
    }

    public function getActivated(string $authIdentifier): ?UserInterface
    {
        $user = $this->withAuthIdentifier($authIdentifier);

        return $user && $user->isActivated() ? $user : null;
    }

    public function remove(int $id): void
    {
        unset($this->users[$id]);
    }
}
