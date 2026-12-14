<?php

namespace Tnt\Account;

use Oak\Contracts\Config\RepositoryInterface;
use Oak\Contracts\Container\ContainerInterface;
use Oak\Migration\MigrationManager;
use Oak\Migration\Migrator;
use Oak\ServiceProvider;
use Tnt\Account\Contracts\AuthenticationInterface;
use Tnt\Account\Contracts\AuthorizationInterface;
use Tnt\Account\Contracts\UserFactoryInterface;
use Tnt\Account\Contracts\UserRepositoryInterface;
use Tnt\Account\Contracts\UserStorageInterface;
use Tnt\Account\Controller\AuthController;
use Tnt\Account\Model\User;
use Tnt\Account\Revisions\AlterUserTableAddRefreshToken;
use Tnt\Account\Revisions\AlterUserTableAddRole;
use Tnt\Account\Revisions\AlterUserTableAddTokenTimestamps;
use Tnt\Account\Revisions\CreateUserTable;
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
                AlterUserTableAddRole::class,
            ]);

            $app->get(MigrationManager::class)->addMigrator($migrator);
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
    }
}
