<?php

/**
 * Not run: PHPStan analyses this as a project would use roles, so the generic
 * guard trait and the getRole() narrowing are checked.
 */

namespace Tnt\Account\Tests\PHPStan;

use Tnt\Account\Contracts\Authorization\AbilityInterface;
use Tnt\Account\Contracts\Authorization\RoleInterface;
use Tnt\Account\Contracts\User\HasRoleInterface;
use Tnt\Account\Contracts\User\UserInterface;
use Tnt\Account\Model\User;
use Tnt\Account\Traits\RequiresAbility;
use Tnt\Account\Traits\User\HasRoleTrait;

enum Ability: string implements AbilityInterface
{
    case OrdersPlace = 'orders.place';
    case OrdersEdit = 'orders.edit';
}

enum Role: string implements RoleInterface
{
    case Cashier = 'cashier';
    case Admin = 'admin';

    /**
     * @return array<int, Ability>
     */
    public function abilities(): array
    {
        return match ($this) {
            self::Cashier => [Ability::OrdersPlace],
            self::Admin => Ability::cases(),
        };
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }
}

/**
 * @method Role|null getRole()
 */
class StaffUser extends User implements HasRoleInterface
{
    use HasRoleTrait;

    public function roleLabel(): string
    {
        return $this->getRole()?->label() ?? '';
    }
}

class StaffController
{
    /** @use RequiresAbility<StaffUser> */
    use RequiresAbility;

    public static function edit(): StaffUser
    {
        return static::requireAbility(Ability::OrdersEdit);
    }

    protected static function denyAbility(
        ?UserInterface $user,
        AbilityInterface $ability
    ): never {
        throw new \RuntimeException('Denied ' . $ability->value);
    }
}
