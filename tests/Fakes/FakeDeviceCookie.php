<?php

namespace Tnt\Account\Tests\Fakes;

use Tnt\Account\Contracts\TwoFactor\DeviceCookieInterface;

class FakeDeviceCookie implements DeviceCookieInterface
{
    /**
     * @var string|null
     */
    public $token;

    /**
     * @var int|null
     */
    public $expiresAt;

    public function get(): ?string
    {
        return $this->token;
    }

    public function set(string $token, int $expiresAt): void
    {
        $this->token = $token;
        $this->expiresAt = $expiresAt;
    }

    public function forget(): void
    {
        $this->token = null;
        $this->expiresAt = null;
    }
}
