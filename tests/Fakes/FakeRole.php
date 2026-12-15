<?php

namespace Tnt\Account\Tests\Fakes;

use Tnt\Account\Contracts\Authorization\TwoFactorRoleInterface;

enum FakeRole: string implements TwoFactorRoleInterface
{
    case Cashier = 'cashier';
    case Admin = 'admin';

    /**
     * @return array<int, FakeAbility>
     */
    public function abilities(): array
    {
        return match ($this) {
            self::Cashier => [FakeAbility::OrdersPlace],
            self::Admin => FakeAbility::cases(),
        };
    }

    public function requiresTwoFactor(): bool
    {
        return $this !== self::Cashier;
    }
}
