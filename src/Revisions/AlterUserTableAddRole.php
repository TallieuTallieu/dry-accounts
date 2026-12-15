<?php

namespace Tnt\Account\Revisions;

use dry\db\Connection;
use Oak\Contracts\Migration\RevisionInterface;
use Tnt\Dbi\QueryBuilder;
use Tnt\Dbi\TableBuilder;

class AlterUserTableAddRole implements RevisionInterface
{
    /**
     * @var QueryBuilder
     */
    private $queryBuilder;

    /**
     * AlterUserTableAddRole constructor.
     * @param QueryBuilder $queryBuilder
     */
    public function __construct(QueryBuilder $queryBuilder)
    {
        $this->queryBuilder = $queryBuilder;
    }

    /**
     * Add the role column to the user table.
     *
     * @return void
     */
    public function up(): void
    {
        $this->queryBuilder
            ->table('account_user')
            ->alter(function (TableBuilder $table) {
                $table->addColumn('role', 'varchar')->length(32)->null();
            });

        $this->queryBuilder->build();

        Connection::get()->query($this->queryBuilder->getQuery());
    }

    /**
     * Remove the role column from the user table.
     *
     * @return void
     */
    public function down(): void
    {
        $this->queryBuilder
            ->table('account_user')
            ->alter(function (TableBuilder $table) {
                $table->dropColumn('role');
            });

        $this->queryBuilder->build();

        Connection::get()->query($this->queryBuilder->getQuery());
    }

    /**
     * @return string
     */
    public function describeUp(): string
    {
        return 'Alter account_user table add role';
    }

    /**
     * @return string
     */
    public function describeDown(): string
    {
        return 'Alter account_user table drop role';
    }
}
