# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

dry-accounts is an account/authentication system library for DRY framework applications. It provides user registration, authentication, password reset, and session management functionality.

## Development Commands

All commands run through Docker via Make:

```bash
make docker          # Start the Docker container
make docker-exec     # Shell into the container
make phpstan         # Run PHPStan static analysis (level 6)
vendor/bin/pest      # Run the tests
```

## Architecture

### Core Components

**Authentication Flow:**

- `Authentication` - Main authentication service handling login, logout, registration, and password reset
- `AuthController` - REST API controller for JWT-based authentication (authenticate, authorize, refresh-token endpoints)
- `Auth` (Facade) - Static facade for accessing authentication methods

**User System:**

- `UserInterface` - Combines `AuthenticatableInterface`, `ActivatableInterface`, `ResetableInterface`, and `RefreshableInterface`
- `User` (Model) - Default user model extending dry ORM with traits for each capability
- `UserRepository` - Data access layer for user queries (by credentials, identifier, tokens)
- `UserFactory` - Creates new user instances during registration
- `SessionUserStorage` - Stores authenticated user in PHP session
- `Support\Token` - Generates reset and activation tokens (`random_bytes`, never `uniqid()`)

**Two factor authentication (opt in, off by default):**

- `TwoFactorAuthentication` (behind `Contracts\TwoFactorAuthenticationInterface`, facade `Facade\TwoFactor`): email code challenge, verification, cooldown and remembered devices. It only manages the challenge; `Authentication::attempt()` / `verifyTwoFactor()` log the user in
- `TwoFactor\*`: `TwoFactorConfig`, `Challenge`, `SessionChallengeStorage`, `DeviceRepository`, `DeviceCookie`, `EmailCodeMailer` (mails with `Email::send_now()`)
- `Result\AttemptResult` / `Result\TwoFactorResult`: string constants returned by `attempt()` and `verifyTwoFactor()`
- `attempt()`, `verifyTwoFactor()`, `resendTwoFactor()`, `isTwoFactorPending()` and `cancelTwoFactor()` live on `Authentication` and the `Auth` facade docblock, not on `AuthenticationInterface` (a new interface method would be a major release)
- `authenticate()` / `authenticateActivated()` delegate to `attempt()` and fail closed: false while a code is pending
- `SessionUserStorage::store()` rotates the Oak session id before storing the user, when the session was started and headers are not sent yet

The files under `TwoFactor/`, `Result/`, `Contracts/TwoFactor*`, `Contracts/User/TwoFactorInterface.php`, `Traits/User/TwoFactorTrait.php`, `Facade/TwoFactor.php`, `Events/PasswordChanged.php` and `templates/two-factor-code.php` are shared byte for byte with the 2.x line (`old-dry`, PHP 7.4). Keep them PHP 7.4 compatible and change them on both lines together.

**Traits (composable user capabilities):**

- `AuthenticatableTrait` - Password hashing/verification, auth identifier field
- `ActivatableTrait` - Account activation with temp tokens
- `ResetableTrait` - Password reset token handling
- `RefreshableTrait` - JWT refresh token storage
- `TwoFactorTrait`: per user switch (`two_factor_disabled`), code address and mail cooldown (`two_factor_last_sent`); goes with `Contracts\User\TwoFactorInterface`, which is deliberately not part of `UserInterface`

Reset and activation tokens record when they were minted (`reset_token_created` / `temp_token_created`) and expire after their TTL. Check with `isResetTokenValid()` / `isTempTokenValid()` or look up via `UserRepository::withValidResetToken()` / `withValidTempToken()`.

Custom column names are set by overriding the static `get*Field()` getters. The `$*Field` properties the docblocks mention cannot be overridden (PHP fatal error, see sc-11467).

### Service Provider Registration

`AccountServiceProvider` registers all services with the Oak container and exposes configuration:

- `accounts.model` - User model class (default: `Tnt\Account\Model\User`)
- `accounts.storage` - User storage implementation
- `accounts.factory` - User factory implementation
- `accounts.repository` - User repository implementation
- `accounts.auth_class` - Authentication implementation
- `accounts.use_legacy_hash` - Enable legacy MD5+salt password verification
- `accounts.reset_token_ttl` - Reset token lifetime in seconds (default: 3600)
- `accounts.activation_token_ttl` - Activation token lifetime in seconds (default: 604800)
- `accounts.jwt_secret` - JWT signing secret, minimum 32 bytes
- `accounts.token_expiry_time` / `accounts.refresh_token_expiry_time` - JWT lifetimes in seconds (defaults: 3600 / 7200)
- `accounts.two_factor`: two factor authentication, read by `TwoFactorConfig`: `enabled` (false), `code_ttl` (600), `max_attempts` (5), `cooldown` (60), `remember_days` (30, 0 turns remember device off), `channel` (`account-2fa-code`), `mailer` (`TwoFactor\EmailCodeMailer`), `template` (null) and `subject` (`Your verification code: {code}`)

While `accounts.two_factor.enabled` is true, the provider listens to `PasswordChanged` and revokes all remembered devices of that user.

### Events

Events dispatched via Oak Dispatcher: `Authenticated` (after the second step when it applies), `Logout`, `Created`, `Activated`, `ResetPassword`, `ResendActivated`, `PasswordChanged` (from `setPassword()` when an existing user's password changes, before the save)

### Database Migrations

Run with: `php oak migration migrate -m account` (the migrator is named `account`, singular)

Tables: `account_user` with fields dynamically created based on which interfaces the model implements, and `account_two_factor_device` (remembered devices, from `AddTwoFactorAuthentication`).

## Tests

`vendor/bin/pest` runs the PHPUnit style tests in `tests/` (no database, session or dry bootstrap; fakes in `tests/Fakes`). dry-ci runs Pest whenever `tests/` exists.
