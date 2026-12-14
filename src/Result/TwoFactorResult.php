<?php

namespace Tnt\Account\Result;

/**
 * Outcomes of Authentication::verifyTwoFactor() and TwoFactorAuthentication::verify().
 */
final class TwoFactorResult
{
    /** The code matched; the user is fully logged in. */
    const Verified = 'verified';

    /** The code did not match; the challenge stays open. */
    const Invalid = 'invalid';

    /** The code expired; the challenge is over, log in again. */
    const Expired = 'expired';

    /** Too many wrong codes; the challenge is over, log in again. */
    const TooManyAttempts = 'too_many_attempts';

    /** There is no challenge in this session. */
    const NoChallenge = 'no_challenge';

    private function __construct() {}
}
