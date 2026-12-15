<?php

namespace Tnt\Account\Tests\Fakes;

use Tnt\Account\Contracts\Authorization\AbilityInterface;
use Tnt\Account\Contracts\User\UserInterface;

class FakeDenied extends \RuntimeException
{
    public function __construct(
        public readonly ?UserInterface $user,
        public readonly AbilityInterface $ability
    ) {
        parent::__construct('Denied ' . $ability->value);
    }
}
