<?php

namespace Tnt\Account\Contracts\User;

use Tnt\Account\Contracts\Authorization\AbilityInterface;
use Tnt\Account\Contracts\Authorization\RoleInterface;

interface HasRoleInterface
{
    /**
     * Get the user's role.
     *
     * @return RoleInterface|null The role, or null when none or an unknown value is stored
     */
    public function getRole(): ?RoleInterface;

    /**
     * Set the user's role.
     *
     * @param RoleInterface|null $role The role, or null to clear it
     * @return static The current instance for method chaining
     */
    public function setRole(?RoleInterface $role): static;

    /**
     * Get the abilities the user's role grants.
     *
     * @return array<int, AbilityInterface>
     */
    public function abilities(): array;

    /**
     * Check whether the user's role grants an ability, regardless of activation.
     *
     * @param AbilityInterface $ability The ability to check
     * @return bool True if the role grants it, false otherwise
     */
    public function can(AbilityInterface $ability): bool;

    /**
     * Get the role field name
     *
     * @return string
     */
    public static function getRoleField(): string;
}
