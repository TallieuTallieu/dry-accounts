<?php
/**
 * Default body of the two factor code mail.
 *
 * Override it with accounts.two_factor.template (a dry template relative to
 * app/templates, receiving $code, $user, $email and $ttl_minutes).
 *
 * @var string $code
 * @var int $ttl_minutes
 */
$escape = function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}; ?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Verification code</title>
</head>
<body style="margin: 0; padding: 0; background-color: #ffffff;">
    <table cellpadding="0" cellspacing="0" width="100%" style="max-width: 560px; margin: 0 auto; font-family: sans-serif; color: #222222;">
        <tr>
            <td style="padding: 24px 16px 8px; font-size: 20px; font-weight: bold;">
                Verification code
            </td>
        </tr>
        <tr>
            <td style="padding: 8px 16px; font-size: 15px; line-height: 1.5;">
                Use this code to finish logging in:
            </td>
        </tr>
        <tr>
            <td style="padding: 8px 16px;">
                <div style="background-color: #f4f4f4; padding: 16px; text-align: center; font-family: monospace; font-size: 32px; font-weight: bold; letter-spacing: 8px;">
                    <?= $escape($code) ?>
                </div>
            </td>
        </tr>
        <tr>
            <td style="padding: 8px 16px 24px; font-size: 13px; line-height: 1.5; color: #555555;">
                This code is valid for <?= $escape(
                    $ttl_minutes
                ) ?> minutes. If you did not try to log in, you can ignore this email, but consider changing your password.
            </td>
        </tr>
    </table>
</body>
</html>
