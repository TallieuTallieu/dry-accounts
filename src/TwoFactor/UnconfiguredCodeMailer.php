<?php

namespace Tnt\Account\TwoFactor;

use Tnt\Account\Contracts\TwoFactorCodeMailerInterface;
use Tnt\Account\Contracts\User\TwoFactorInterface;

/**
 * Stands in for the project's code mailer while two factor is off and none is
 * configured. The two factor service is built on every request, also when it
 * is off, so it needs a mailer to be constructed; this one is never asked to
 * send, because no code is sent while two factor is off.
 */
class UnconfiguredCodeMailer implements TwoFactorCodeMailerInterface
{
    /**
     * @param TwoFactorInterface $user
     * @param string $code
     * @return void
     * @throws \LogicException Always: there is no mailer to send with
     */
    public function send(TwoFactorInterface $user, string $code): void
    {
        throw new \LogicException(
            'Set accounts.two_factor.mailer to a class implementing ' .
                TwoFactorCodeMailerInterface::class
        );
    }
}
