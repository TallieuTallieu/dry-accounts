<?php

namespace Tnt\Account\Tests;

use Tnt\Account\Support\Token;
use Tnt\Account\Tests\Fakes\PlainUser;

class SecurityFixesTest extends TestCase
{
    public function test_a_long_passphrase_starting_with_a_dollar_sign_is_hashed(): void
    {
        $passphrase = '$' . str_repeat('correct horse battery staple ', 3);
        $user = new PlainUser();

        $user->setPassword($passphrase);

        $this->assertNotSame($passphrase, $user->password);
        $this->assertTrue(password_verify($passphrase, $user->password));
    }

    public function test_a_password_hash_is_kept_as_it_is(): void
    {
        $hash = password_hash('secret', PASSWORD_BCRYPT);
        $user = new PlainUser();

        $user->setPassword($hash);

        $this->assertSame($hash, $user->password);
    }

    public function test_a_plain_password_is_hashed_with_bcrypt(): void
    {
        $user = new PlainUser();

        $user->setPassword('secret');

        $this->assertSame('2y', password_get_info($user->password)['algo']);
    }

    public function test_tokens_are_64_random_hex_characters(): void
    {
        $first = Token::generate();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first);
        $this->assertNotSame($first, Token::generate());
    }

    public function test_set_reset_token_generates_a_token_and_records_when(): void
    {
        $user = new PlainUser();
        $before = time();

        $user->setResetToken();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $user->getResetToken());
        $this->assertGreaterThanOrEqual($before, $user->getResetTokenCreated());
        $this->assertTrue($user->isResetTokenValid());
    }

    public function test_set_reset_token_null_clears_the_token(): void
    {
        $user = new PlainUser();
        $user->setResetToken();

        $user->setResetToken(null);

        $this->assertNull($user->getResetToken());
        $this->assertNull($user->getResetTokenCreated());
        $this->assertFalse($user->isResetTokenValid());
    }

    public function test_clear_reset_token_clears_the_timestamp_too(): void
    {
        $user = new PlainUser();
        $user->setResetToken();

        $user->clearResetToken();

        $this->assertNull($user->reset_token);
        $this->assertNull($user->reset_token_created);
    }

    public function test_a_reset_token_expires_after_the_ttl(): void
    {
        $user = new PlainUser();
        $user->setResetToken('token');

        $user->reset_token_created = time() - 3599;
        $this->assertTrue($user->isResetTokenValid());

        $user->reset_token_created = time() - 3600;
        $this->assertFalse($user->isResetTokenValid());
    }

    public function test_the_reset_token_ttl_is_configurable(): void
    {
        $this->setAccountsConfig(['reset_token_ttl' => 60]);
        $user = new PlainUser();
        $user->setResetToken('token');
        $user->reset_token_created = time() - 61;

        $this->assertSame(60, PlainUser::getResetTokenTtl());
        $this->assertFalse($user->isResetTokenValid());
    }

    public function test_a_reset_token_without_a_timestamp_counts_as_expired(): void
    {
        $user = new PlainUser();
        $user->reset_token = 'minted-before-the-migration';

        $this->assertFalse($user->isResetTokenValid());
    }

    public function test_prep_activate_generates_a_token_and_records_when(): void
    {
        $user = new PlainUser();

        $user->prepActivate();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $user->getTempToken());
        $this->assertNotNull($user->getTempTokenCreated());
        $this->assertFalse((bool) $user->isActivated());
        $this->assertTrue($user->isTempTokenValid());
    }

    public function test_an_activation_token_expires_after_seven_days_by_default(): void
    {
        $user = new PlainUser();
        $user->prepActivate();

        $user->temp_token_created = time() - 604799;
        $this->assertTrue($user->isTempTokenValid());

        $user->temp_token_created = time() - 604800;
        $this->assertFalse($user->isTempTokenValid());
    }

    public function test_the_activation_token_ttl_is_configurable(): void
    {
        $this->setAccountsConfig(['activation_token_ttl' => 3600]);

        $this->assertSame(3600, PlainUser::getActivationTokenTtl());
    }

    public function test_an_activation_token_without_a_timestamp_counts_as_expired(): void
    {
        $user = new PlainUser();
        $user->temp_token = 'activate_minted_before_the_migration';

        $this->assertFalse($user->isTempTokenValid());
    }

    public function test_activate_clears_the_token_and_its_timestamp(): void
    {
        $user = new PlainUser();
        $user->prepActivate();

        $user->activate(false);

        $this->assertTrue((bool) $user->is_activated);
        $this->assertNull($user->temp_token);
        $this->assertNull($user->temp_token_created);
    }
}
