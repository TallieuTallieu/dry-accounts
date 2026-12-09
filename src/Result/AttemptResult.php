<?php

namespace Tnt\Account\Result;

/**
 * Outcomes of Authentication::attempt().
 *
 * String constants rather than an enum so the class works on PHP 7.4.
 */
final class AttemptResult
{
    /** Unknown identifier, wrong password, or not activated when that was required. */
    const Failed = 'failed';

    /** The user is fully logged in. */
    const Authenticated = 'authenticated';

    /** The password was right and a code was mailed; call verifyTwoFactor() next. */
    const TwoFactorRequired = 'two_factor_required';

    /** The password was right, but a code was mailed less than the cooldown ago. */
    const TwoFactorThrottled = 'two_factor_throttled';

    private function __construct()
    {
    }
}
