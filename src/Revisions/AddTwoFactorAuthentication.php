<?php

namespace Tnt\Account\Revisions;

use dry\db\Connection;
use Oak\Contracts\Config\RepositoryInterface as Config;
use Oak\Contracts\Migration\RevisionInterface;
use Tnt\Account\Contracts\User\TwoFactorInterface;
use Tnt\Account\Model\User;
use Tnt\Dbi\QueryBuilder;
use Tnt\Dbi\TableBuilder;

/**
 * Two factor authentication: the per user switch and cooldown columns on
 * account_user (only when the configured model implements
 * TwoFactorInterface), the table of remembered devices and the table that
 * counts code attempts.
 */
class AddTwoFactorAuthentication implements RevisionInterface
{
    /**
     * @var Config
     */
    private $config;

    /**
     * AddTwoFactorAuthentication constructor.
     * @param Config $config
     */
    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    /**
     * Add the user columns and create the device and attempt tables.
     *
     * @return void
     */
    public function up(): void
    {
        $modelClass = $this->modelClass();

        if ($modelClass !== null) {
            $this->run(
                (new QueryBuilder())
                    ->table('account_user')
                    ->alter(function (TableBuilder $table) use ($modelClass) {
                        $table
                            ->addColumn(
                                $modelClass::getTwoFactorDisabledField(),
                                'tinyint'
                            )
                            ->length(1)
                            ->default(0);
                        $table
                            ->addColumn(
                                $modelClass::getTwoFactorLastSentField(),
                                'int'
                            )
                            ->length(11)
                            ->null();
                    })
            );
        }

        $this->run(
            (new QueryBuilder())
                ->table('account_two_factor_device')
                ->create(function (TableBuilder $table) {
                    $table->addColumn('id', 'int')->length(11)->primaryKey();
                    $table->addColumn('user', 'int')->length(11);
                    $table->addColumn('token_hash', 'varchar')->length(64);
                    $table->addColumn('expires_at', 'int')->length(11);
                    $table
                        ->addIndex(['user', 'token_hash'])
                        ->identifier('user_token_hash');
                    $table->addIndex('expires_at')->identifier('expires_at');
                })
        );

        $this->run(
            (new QueryBuilder())
                ->table('account_two_factor_attempt')
                ->create(function (TableBuilder $table) {
                    $table
                        ->addColumn('user', 'int')
                        ->length(11)
                        ->primaryKey(false);
                    $table
                        ->addColumn('attempts', 'int')
                        ->length(11)
                        ->default(0);
                })
        );
    }

    /**
     * Drop the attempt and device tables and the user columns.
     *
     * @return void
     */
    public function down(): void
    {
        $this->run(
            (new QueryBuilder())->table('account_two_factor_attempt')->drop()
        );
        $this->run(
            (new QueryBuilder())->table('account_two_factor_device')->drop()
        );

        $modelClass = $this->modelClass();

        if ($modelClass === null) {
            return;
        }

        $this->run(
            (new QueryBuilder())
                ->table('account_user')
                ->alter(function (TableBuilder $table) use ($modelClass) {
                    $table->dropColumn(
                        $modelClass::getTwoFactorDisabledField()
                    );
                    $table->dropColumn(
                        $modelClass::getTwoFactorLastSentField()
                    );
                })
        );
    }

    /**
     * @return string
     */
    public function describeUp(): string
    {
        return 'Add two factor authentication columns and the account_two_factor_device and account_two_factor_attempt tables';
    }

    /**
     * @return string
     */
    public function describeDown(): string
    {
        return 'Drop two factor authentication columns and the account_two_factor_device and account_two_factor_attempt tables';
    }

    /**
     * The configured model when it takes part in two factor authentication.
     *
     * @return class-string<TwoFactorInterface>|null
     */
    private function modelClass(): ?string
    {
        $modelClass = $this->config->get('accounts.model') ?? User::class;

        return is_string($modelClass) &&
            is_a($modelClass, TwoFactorInterface::class, true)
            ? $modelClass
            : null;
    }

    /**
     * Each statement gets its own builder: a built QueryBuilder keeps its query.
     *
     * @param QueryBuilder $queryBuilder
     * @return void
     */
    private function run(QueryBuilder $queryBuilder): void
    {
        $queryBuilder->build();

        Connection::get()->query($queryBuilder->getQuery());
    }
}
