<?php

namespace Tnt\Account\Tests\Fakes;

use Tnt\Account\Contracts\TwoFactor\ChallengeStorageInterface;
use Tnt\Account\TwoFactor\Challenge;

/**
 * Stands in for the session: keeps the array form, like the session does.
 */
class InMemoryChallengeStorage implements ChallengeStorageInterface
{
    /**
     * @var array<string, mixed>|null
     */
    public $data;

    public function get(): ?Challenge
    {
        return $this->data === null ? null : Challenge::fromArray($this->data);
    }

    public function put(Challenge $challenge): void
    {
        $this->data = $challenge->toArray();
    }

    public function clear(): void
    {
        $this->data = null;
    }
}
