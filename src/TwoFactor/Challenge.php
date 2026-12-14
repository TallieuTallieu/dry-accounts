<?php

namespace Tnt\Account\TwoFactor;

/**
 * An open two factor challenge: who is waiting, the hash of the code that
 * was mailed, when it expires and how many wrong codes were entered.
 */
final class Challenge
{
    /**
     * @var int
     */
    private $userId;

    /**
     * @var string
     */
    private $codeHash;

    /**
     * @var int
     */
    private $expiresAt;

    /**
     * @var int
     */
    private $attempts;

    /**
     * @param int $userId
     * @param string $codeHash SHA-256 hash of the code
     * @param int $expiresAt Unix timestamp
     * @param int $attempts Wrong codes entered so far
     */
    public function __construct(
        int $userId,
        string $codeHash,
        int $expiresAt,
        int $attempts = 0
    ) {
        $this->userId = $userId;
        $this->codeHash = $codeHash;
        $this->expiresAt = $expiresAt;
        $this->attempts = $attempts;
    }

    /**
     * Rebuild a challenge from its array form.
     *
     * @param array<string, mixed> $data
     * @return self|null Null when the data is incomplete
     */
    public static function fromArray(array $data): ?self
    {
        foreach (['user', 'code_hash', 'expires_at', 'attempts'] as $key) {
            if (!isset($data[$key])) {
                return null;
            }
        }

        return new self(
            (int) $data['user'],
            (string) $data['code_hash'],
            (int) $data['expires_at'],
            (int) $data['attempts']
        );
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        return [
            'user' => $this->userId,
            'code_hash' => $this->codeHash,
            'expires_at' => $this->expiresAt,
            'attempts' => $this->attempts,
        ];
    }

    /**
     * @return int
     */
    public function getUserId(): int
    {
        return $this->userId;
    }

    /**
     * @return string
     */
    public function getCodeHash(): string
    {
        return $this->codeHash;
    }

    /**
     * @return int
     */
    public function getExpiresAt(): int
    {
        return $this->expiresAt;
    }

    /**
     * @return int
     */
    public function getAttempts(): int
    {
        return $this->attempts;
    }

    /**
     * @param int $now Unix timestamp
     * @return bool
     */
    public function isExpired(int $now): bool
    {
        return $now >= $this->expiresAt;
    }

    /**
     * @return self A copy with one more wrong attempt
     */
    public function withFailedAttempt(): self
    {
        return new self(
            $this->userId,
            $this->codeHash,
            $this->expiresAt,
            $this->attempts + 1
        );
    }
}
