<?php

namespace Tnt\Account\Events;

/**
 * Dispatched by setPassword() when the password of an existing user changes.
 * It fires before the user is saved.
 */
class PasswordChanged extends UserEvent
{
    //
}
