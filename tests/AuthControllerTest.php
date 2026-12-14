<?php

namespace Tnt\Account\Tests;

use Oak\Contracts\Config\RepositoryInterface;
use Tnt\Account\Authentication;
use Tnt\Account\Controller\AuthController;
use Tnt\Account\Tests\Fakes\FakeApiRequest;
use Tnt\Account\Tests\Fakes\FakeDeviceCookie;
use Tnt\Account\Tests\Fakes\FakeUser;
use Tnt\Account\Tests\Fakes\FakeUserFactory;
use Tnt\Account\Tests\Fakes\FakeUserRepository;
use Tnt\Account\Tests\Fakes\FakeUserStorage;
use Tnt\Account\Tests\Fakes\InMemoryChallengeStorage;
use Tnt\Account\Tests\Fakes\InMemoryAttemptCounter;
use Tnt\Account\Tests\Fakes\InMemoryDeviceRepository;
use Tnt\Account\Tests\Fakes\RecordingMailer;
use Tnt\Account\TwoFactor\TwoFactorConfig;
use Tnt\Account\TwoFactorAuthentication;
use Tnt\ExternalApi\Exception\ApiException;

class AuthControllerTest extends TestCase
{
    /**
     * @var FakeUserRepository
     */
    private $users;

    /**
     * @var FakeUserStorage
     */
    private $storage;

    /**
     * @var RecordingMailer
     */
    private $mailer;

    /**
     * @var InMemoryChallengeStorage
     */
    private $challenges;

    /**
     * @var FakeUser
     */
    private $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setAccountsConfig([
            'jwt_secret' => str_repeat('s', 32),
        ]);

        $this->users = new FakeUserRepository();
        $this->storage = new FakeUserStorage();
        $this->mailer = new RecordingMailer();
        $this->challenges = new InMemoryChallengeStorage();

        $this->user = new FakeUser(7, 'jane@example.com');
        $this->users->add($this->user, 'secret');
    }

    private function controller(bool $twoFactorEnabled): AuthController
    {
        $twoFactor = new TwoFactorAuthentication(
            TwoFactorConfig::fromArray(['enabled' => $twoFactorEnabled]),
            $this->mailer,
            $this->challenges,
            new InMemoryDeviceRepository(),
            new FakeDeviceCookie(),
            $this->users,
            new InMemoryAttemptCounter()
        );

        return new AuthController(
            $this->users,
            new Authentication(
                $this->storage,
                $this->users,
                new FakeUserFactory(),
                $twoFactor
            ),
            $this->container->get(RepositoryInterface::class),
            $twoFactor
        );
    }

    private function errorCode(callable $call): ?string
    {
        try {
            $call();
        } catch (ApiException $exception) {
            return $exception->code;
        }

        return null;
    }

    public function test_without_two_factor_the_api_hands_out_a_token(): void
    {
        $token = $this->controller(false)->authenticate(
            new FakeApiRequest('jane@example.com', 'secret')
        );

        $this->assertNotSame('', $token['access_token']);
        $this->assertSame(1, $this->user->saves);
    }

    public function test_the_api_answers_two_factor_required_and_mails_nothing(): void
    {
        $code = $this->errorCode(function () {
            $this->controller(true)->authenticate(
                new FakeApiRequest('jane@example.com', 'secret')
            );
        });

        $this->assertSame('two_factor_required', $code);
        $this->assertSame([], $this->mailer->sent);
        $this->assertNull($this->challenges->data);
        $this->assertNull($this->storage->user);
        $this->assertNull($this->user->getRefreshToken());
    }

    public function test_wrong_credentials_still_answer_auth_failed(): void
    {
        $code = $this->errorCode(function () {
            $this->controller(true)->authenticate(
                new FakeApiRequest('jane@example.com', 'wrong')
            );
        });

        $this->assertSame('auth_failed', $code);
        $this->assertSame([], $this->mailer->sent);
    }

    public function test_a_user_who_switched_two_factor_off_gets_a_token(): void
    {
        $this->user->setTwoFactorDisabled(true);

        $token = $this->controller(true)->authenticate(
            new FakeApiRequest('jane@example.com', 'secret')
        );

        $this->assertNotSame('', $token['access_token']);
        $this->assertSame([], $this->mailer->sent);
    }
}
