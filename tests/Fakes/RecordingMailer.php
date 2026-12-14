<?php

namespace Tnt\Account\Tests\Fakes;

use Tnt\Account\Contracts\TwoFactorCodeMailerInterface;
use Tnt\Account\Contracts\User\TwoFactorInterface;

class RecordingMailer implements TwoFactorCodeMailerInterface
{
    /**
     * @var array<int, array{address: string|null, code: string}>
     */
    public $sent = [];

    /**
     * @var \Exception|null
     */
    public $failWith;

    public function send(TwoFactorInterface $user, string $code): void
    {
        if ($this->failWith !== null) {
            throw $this->failWith;
        }

        $this->sent[] = [
            'address' => $user->getTwoFactorEmail(),
            'code' => $code,
        ];
    }

    public function lastCode(): string
    {
        $last = end($this->sent);

        return $last === false ? '' : $last['code'];
    }
}
