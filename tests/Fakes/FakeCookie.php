<?php

namespace Tnt\Account\Tests\Fakes;

use Oak\Contracts\Cookie\CookieInterface;

/**
 * Records the cookies Oak's session writes instead of sending headers.
 */
class FakeCookie implements CookieInterface
{
    /**
     * @var array<string, mixed>
     */
    public $values = [];

    public function set(string $name, $value, int $expire = 0)
    {
        $this->values[$name] = $value;
    }

    public function get(string $name)
    {
        return $this->values[$name] ?? null;
    }

    public function has(string $name): bool
    {
        return isset($this->values[$name]);
    }

    public function delete(string $name): void
    {
        unset($this->values[$name]);
    }
}
