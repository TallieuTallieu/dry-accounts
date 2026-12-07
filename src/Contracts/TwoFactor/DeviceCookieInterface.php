<?php

namespace Tnt\Account\Contracts\TwoFactor;

/**
 * Carries the raw "remember this device" token in the browser.
 */
interface DeviceCookieInterface
{
    /**
     * @return string|null The raw token, or null when the browser sent none
     */
    public function get(): ?string;

    /**
     * @param string $token The raw token
     * @param int $expiresAt Unix timestamp
     * @return void
     */
    public function set(string $token, int $expiresAt): void;

    /**
     * @return void
     */
    public function forget(): void;
}
