<?php

namespace Tnt\Account\Tests\Fakes;

use Tnt\Account\Contracts\Authorization\RoleInterface;

enum FakeRole: string implements RoleInterface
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
}
