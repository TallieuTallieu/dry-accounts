# DRY Accounts
Account system for DRY applications

#### Installation
```ssh
composer require tallieutallieu/dry-accounts

php oak migration migrate -m account
```

The migrator is named `account` (singular). `-m accounts` matches nothing and runs no revisions.

##### Config options
All keys live in `config/accounts.php`.

Name                 | Type                          | Default
-------------------- | ------------------------------|--------------------------
model                | dry\orm\Model                 | Tnt\Account\Model\User
storage              | UserStorageInterface          | SessionUserStorage
factory              | UserFactoryInterface          | UserFactory
repository           | UserRepositoryInterface       | UserRepository
auth_class           | AuthenticationInterface       | Authentication
use_legacy_hash      | bool                          | false
reset_token_ttl      | int (seconds)                 | 3600 (one hour)
activation_token_ttl | int (seconds)                 | 604800 (seven days)
two_factor           | array                         | see [Two factor authentication](#two-factor-authentication)

#### Upgrading to 2.2: security fixes

2.2.0 backports three security fixes that 4.0.0 made on the dry3 line.

1. `setPassword()` no longer stores a password verbatim when it merely looks like a hash. It used to skip hashing for any string of 60 or more characters starting with `$`, so such a passphrase ended up in the database in plain text. It now hashes everything that `password_get_info()` does not recognise as a PHP password hash.
2. Reset and activation tokens come from `random_bytes(32)` (64 hex characters) instead of `uniqid()`, which was predictable. `setResetToken(null)` now clears the token, as documented, instead of minting one.
3. Reset and activation tokens expire. The traits record when a token was minted in `reset_token_created` and `temp_token_created`. The lifetime comes from `reset_token_ttl` and `activation_token_ttl`.

Run the migration as part of the deploy, right after `composer install`:

```ssh
php oak migration migrate -m account
```

It adds the two timestamp columns to `account_user` (each one only when the configured model implements `ResetableInterface` or `ActivatableInterface`). The new code writes these columns whenever it mints or clears a token, so saving a user fails until the migration has run.

**Outstanding links stop working.** A token minted before the migration has no recorded age, so the expiry checks below treat it as expired. Once your controllers use them, users who still have an unused reset or activation mail need a new one (for example through the resend activation flow).

Expiry is opt in for lookups. The existing lookups do not check the age, so switch your reset and activation controllers to the new methods:

```php
use Tnt\Account\Contracts\UserRepositoryInterface;

$users = $app->get(UserRepositoryInterface::class);

// Password reset link
$user = $users->withValidResetToken($request->get->string('token'));

// Activation link
$user = $users->withValidTempToken($request->get->string('token'));

// Or on a model you already loaded
$user->isResetTokenValid();
$user->isTempTokenValid();
```

These methods live on the traits and on the `UserRepository` class, not on the interfaces, so a custom model or repository keeps working without them. Call them on the concrete class (or check with `method_exists()`) when you use your own implementations.

After a successful reset, clear the token with `$user->clearResetToken()` so the link cannot be used twice.

#### Two factor authentication

2.2.0 adds an optional second login step by email, with the same rules as the dry admin:

* a six digit code from `random_int()`, mailed right away;
* only a SHA-256 hash of the code is kept in the session, compared with `hash_equals()`;
* the code expires after 10 minutes and 5 wrong codes end the challenge;
* at most one code mail per user per 60 seconds, across sessions and browsers;
* optionally "remember this device" for 30 days, with a random token in an HttpOnly, SameSite=Strict cookie (Secure on https) and only its hash in the database.

It is off by default. A project that upgrades without turning it on keeps logging in as before (the security fixes above still apply, including their migration).

##### Requirements

The code mail is sent with `\dry\email\Email::send_now()`. On old dry that method exists from commit `96ed8b9a` (2026-05-11) on. With an older dry the login fails with a `TwoFactorMailException` that says so.

##### Config

Add a `two_factor` array to `config/accounts.php`:

```php
<?php

return [
    'model' => \app\model\User::class,

    'two_factor' => [
        'enabled' => true,
    ],
];
```

Key           | Default                            | Meaning
------------- | ---------------------------------- | ------------------------------------------------------------
enabled       | false                              | Turn two factor authentication on
code_ttl      | 600                                | Seconds a code stays valid
max_attempts  | 5                                  | Wrong codes before the challenge ends
cooldown      | 60                                 | Minimum seconds between two code mails for one user
remember_days | 30                                 | Days a remembered device skips the code, 0 turns remember device off
channel       | account-2fa-code                   | dry email channel (hid) for the code mail
mailer        | Tnt\Account\TwoFactor\EmailCodeMailer | Class implementing `TwoFactorCodeMailerInterface`
template      | null                               | dry template for the mail body, relative to `app/templates`
subject       | Your verification code: {code}     | Mail subject, `{code}` is replaced by the code

The remember device cookie uses the Oak `cookie.path` (default `/`) and gets the Secure flag on https or when `cookie.secure` is true.

##### Who has to pass the second step

A user gets the second step when all of these hold:

1. `two_factor.enabled` is true;
2. the user model implements `Tnt\Account\Contracts\User\TwoFactorInterface` (the package `Model\User` does, so models that extend it do too);
3. that user's `two_factor_disabled` column is 0.

A custom model opts in with the interface and the trait:

```php
use Tnt\Account\Contracts\User\TwoFactorInterface;
use Tnt\Account\Traits\User\TwoFactorTrait;

class Member extends Model implements UserInterface, TwoFactorInterface
{
    use AuthenticatableTrait, ActivatableTrait, ResetableTrait, TwoFactorTrait;
}
```

The code goes to the auth identifier. Override `getTwoFactorEmail()` to use another address.

##### Migration

```ssh
php oak migration migrate -m account
```

Together with the token timestamps of the security fixes, this one run adds:

* `two_factor_disabled` (tinyint, default 0) and `two_factor_last_sent` (int, null) on `account_user`, only when the configured model implements `TwoFactorInterface`;
* the table `account_two_factor_device` (id, user, token_hash, expires_at).

##### Login flow

`Auth::attempt()` checks the password and either logs the user in or mails a code. It returns a constant of `Tnt\Account\Result\AttemptResult`:

Result                               | Meaning
------------------------------------ | ------------------------------------------------------------
`AttemptResult::Failed`              | Unknown user, wrong password, or not activated when that was required
`AttemptResult::Authenticated`       | Logged in (no second step for this user, or a remembered device)
`AttemptResult::TwoFactorRequired`   | A code was mailed: show the code form
`AttemptResult::TwoFactorThrottled`  | A code was mailed less than `cooldown` seconds ago: ask the user to wait a minute

`Auth::verifyTwoFactor($code, $remember)` finishes the second step. It returns a constant of `Tnt\Account\Result\TwoFactorResult`:

Result                              | Meaning
----------------------------------- | ------------------------------------------------------------
`TwoFactorResult::Verified`         | Logged in. With `$remember` the device skips the code for `remember_days`
`TwoFactorResult::Invalid`          | Wrong code, the user can try again
`TwoFactorResult::Expired`          | The code expired, back to the login form
`TwoFactorResult::TooManyAttempts`  | Too many wrong codes, back to the login form
`TwoFactorResult::NoChallenge`      | No code was asked for in this session, back to the login form

The `Authenticated` event fires when the user is fully logged in, so after the code when the second step applies.

`Auth::resendTwoFactor()` mails a new code (it returns `TwoFactorRequired`, `TwoFactorThrottled` or `NoChallenge`), `Auth::isTwoFactorPending()` tells whether a code is waiting to be entered and `Auth::cancelTwoFactor()` drops it. When the mail cannot be sent, `attempt()` and `resendTwoFactor()` throw `Tnt\Account\TwoFactor\TwoFactorMailException` and no challenge is opened.

A login and a code form in a dry controller:

```php
use Tnt\Account\Facade\Auth;
use Tnt\Account\Result\AttemptResult;
use Tnt\Account\Result\TwoFactorResult;

public static function login(Request $request)
{
    $form = new Form($request);
    $form->add_email('email', ['required' => true]);
    $form->add_password('password', ['required' => true]);

    if ($form->validate()) {
        $result = Auth::attempt($form->get('email'), $form->get('password'));

        if ($result === AttemptResult::Authenticated) {
            Response::redirect(url('portal::index'));
        }

        if ($result === AttemptResult::TwoFactorRequired) {
            Response::redirect(url('auth::two_factor'));
        }

        // Failed or TwoFactorThrottled: show an error on the form
    }

    // render the login form
}

public static function two_factor(Request $request)
{
    if (!Auth::isTwoFactorPending()) {
        Response::redirect(url('auth::login'));
    }

    $form = new Form($request);
    $form->add_text('code', ['required' => true, 'autocomplete' => 'one-time-code', 'inputmode' => 'numeric']);
    $form->add_checkbox('remember');

    if ($form->validate()) {
        $result = Auth::verifyTwoFactor($form->get('code'), (bool) $form->get('remember'));

        if ($result === TwoFactorResult::Verified) {
            Response::redirect(url('portal::index'));
        }

        if ($result !== TwoFactorResult::Invalid) {
            // Expired, TooManyAttempts or NoChallenge: start over
            Response::redirect(url('auth::login'));
        }

        // Invalid: show an error on the form
    }

    // render the code form
}
```

**`authenticate()` and `authenticateActivated()` fail closed.** They now run `attempt()` and return true only when the user is fully logged in. When the second step applies they mail the code, leave the user logged out and return false. A project that turns two factor authentication on without adding the code form therefore cannot log those users in; it never skips the second step. Code that calls `Auth::authenticate()` right after a reset or activation link gets the same treatment.

##### Switching it off per user

The `two_factor_disabled` column is the per user switch. Expose it in your admin manager like any boolean field. With a model that extends the package model, add the field to `$special_fields` so the admin reads it as a boolean:

```php
class User extends \Tnt\Account\Model\User
{
    public static $special_fields = [
        'is_activated' => Boolean::class,
        'two_factor_disabled' => Boolean::class,
    ];
}
```

```php
use dry\admin\component\BooleanEdit;
use dry\orm\component\InlineBooleanEdit;

// In the edit action
new BooleanEdit('two_factor_disabled', ['label' => 'Two factor authentication off']),

// Or as a toggle in the index
new InlineBooleanEdit('two_factor_disabled', ['header' => '2FA off']),
```

In code, use `$user->setTwoFactorDisabled(true)` and `$user->isTwoFactorDisabled()`.

##### Remembered devices

* `Auth::logout()` revokes the remembered device of the current browser only.
* Changing the password of an existing user revokes all of that user's remembered devices. `setPassword()` dispatches `Tnt\Account\Events\PasswordChanged` (before the user is saved) and the package listens to it while two factor authentication is enabled. A password reset through `setPassword()` is covered too.
* `Tnt\Account\Facade\TwoFactor::forgetAllDevices($user)` revokes them from your own code, for example from an admin action.

##### The code mail

The default mailer sends through dry's email module with `send_now()`, on the channel from `two_factor.channel`. The channel is created on first use with the same placeholder values the dry admin uses for its own code mail (sender "Drie CMS", no-reply@tnt.be). **Edit the channel in the admin to set your own sender.** The mail goes through the regular dispatcher, so the channel recipients and the BCC it adds in production get a copy like with every other mail. A code only works in the browser session that asked for it.

The code is in the subject and in a `One-Time-Code` header (the dispatcher passes custom headers with the Swift transport).

The package ships a plain default body. To use your own, point `two_factor.template` to a dry template in `app/templates`, the same kind of template you pass to `Mail::template()`. It receives `$code`, `$user`, `$email` and `$ttl_minutes`:

```php
'two_factor' => [
    'enabled' => true,
    'template' => 'emails/two-factor-code.tpl',
    'subject' => 'Je verificatiecode: {code}',
],
```

For full control, implement `Tnt\Account\Contracts\TwoFactorCodeMailerInterface` and set its class in `two_factor.mailer`. The whole service can be replaced by binding your own `Tnt\Account\Contracts\TwoFactorAuthenticationInterface` in the container.

##### JWT API

The API has no second step. `GET authenticate` answers with the error `two_factor_required` (instead of `auth_failed`) when the credentials are right but the user has to pass the second step, and mails no code.

##### Session id

The package does not rotate the session id after login. Oak 1 sessions cannot regenerate their id, and the session cookie is set by the project. If you want it, rotate the id in a listener on `Tnt\Account\Events\Authenticated`.

#### Basic example usage

##### Usage
```php
<?php

namespace controller;

class authentication
{
    public static function login(Request $request)
    {
        $login_form = new Form( $request);
        
        $login_form->add_email( 'email', [ 'required' => true ] );
        $login_form->add_password( 'password', [ 'required' => true ] );

        $auth_failed = false;
        $is_logged_in = \Tnt\Account\Facade\Auth::isAuthenticated();

        if( $login_form->validate() ) {

            if( \Tnt\Account\Facade\Auth::authenticate( $login_form->get( 'email' ), $login_form->get( 'password' ) ) ) {
                $is_logged_in = true;

            } else {
                $auth_failed = true;
            }
        }

        $tpl = new Template();
        $tpl->login_form = $login_form;
        $tpl->auth_failed = $auth_failed;
        $tpl->is_logged_in = $is_logged_in;
        $tpl->render('users/login.tpl');
    }
    
    public static function register(Request $request)
    {
        $app = Application::get();

        $register_form = new Form( $request);

        $register_failed = false;

        $register_form->add_email('email', [
            'required' => true,
            'extra_validation' => function( $value, &$errors ) use ( &$register_failed, $app )
            {
                if ($app->get(AuthenticationInterface::class)->getActivatedUser($value)) {

                    $errors[] = 'user_already_activated';
                    $register_failed = true;
                }
            }
        ]);

        $register_form->add_password( 'password', ['required' => true,] );

        if( $register_form->validate() ) {

            $user = $app->get(AuthenticationInterface::class)
                ->register(
                    $register_form->get('email'),
                    $register_form->get('password')
                );

            echo 'User registered ' . $user->email;
        }

        $tpl = new Template();
        $tpl->register_form = $register_form;
        $tpl->register_failed = $register_failed;
        $tpl->render('users/register.tpl');
    }

    public static function logout(Request $request)
    {
        \Tnt\Account\Facade\Auth::logout();

        Response::redirect('login/');
    }
}
```