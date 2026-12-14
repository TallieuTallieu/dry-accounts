<?php

namespace Tnt\Account\Contracts;

use Tnt\Account\Contracts\User\TwoFactorInterface;

/**
 * Delivers a two factor verification code to a user.
 */
interface TwoFactorCodeMailerInterface
{
    /**
     * Deliver the code right away.
     *
     * @param TwoFactorInterface $user
     * @param string $code The plain six digit code
     * @return void
     * @throws \Exception When the code could not be delivered
     */
    public function send(TwoFactorInterface $user, string $code): void;
}
