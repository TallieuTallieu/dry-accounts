<?php

namespace Tnt\Account\Contracts\TwoFactor;

/**
 * Counts the codes entered for a user's challenge. Counting must be atomic:
 * the session that holds the challenge is not locked, so parallel requests
 * all read the same attempt count there.
 */
interface AttemptCounterInterface
{
    /**
     * Start counting from zero for a new challenge.
     *
     * @param int $userId
     * @return void
     */
    public function reset(int $userId): void;

    /**
     * Count one attempt, unless $max attempts were counted already.
     *
     * @param int $userId
     * @param int $max
     * @return bool False when no attempt is left
     */
    public function consume(int $userId, int $max): bool;
}
