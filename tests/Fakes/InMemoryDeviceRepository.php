<?php

namespace Tnt\Account\Tests\Fakes;

use Tnt\Account\Contracts\TwoFactor\DeviceRepositoryInterface;

class InMemoryDeviceRepository implements DeviceRepositoryInterface
{
    /**
     * @var array<int, array{user: int, token_hash: string, expires_at: int}>
     */
    public $rows = [];

    public function add(int $userId, string $tokenHash, int $expiresAt): void
    {
        $this->rows[] = [
            'user' => $userId,
            'token_hash' => $tokenHash,
            'expires_at' => $expiresAt,
        ];
    }

    public function exists(int $userId, string $tokenHash, int $now): bool
    {
        foreach ($this->rows as $row) {
            if (
                $row['user'] === $userId &&
                $row['token_hash'] === $tokenHash &&
                $row['expires_at'] > $now
            ) {
                return true;
            }
        }

        return false;
    }

    public function remove(int $userId, string $tokenHash): void
    {
        $this->rows = array_values(
            array_filter($this->rows, function (array $row) use (
                $userId,
                $tokenHash
            ) {
                return !(
                    $row['user'] === $userId &&
                    $row['token_hash'] === $tokenHash
                );
            })
        );
    }

    public function removeAllForUser(int $userId): void
    {
        $this->rows = array_values(
            array_filter($this->rows, function (array $row) use ($userId) {
                return $row['user'] !== $userId;
            })
        );
    }

    public function removeExpired(int $now): void
    {
        $this->rows = array_values(
            array_filter($this->rows, function (array $row) use ($now) {
                return $row['expires_at'] > $now;
            })
        );
    }
}
