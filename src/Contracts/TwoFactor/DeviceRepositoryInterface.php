<?php

namespace Tnt\Account\Contracts\TwoFactor;

/**
 * Stores the hashes of "remember this device" tokens.
 */
interface DeviceRepositoryInterface
{
    /**
     * @param int $userId
     * @param string $tokenHash SHA-256 hash of the token
     * @param int $expiresAt Unix timestamp
     * @return void
     */
    public function add(int $userId, string $tokenHash, int $expiresAt): void;

    /**
     * @param int $userId
     * @param string $tokenHash SHA-256 hash of the token
     * @param int $now Unix timestamp
     * @return bool True when a matching token exists that expires after $now
     */
    public function exists(int $userId, string $tokenHash, int $now): bool;

    /**
     * @param int $userId
     * @param string $tokenHash SHA-256 hash of the token
     * @return void
     */
    public function remove(int $userId, string $tokenHash): void;

    /**
     * @param int $userId
     * @return void
     */
    public function removeAllForUser(int $userId): void;

    /**
     * @param int $now Unix timestamp
     * @return void
     */
    public function removeExpired(int $now): void;
}
