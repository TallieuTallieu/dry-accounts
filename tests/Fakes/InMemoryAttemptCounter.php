<?php

namespace Tnt\Account\Tests\Fakes;

use Tnt\Account\Contracts\TwoFactor\AttemptCounterInterface;

class InMemoryAttemptCounter implements AttemptCounterInterface
{
    /**
     * @var array<int, int>
     */
    public $attempts = [];

    public function reset(int $userId): void
    {
        $this->attempts[$userId] = 0;
    }

    public function consume(int $userId, int $max): bool
    {
        if (
            !isset($this->attempts[$userId]) ||
            $this->attempts[$userId] >= $max
        ) {
            return false;
        }

        $this->attempts[$userId]++;

        return true;
    }
}
