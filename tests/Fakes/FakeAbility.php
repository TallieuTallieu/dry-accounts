<?php

namespace Tnt\Account\Tests\Fakes;

use Tnt\Account\Contracts\Authorization\AbilityInterface;

enum FakeAbility: string implements AbilityInterface
{
    case OrdersPlace = 'orders.place';
    case OrdersEdit = 'orders.edit';
}
