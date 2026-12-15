# DRY Accounts

Account system for DRY applications

#### Installation

```ssh
composer require tallieutallieu/dry-accounts

php oak migration migrate -m account
```

##### Config options

All keys live under `accounts.`.

| Name                      | Type                          | Default                |
| ------------------------- | ----------------------------- | ---------------------- |
| model                     | dry\orm\Model                 | Tnt\Account\Model\User |
| storage                   | UserStorageInterface          | SessionUserStorage     |
| factory                   | UserFactoryInterface          | UserFactory            |
| repository                | UserRepositoryInterface       | UserRepository         |
| auth_class                | AuthenticationInterface       | Authentication         |
| use_legacy_hash           | bool                          | false                  |
| reset_token_ttl           | int (seconds)                 | 3600 (1 hour)          |
| activation_token_ttl      | int (seconds)                 | 604800 (7 days)        |
| jwt_secret                | string (min. 32 bytes)        | —                      |
| token_expiry_time         | int (seconds)                 | 3600                   |
| refresh_token_expiry_time | int (seconds)                 | 7200                   |
| roles                     | `class-string<RoleInterface>` | —                      |
| two_factor                | array                         | see below              |

##### Reset and activation tokens

Both tokens are minted with `random_bytes(32)` and stamped with the time they
were created (`reset_token_created` / `temp_token_created`). Check a token's age
before acting on it:

```php
// on the model
$user->isResetTokenValid();
$user->isTempTokenValid();

// or look the user up by a token that has not expired
$userRepository->withValidResetToken($token);
$userRepository->withValidTempToken($token);
```

Tokens minted before these columns existed have no recorded age and are treated
as expired, so outstanding links from before the migration stop working.

##### Roles and abilities

Roles and abilities live in code; only an account's one role is stored. Check
an ability, never the role.

Declare both as string-backed enums. The role enum maps each role to its
abilities:

```php
enum Ability: string implements AbilityInterface
{
    case OrdersPlace = 'orders.place';
}

enum Role: string implements RoleInterface
{
    case Cashier = 'cashier';

    public function abilities(): array
    {
        return match ($this) {
            self::Cashier => [Ability::OrdersPlace],
        };
    }
}
```

Name the role enum in `accounts.roles` and opt the model in. Narrow
`getRole()` for PHPStan with `@method`:

```php
/**
 * @method Role|null getRole()
 */
class AccountUser extends User implements HasRoleInterface
{
    use HasRoleTrait;
}
```

The account migrator's fifth revision adds a nullable `role` column. A project
that already stores roles in a column of its own overrides `getRoleField()` to
return it and leaves `role` unused. An empty or unknown value is no role, and
grants nothing.

`$user->can($ability)` asks the role only. `Gate::can($ability)` asks for the
signed-in user, who must also be activated:

```php
\Tnt\Account\Facade\Gate::can(Ability::OrdersPlace);
```

A controller guards an action with the `RequiresAbility` trait. It returns the
signed-in, activated user whose role grants the ability, and otherwise calls the
project's `denyAbility()` with that user or `null`, so a visitor can be sent to
sign in and a user without the ability elsewhere:

```php
class PortalController
{
    /** @use RequiresAbility<AccountUser> */
    use RequiresAbility;

    public static function orders(Request $request): void
    {
        $staff = static::requireAbility(Ability::OrdersPlace);
    }

    protected static function denyAbility(
        ?UserInterface $user,
        AbilityInterface $ability
    ): never {
        Response::redirect($user === null ? 'login/' : '/', 302);
        exit();
    }
}
```

Templates ask the same question through `Tnt\Account\Twig\AccountExtension`,
which a project adds to each Twig environment it builds
(`$twig->addExtension(new AccountExtension())`). `can()` takes an ability or its
value; a value that matches none of the user's abilities, a typo included, is
false:

```twig
{% if can('orders.place') %}…{% endif %}
```

##### Two factor authentication

5.1.0 adds an optional second login step by email, with the same rules as the dry admin:

- a six digit code from `random_int()`, mailed right away;
- only a SHA-256 hash of the code is kept in the session, compared with `hash_equals()`;
- the code expires after 10 minutes and 5 wrong codes end the challenge;
- at most one code mail per user per 60 seconds, across sessions and browsers;
- optionally "remember this device" for 30 days, with a random token in an HttpOnly, SameSite=Strict cookie (Secure on https) and only its hash in the database.

It is off by default. A project that upgrades without turning it on keeps logging in as before.

###### Config

Add a `two_factor` array to `config/accounts.php`:

```php
<?php

return [
    'model' => \app\model\User::class,

    'two_factor' => [
        'enabled' => true,
        'mailer' => \app\mail\TwoFactorCodeMailer::class,
    ],
];
```

| Key           | Default                     | Meaning                                                                                     |
| ------------- | --------------------------- | ------------------------------------------------------------------------------------------- |
| enabled       | false                       | Turn two factor authentication on                                                           |
| mailer        | none, required when enabled | Your class implementing `TwoFactorCodeMailerInterface`, see [The code mail](#the-code-mail) |
| code_ttl      | 600                         | Seconds a code stays valid                                                                  |
| max_attempts  | 5                           | Wrong codes before the challenge ends                                                       |
| cooldown      | 60                          | Minimum seconds between two code mails for one user                                         |
| remember_days | 30                          | Days a remembered device skips the code, 0 turns remember device off                        |

The remember device cookie uses the Oak `cookie.path` (default `/`) and gets the Secure flag on https or when `cookie.secure` is true.

###### Who has to pass the second step

A user gets the second step when all of these hold:

1. `two_factor.enabled` is true;
2. the user model implements `Tnt\Account\Contracts\User\TwoFactorInterface` (the package `Model\User` does, so models that extend it do too);
3. that user's `two_factor_disabled` column is 0;
4. the user's role, when its enum implements `Tnt\Account\Contracts\Authorization\TwoFactorRoleInterface`, returns true from `requiresTwoFactor()`.

The fourth rule only switches the second step off: a user without a role, or with a role enum that does not implement the interface, keeps the first three. To spare customers the code while staff get it:

```php
enum Role: string implements TwoFactorRoleInterface
{
    case Customer = 'customer';
    case Admin = 'admin';

    // abilities() as usual

    public function requiresTwoFactor(): bool
    {
        return $this !== self::Customer;
    }
}
```

A custom model opts in with the interface and the trait. `TwoFactorInterface` is not part of `UserInterface`, so a model without it keeps working and never gets the second step:

```php
use Tnt\Account\Contracts\User\TwoFactorInterface;
use Tnt\Account\Traits\User\TwoFactorTrait;

class Member extends Model implements UserInterface, TwoFactorInterface
{
    use ActivatableTrait,
        AuthenticatableTrait,
        RefreshableTrait,
        ResetableTrait,
        TwoFactorTrait;
}
```

The code goes to the auth identifier. Override `getTwoFactorEmail()` to use another address.

###### Migration

```ssh
php oak migration migrate -m account
```

This adds:

- `two_factor_disabled` (tinyint, default 0) and `two_factor_last_sent` (int, null) on `account_user`, only when the configured model implements `TwoFactorInterface`;
- the table `account_two_factor_device` (id, user, token_hash, expires_at);
- the table `account_two_factor_attempt` (user, attempts), which counts the codes entered for the open challenge.

Run it as part of the deploy. Two factor authentication needs it; while it is off, nothing reads or writes the new columns or the tables.

###### Login flow

`Auth::attempt()` checks the password and either logs the user in or mails a code. It returns a constant of `Tnt\Account\Result\AttemptResult`:

| Result                              | Meaning                                                                           |
| ----------------------------------- | --------------------------------------------------------------------------------- |
| `AttemptResult::Failed`             | Unknown user, wrong password, or not activated when that was required             |
| `AttemptResult::Authenticated`      | Logged in (no second step for this user, or a remembered device)                  |
| `AttemptResult::TwoFactorRequired`  | A code was mailed: show the code form                                             |
| `AttemptResult::TwoFactorThrottled` | A code was mailed less than `cooldown` seconds ago: ask the user to wait a minute |

`Auth::verifyTwoFactor($code, $remember)` finishes the second step. It returns a constant of `Tnt\Account\Result\TwoFactorResult`:

| Result                             | Meaning                                                                   |
| ---------------------------------- | ------------------------------------------------------------------------- |
| `TwoFactorResult::Verified`        | Logged in. With `$remember` the device skips the code for `remember_days` |
| `TwoFactorResult::Invalid`         | Wrong code, the user can try again                                        |
| `TwoFactorResult::Expired`         | The code expired, back to the login form                                  |
| `TwoFactorResult::TooManyAttempts` | Too many wrong codes, back to the login form                              |
| `TwoFactorResult::NoChallenge`     | No code was asked for in this session, back to the login form             |

The `Authenticated` event fires when the user is fully logged in, so after the code when the second step applies.

`Auth::resendTwoFactor()` mails a new code (it returns `TwoFactorRequired`, `TwoFactorThrottled` or `NoChallenge`), `Auth::isTwoFactorPending()` tells whether a code is waiting to be entered and `Auth::cancelTwoFactor()` drops it. When the mail cannot be sent, `attempt()` and `resendTwoFactor()` throw `Tnt\Account\TwoFactor\TwoFactorMailException` and no challenge is opened.

These methods live on the `Authentication` class, not on `AuthenticationInterface`, so a custom `auth_class` keeps working without them. To use them with your own class, extend `Authentication`.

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

**`authenticate()` and `authenticateActivated()` fail closed.** They run `attempt()` and return true only when the user is fully logged in. When the second step applies they mail the code, leave the user logged out and return false. A project that turns two factor authentication on without adding the code form therefore cannot log those users in; it never skips the second step. Code that calls `Auth::authenticate()` right after a reset or activation link gets the same treatment.

###### Switching it off per user

The `two_factor_disabled` column is the per user switch. Expose it in your admin manager like any boolean field. With a model that extends the package model, keep the field in `$special_fields` so the admin reads it as a boolean:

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
BooleanEdit::create('two_factor_disabled')->set_label('Two factor authentication off'),

// Or as a toggle in the index
InlineBooleanEdit::create('two_factor_disabled')->set_header('2FA off'),
```

In code, use `$user->setTwoFactorDisabled(true)` and `$user->isTwoFactorDisabled()`.

###### Remembered devices

- `Auth::logout()` revokes the remembered device of the current browser only.
- Changing the password of an existing user revokes all of that user's remembered devices. `setPassword()` dispatches `Tnt\Account\Events\PasswordChanged` (before the user is saved) and the package listens to it while two factor authentication is enabled. A password reset through `setPassword()` is covered too.
- `Tnt\Account\Facade\TwoFactor::forgetAllDevices($user)` revokes them from your own code, for example from an admin action.

###### The code mail

The package sends no mail itself, just like password reset and activation, which only dispatch events. Your project supplies the mailer, so the code mail goes out through the project's usual templates and transport. Set its class in `two_factor.mailer`. While two factor authentication is enabled and no mailer is set, building the two factor service throws a `LogicException`. With two factor off, no mailer is needed.

The mailer implements `Tnt\Account\Contracts\TwoFactorCodeMailerInterface` and throws `Tnt\Account\TwoFactor\TwoFactorMailException` when the mail cannot be sent. No challenge opens then, and `attempt()` or `resendTwoFactor()` throws it on. Other exceptions from the mailer are wrapped in a `TwoFactorMailException`.

```php
<?php

namespace app\mail;

use Tnt\Account\Contracts\TwoFactorCodeMailerInterface;
use Tnt\Account\Contracts\User\TwoFactorInterface;
use Tnt\Account\TwoFactor\TwoFactorMailException;

class TwoFactorCodeMailer implements TwoFactorCodeMailerInterface
{
    public function send(TwoFactorInterface $user, string $code): void
    {
        $address = $user->getTwoFactorEmail();

        if ($address === null || $address === '') {
            throw new TwoFactorMailException('No address for the code mail.');
        }

        // Some transports (SES) print output while sending.
        ob_start();

        try {
            // Your project's own mail code, to $address only.
            $sent = \app\util\Mail::sendTo(
                $address,
                "Your verification code: $code",
                'emails/two-factor-code.twig',
                ['code' => $code]
            );
        } finally {
            ob_end_clean();
        }

        if (!$sent) {
            throw new TwoFactorMailException('The code mail was not sent.');
        }
    }
}
```

- **Mail the code to `getTwoFactorEmail()` only.** Never copy it to channel recipients or a BCC: whoever receives it can log in. dry's `Email::send_now()` does both: it sends a copy to every channel recipient and, outside development, a BCC to junk@tnt.be.
- **Print nothing.** The login request still has to send its redirect, the new session id and the remember device cookie. Output before the headers breaks all three. Buffer the send, as above, because some transports (such as dry's SES transport) print progress lines.
- A code only works in the browser session that asked for it.

The whole service can be replaced by binding your own `Tnt\Account\Contracts\TwoFactorAuthenticationInterface` in the container.

###### JWT API

The API has no second step. `GET authenticate` answers with the error `two_factor_required` (instead of `auth_failed`) when the credentials are right but the user has to pass the second step, and mails no code.

###### Session id

When a user is fully logged in, `SessionUserStorage` moves the Oak session to a new id (`Session::regenerate()`) before it stores the user, and destroys the old entry. An id that was known before the login (session fixation) is worthless after it. This applies with and without two factor authentication. The data in the session, such as a cart, carries over.

The id is left alone when:

- the Oak session was never started in this request (an API request, for example), so a login never starts a session;
- the response headers are already sent, because the browser would keep the old id and lose the login;
- the session cannot mint or send an id (no `SessionIdentifierInterface` or `CookieInterface`).

Other requests that are still running with the old id lose their session. dry's own native session (`\dry\Session`, which holds the CSRF token) is not rotated; call `\dry\Session::regenerate()` yourself if you need that. A custom `accounts.storage` does not rotate anything.

#### Basic example usage

##### Usage

```php
<?php

namespace controller;

class authentication
{
    public static function login(Request $request)
    {
        $login_form = new Form($request);

        $login_form->add_email('email', ['required' => true]);
        $login_form->add_password('password', ['required' => true]);

        $auth_failed = false;
        $is_logged_in = \Tnt\Account\Facade\Auth::isAuthenticated();

        if ($login_form->validate()) {
            if (
                \Tnt\Account\Facade\Auth::authenticate(
                    $login_form->get('email'),
                    $login_form->get('password')
                )
            ) {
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

        $register_form = new Form($request);

        $register_failed = false;

        $register_form->add_email('email', [
            'required' => true,
            'extra_validation' => function ($value, &$errors) use (
                &$register_failed,
                $app
            ) {
                if (
                    $app
                        ->get(AuthenticationInterface::class)
                        ->getActivatedUser($value)
                ) {
                    $errors[] = 'user_already_activated';
                    $register_failed = true;
                }
            },
        ]);

        $register_form->add_password('password', ['required' => true]);

        if ($register_form->validate()) {
            $user = $app
                ->get(AuthenticationInterface::class)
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
