<?php

namespace Tnt\Account\Contracts\Authorization;

/**
 * Something an account may do, checked through `Gate::can()`. A project's
 * string-backed enum implements it: `enum Ability: string implements AbilityInterface`.
 */
interface AbilityInterface extends \BackedEnum {}
