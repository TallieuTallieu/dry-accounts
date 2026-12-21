<?php

namespace Tnt\Account\TwoFactor;

use Tnt\Account\Contracts\TwoFactorCodeMailerInterface;

/**
 * The accounts.two_factor configuration, with defaults.
 */
final class TwoFactorConfig
{
    /**
     * @var bool
     */
    private $enabled;

    /**
     * @var int
     */
    private $codeTtl;

    /**
     * @var int
     */
    private $maxAttempts;

    /**
     * @var int
     */
    private $cooldown;

    /**
     * @var int
     */
    private $rememberDays;

    /**
     * @var string|null
     */
    private $mailer;

    /**
     * @param bool $enabled Turn two factor authentication on
     * @param int $codeTtl Seconds a code stays valid
     * @param int $maxAttempts Wrong codes before the challenge ends
     * @param int $cooldown Minimum seconds between two code mails for one user
     * @param int $rememberDays Days a remembered device skips the challenge, 0 turns it off
     * @param string|null $mailer The project's class implementing TwoFactorCodeMailerInterface, required when enabled
     */
    public function __construct(
        bool $enabled = false,
        int $codeTtl = 600,
        int $maxAttempts = 5,
        int $cooldown = 60,
        int $rememberDays = 30,
        ?string $mailer = null
    ) {
        $this->enabled = $enabled;
        $this->codeTtl = max(1, $codeTtl);
        $this->maxAttempts = max(1, $maxAttempts);
        $this->cooldown = max(0, $cooldown);
        $this->rememberDays = max(0, $rememberDays);
        $this->mailer = $mailer === '' ? null : $mailer;
    }

    /**
     * Build the configuration from the accounts.two_factor array.
     *
     * @param array<string, mixed> $config
     * @return self
     */
    public static function fromArray(array $config): self
    {
        $defaults = new self();

        return new self(
            (bool) ($config['enabled'] ?? $defaults->enabled),
            (int) ($config['code_ttl'] ?? $defaults->codeTtl),
            (int) ($config['max_attempts'] ?? $defaults->maxAttempts),
            (int) ($config['cooldown'] ?? $defaults->cooldown),
            (int) ($config['remember_days'] ?? $defaults->rememberDays),
            isset($config['mailer']) ? (string) $config['mailer'] : null
        );
    }

    /**
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * @return int
     */
    public function getCodeTtl(): int
    {
        return $this->codeTtl;
    }

    /**
     * @return int
     */
    public function getMaxAttempts(): int
    {
        return $this->maxAttempts;
    }

    /**
     * @return int
     */
    public function getCooldown(): int
    {
        return $this->cooldown;
    }

    /**
     * @return int
     */
    public function getRememberDays(): int
    {
        return $this->rememberDays;
    }

    /**
     * @return bool
     */
    public function isRememberDeviceEnabled(): bool
    {
        return $this->rememberDays > 0;
    }

    /**
     * @return bool Whether accounts.two_factor.mailer is set
     */
    public function hasMailer(): bool
    {
        return $this->mailer !== null;
    }

    /**
     * The project's code mailer. The package ships none: like password reset
     * and activation mails, the project sends the code its own way.
     *
     * @return string
     * @throws \LogicException When accounts.two_factor.mailer is not set
     */
    public function getMailer(): string
    {
        if ($this->mailer === null) {
            throw new \LogicException(
                'Set accounts.two_factor.mailer to a class implementing ' .
                    TwoFactorCodeMailerInterface::class
            );
        }

        return $this->mailer;
    }
}
