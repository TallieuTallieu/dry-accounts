<?php

namespace Tnt\Account\TwoFactor;

use Tnt\Account\Contracts\TwoFactor\DeviceCookieInterface;

/**
 * The "remember this device" cookie: HttpOnly, SameSite=Strict, and Secure
 * when the site runs on https.
 */
class DeviceCookie implements DeviceCookieInterface
{
    /**
     * @var string
     */
    private $path;

    /**
     * @var bool
     */
    private $secure;

    /**
     * @var string
     */
    private $name;

    /**
     * @param string $path Cookie path
     * @param bool $secure Always set the Secure flag, also when https is not detected
     * @param string $name Cookie name
     */
    public function __construct(
        string $path = '/',
        bool $secure = false,
        string $name = 'account_2fa_remember'
    ) {
        $this->path = $path;
        $this->secure = $secure;
        $this->name = $name;
    }

    /**
     * {@inheritdoc}
     */
    public function get(): ?string
    {
        $token = $_COOKIE[$this->name] ?? null;

        if (!is_string($token) || !preg_match('/^[0-9a-f]{64}$/', $token)) {
            return null;
        }

        return $token;
    }

    /**
     * {@inheritdoc}
     */
    public function set(string $token, int $expiresAt): void
    {
        $this->write($token, $expiresAt);
        $_COOKIE[$this->name] = $token;
    }

    /**
     * {@inheritdoc}
     */
    public function forget(): void
    {
        if (!isset($_COOKIE[$this->name])) {
            return;
        }

        $this->write('', 1);
        unset($_COOKIE[$this->name]);
    }

    /**
     * @param string $value
     * @param int $expiresAt
     * @return void
     */
    private function write(string $value, int $expiresAt): void
    {
        if (headers_sent()) {
            return;
        }

        setcookie($this->name, $value, [
            'expires' => $expiresAt,
            'path' => $this->path,
            'secure' => $this->secure || $this->isHttps(),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    }

    /**
     * @return bool
     */
    private function isHttps(): bool
    {
        $https = $_SERVER['HTTPS'] ?? '';

        if ($https !== '' && strtolower((string) $https) !== 'off') {
            return true;
        }

        // Only ever adds the Secure flag, so trusting the header is harmless.
        $forwardedProto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '';

        return strtolower((string) $forwardedProto) === 'https';
    }
}
