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