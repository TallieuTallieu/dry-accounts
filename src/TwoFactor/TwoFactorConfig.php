<?php

namespace Tnt\Account\TwoFactor;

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
     * @var string
     */
    private $channel;

    /**
     * @var string
     */
    private $mailer;

    /**
     * @var string|null
     */
    private $template;

    /**
     * @var string
     */
    private $subject;

    /**
     * @param bool $enabled Turn two factor authentication on
     * @param int $codeTtl Seconds a code stays valid
     * @param int $maxAttempts Wrong codes before the challenge ends
     * @param int $cooldown Minimum seconds between two code mails for one user
     * @param int $rememberDays Days a remembered device skips the challenge, 0 turns it off
     * @param string $channel The dry email channel hid for the code mail
     * @param string $mailer Class implementing TwoFactorCodeMailerInterface
     * @param string|null $template A dry template (relative to app/templates) for the mail body, null for the package default
     * @param string $subject Mail subject, {code} is replaced by the code
     */
    public function __construct(
        bool $enabled = false,
        int $codeTtl = 600,
        int $maxAttempts = 5,
        int $cooldown = 60,
        int $rememberDays = 30,
        string $channel = 'account-2fa-code',
        string $mailer = EmailCodeMailer::class,
        ?string $template = null,
        string $subject = 'Your verification code: {code}'
    ) {
        $this->enabled = $enabled;
        $this->codeTtl = max(1, $codeTtl);
        $this->maxAttempts = max(1, $maxAttempts);
        $this->cooldown = max(0, $cooldown);
        $this->rememberDays = max(0, $rememberDays);
        $this->channel = $channel;
        $this->mailer = $mailer;
        $this->template = $template === '' ? null : $template;
        $this->subject = $subject;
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
            (string) ($config['channel'] ?? $defaults->channel),
            (string) ($config['mailer'] ?? $defaults->mailer),
            isset($config['template']) ? (string) $config['template'] : null,
            (string) ($config['subject'] ?? $defaults->subject)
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
     * @return string
     */
    public function getChannel(): string
    {
        return $this->channel;
    }

    /**
     * @return string
     */
    public function getMailer(): string
    {
        return $this->mailer;
    }

    /**
     * @return string|null
     */
    public function getTemplate(): ?string
    {
        return $this->template;
    }

    /**
     * @param string $code
     * @return string
     */
    public function getSubject(string $code): string
    {
        return strtr($this->subject, ['{code}' => $code]);
    }
}
