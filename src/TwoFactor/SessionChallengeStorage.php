<?php

namespace Tnt\Account\TwoFactor;

use Oak\Session\Facade\Session;
use Tnt\Account\Contracts\TwoFactor\ChallengeStorageInterface;

/**
 * Keeps the open challenge in the Oak session, next to the `user` key that
 * SessionUserStorage uses. Only set, get, has and save are used, which every
 * Oak version provides.
 */
class SessionChallengeStorage implements ChallengeStorageInterface
{
    /**
     * @var string
     */
    private $key = 'two_factor_challenge';

    /**
     * {@inheritdoc}
     */
    public function get(): ?Challenge
    {
        if (!Session::has($this->key)) {
            return null;
        }

        $data = Session::get($this->key);

        return is_array($data) ? Challenge::fromArray($data) : null;
    }

    /**
     * {@inheritdoc}
     */
    public function put(Challenge $challenge): void
    {
        Session::set($this->key, $challenge->toArray());
        Session::save();
    }

    /**
     * {@inheritdoc}
     */
    public function clear(): void
    {
        Session::set($this->key, null);
        Session::save();
    }
}
