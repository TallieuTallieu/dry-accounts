<?php

namespace Tnt\Account;

use Oak\Contracts\Config\RepositoryInterface;
use Oak\Contracts\Container\ContainerInterface;
use Oak\Dispatcher\Facade\Dispatcher;
use Oak\Migration\MigrationManager;
use Oak\Migration\Migrator;
use Oak\ServiceProvider;
use Tnt\Account\Contracts\AuthenticationInterface;
use Tnt\Account\Contracts\AuthorizationInterface;
use Tnt\Account\Contracts\TwoFactor\ChallengeStorageInterface;
use Tnt\Account\Contracts\TwoFactor\DeviceCookieInterface;
use Tnt\Account\Contracts\TwoFactor\AttemptCounterInterface;
use Tnt\Account\Contracts\TwoFactor\DeviceRepositoryInterface;
use Tnt\Account\Contracts\TwoFactorAuthenticationInterface;
use Tnt\Account\Contracts\TwoFactorCodeMailerInterface;
use Tnt\Account\Contracts\UserFactoryInterface;
use Tnt\Account\Contracts\UserRepositoryInterface;
use Tnt\Account\Contracts\UserStorageInterface;
use Tnt\Account\Controller\AuthController;
use Tnt\Account\Events\PasswordChanged;
use Tnt\Account\Model\User;
use Tnt\Account\Revisions\AddTwoFactorAuthentication;
use Tnt\Account\Revisions\AlterUserTableAddRefreshToken;
use Tnt\Account\Revisions\AlterUserTableAddRole;
use Tnt\Account\Revisions\AlterUserTableAddTokenTimestamps;
use Tnt\Account\Revisions\CreateUserTable;
use Tnt\Account\TwoFactor\DeviceCookie;
use Tnt\Account\TwoFactor\AttemptCounter;
use Tnt\Account\TwoFactor\DeviceRepository;
use Tnt\Account\TwoFactor\SessionChallengeStorage;
use Tnt\Account\TwoFactor\TwoFactorConfig;
use Tnt\Account\TwoFactor\UnconfiguredCodeMailer;
use Tnt\ExternalApi\Facade\Api;

class AccountServiceProvider extends ServiceProvider
{
    public function boot(ContainerInterface $app)
    {
        Api::get('1', 'authenticate', AuthController::class, 'authenticate');
        Api::get('1', 'authorize', AuthController::class, 'authorize');
        Api::post('1', 'refresh-token', AuthController::class, 'refreshToken');

        if ($app->isRunningInConsole()) {
            $migrator = $app->getWith(Migrator::class, [
                'name' => 'account',
            ]);

            $migrator->setRevisions([
                CreateUserTable::class,
                AlterUserTableAddRefreshToken::class,
                AlterUserTableAddTokenTimestamps::class,
                AddTwoFactorAuthentication::class,
                AlterUserTableAddRole::class,
            ]);

            $app->get(MigrationManager::class)->addMigrator($migrator);
        }

        // A new password must be confirmed with a code on every device again.
        if ($app->get(TwoFactorConfig::class)->isEnabled()) {
            Dispatcher::addListener(PasswordChanged::class, function (
                PasswordChanged $event
            ) use ($app) {
                $app->get(
                    TwoFactorAuthenticationInterface::class
                )->forgetAllDevices($event->getUser());
            });
        }
    }

    public function register(ContainerInterface $app)
    {
        $config = $app->get(RepositoryInterface::class);

        $model = $config->get('accounts.model', User::class);

        $app->set(
            UserStorageInterface::class,
            $config->get('accounts.storage', SessionUserStorage::class)
        );

        $factory = $config->get('accounts.factory', UserFactory::class);
        $app->set(UserFactoryInterface::class, $factory);
        $app->whenAsksGive($factory, 'model', $model);

        $repositoryClass = $config->get(
            'accounts.repository',
            UserRepository::class
        );
        $app->set(UserRepositoryInterface::class, function ($app) use (
            $repositoryClass,
            $model
        ) {
            $repository = $app->get($repositoryClass);
            $repository->setModel($model);
            return $repository;
        });

        $auth_class = $config->get(
            'accounts.auth_class',
            Authentication::class
        );

        $app->set(AuthenticationInterface::class, $auth_class);
        $app->set(AuthorizationInterface::class, Authorization::class);

        $this->registerTwoFactor($app, $config);
    }

    /**
     * Bind the two factor authentication service and its collaborators.
     *
     * @param ContainerInterface $app
     * @param RepositoryInterface $config
     * @return void
     */
    private function registerTwoFactor(
        ContainerInterface $app,
        RepositoryInterface $config
    ): void {
        $twoFactorConfig = TwoFactorConfig::fromArray(
            (array) $config->get('accounts.two_factor', [])
        );

        $app->instance(TwoFactorConfig::class, $twoFactorConfig);
        // A project with two factor off needs no mailer. The two factor
        // service is still built on every request, so it gets a stand-in that
        // is never asked to send.
        $app->set(TwoFactorCodeMailerInterface::class, function (
            ContainerInterface $app
        ) use ($twoFactorConfig) {
            if (
                !$twoFactorConfig->isEnabled() &&
                !$twoFactorConfig->hasMailer()
            ) {
                return new UnconfiguredCodeMailer();
            }

            return $app->get($twoFactorConfig->getMailer());
        });
        $app->set(
            ChallengeStorageInterface::class,
            SessionChallengeStorage::class
        );
        $app->set(DeviceRepositoryInterface::class, DeviceRepository::class);
        $app->set(AttemptCounterInterface::class, AttemptCounter::class);
        $app->set(DeviceCookieInterface::class, function () use ($config) {
            return new DeviceCookie(
                (string) $config->get('cookie.path', '/'),
                (bool) $config->get('cookie.secure', false)
            );
        });
        $app->set(
            TwoFactorAuthenticationInterface::class,
            TwoFactorAuthentication::class
        );
    }
}
