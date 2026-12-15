<?php

namespace Tnt\Account\Twig;

use Tnt\Account\Contracts\Authorization\AbilityInterface;
use Tnt\Account\Contracts\User\HasRoleInterface;
use Tnt\Account\Facade\Auth;
use Tnt\Account\Facade\Gate;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Twig functions for accounts; a project adds it to its own Twig environments.
 */
class AccountExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [new TwigFunction('can', [$this, 'can'])];
    }

    /**
     * Check whether the signed-in user may do something, as `Gate::can()` does.
     *
     * @param AbilityInterface|string $ability An ability, or its value: a value no granted ability has is false
     * @return bool
     */
    public function can(AbilityInterface|string $ability): bool
    {
        if (is_string($ability)) {
            $user = Auth::getUser();

            $ability =
                $user instanceof HasRoleInterface
                    ? array_find(
                        $user->abilities(),
                        fn(AbilityInterface $granted) => $granted->value ===
                            $ability
                    )
                    : null;

            if ($ability === null) {
                return false;
            }
        }

        return Gate::can($ability);
    }
}
