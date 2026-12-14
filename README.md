# DRY Accounts

Account system for DRY applications

#### Installation

```ssh
composer require tallieutallieu/dry-accounts

php oak migration migrate -m account
```

##### Config options

All keys live under `accounts.`.

| Name                      | Type                        | Default                |
| ------------------------- | --------------------------- | ---------------------- |
| model                     | dry\orm\Model               | Tnt\Account\Model\User |
| storage                   | UserStorageInterface        | SessionUserStorage     |
| factory                   | UserFactoryInterface        | UserFactory            |
| repository                | UserRepositoryInterface     | UserRepository         |
| auth_class                | AuthenticationInterface     | Authentication         |
| use_legacy_hash           | bool                        | false                  |
| reset_token_ttl           | int (seconds)               | 3600 (1 hour)          |
| activation_token_ttl      | int (seconds)               | 604800 (7 days)        |
| jwt_secret                | string (min. 32 bytes)      | —                      |
| token_expiry_time         | int (seconds)               | 3600                   |
| refresh_token_expiry_time | int (seconds)               | 7200                   |
| roles                     | class-string<RoleInterface> | —                      |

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

The account migrator's fourth revision adds a nullable `role` column. A project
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
