<?php

namespace Tnt\Account\Traits\User;

use Oak\Config\Facade\Config;
use Tnt\Account\Contracts\Authorization\AbilityInterface;
use Tnt\Account\Contracts\Authorization\RoleInterface;

/**
 * Trait providing default implementation for HasRoleInterface.
 */
trait HasRoleTrait
{
    /**
     * Get the user's role, from the enum `accounts.roles` names.
     *
     * @return RoleInterface|null The role, or null when none or an unknown value is stored
     * @throws \LogicException When `accounts.roles` does not name a RoleInterface enum
     */
    public function getRole(): ?RoleInterface
    {
        $roles = Config::get('accounts.roles');

        if (!is_string($roles) || !is_a($roles, RoleInterface::class, true)) {
            throw new \LogicException(
                'accounts.roles must name an enum implementing ' .
                    RoleInterface::class
            );
        }

        $value = $this->{static::getRoleField()};

        if ($value === null || $value === '') {
            return null;
        }

        return $roles::tryFrom($value);
    }

    /**
     * Set the user's role.
     *
     * @param RoleInterface|null $role The role, or null to clear it
     * @return static The current instance for method chaining
     */
    public function setRole(?RoleInterface $role): static
    {
        $this->{static::getRoleField()} = $role?->value;

        return $this;
    }

    /**
     * Get the abilities the user's role grants.
     *
     * @return array<int, AbilityInterface>
     */
    public function abilities(): array
    {
        return $this->getRole()?->abilities() ?? [];
    }

    /**
     * Check whether the user's role grants an ability, regardless of activation.
     *
     * @param AbilityInterface $ability The ability to check
     * @return bool True if the role grants it, false otherwise
     */
    public function can(AbilityInterface $ability): bool
    {
        return in_array($ability, $this->abilities(), true);
    }

    /**
     * Get the role field name
     *
     * @return string
     */
    public static function getRoleField(): string
    {
        return 'role';
    }
}
