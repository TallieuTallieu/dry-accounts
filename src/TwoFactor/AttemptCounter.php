<?php

namespace Tnt\Account\TwoFactor;

use dry\db\Connection;
use Tnt\Account\Contracts\TwoFactor\AttemptCounterInterface;

/**
 * Counts code attempts in account_two_factor_attempt, one row per user.
 */
class AttemptCounter implements AttemptCounterInterface
{
    /**
     * {@inheritdoc}
     */
    public function reset(int $userId): void
    {
        Connection::get()->db_query(
            'INSERT INTO `account_two_factor_attempt` (`user`, `attempts`) VALUES (?, 0) ON DUPLICATE KEY UPDATE `attempts` = 0',
            $userId
        );
    }

    /**
     * {@inheritdoc}
     */
    public function consume(int $userId, int $max): bool
    {
        // One statement, so MySQL's row lock makes the check and the count atomic.
        return Connection::get()->update_query(
            'UPDATE `account_two_factor_attempt` SET `attempts` = `attempts` + 1 WHERE `user` = ? AND `attempts` < ?',
            $userId,
            $max
        ) === 1;
    }
}
