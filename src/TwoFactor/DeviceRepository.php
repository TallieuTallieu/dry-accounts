<?php

namespace Tnt\Account\TwoFactor;

use dry\db\Connection;
use Tnt\Account\Contracts\TwoFactor\DeviceRepositoryInterface;

/**
 * Stores "remember this device" token hashes in account_two_factor_device.
 */
class DeviceRepository implements DeviceRepositoryInterface
{
    /**
     * {@inheritdoc}
     */
    public function add(int $userId, string $tokenHash, int $expiresAt): void
    {
        Connection::get()->insert_query(
            'INSERT INTO `account_two_factor_device` (`user`, `token_hash`, `expires_at`) VALUES (?, ?, ?)',
            $userId,
            $tokenHash,
            $expiresAt
        );
    }

    /**
     * {@inheritdoc}
     */
    public function exists(int $userId, string $tokenHash, int $now): bool
    {
        $rows = Connection::get()->select_query(
            'SELECT `id` FROM `account_two_factor_device` WHERE `user` = ? AND `token_hash` = ? AND `expires_at` > ? LIMIT 1',
            $userId,
            $tokenHash,
            $now
        );

        return $rows->count() > 0;
    }

    /**
     * {@inheritdoc}
     */
    public function remove(int $userId, string $tokenHash): void
    {
        Connection::get()->delete_query(
            'DELETE FROM `account_two_factor_device` WHERE `user` = ? AND `token_hash` = ?',
            $userId,
            $tokenHash
        );
    }

    /**
     * {@inheritdoc}
     */
    public function removeAllForUser(int $userId): void
    {
        Connection::get()->delete_query(
            'DELETE FROM `account_two_factor_device` WHERE `user` = ?',
            $userId
        );
    }

    /**
     * {@inheritdoc}
     */
    public function removeExpired(int $now): void
    {
        Connection::get()->delete_query(
            'DELETE FROM `account_two_factor_device` WHERE `expires_at` <= ?',
            $now
        );
    }
}
