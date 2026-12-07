<?php

namespace Tnt\Account\Contracts\TwoFactor;

use Tnt\Account\TwoFactor\Challenge;

/**
 * Keeps the open two factor challenge of the current visitor.
 */
interface ChallengeStorageInterface
{
    /**
     * @return Challenge|null
     */
    public function get(): ?Challenge;

    /**
     * @param Challenge $challenge
     * @return void
     */
    public function put(Challenge $challenge): void;

    /**
     * @return void
     */
    public function clear(): void;
}
