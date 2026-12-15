<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\MariaDb1027Platform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Recreate the realm_signing_user view with SQL SECURITY INVOKER.
 *
 * With the default SQL SECURITY DEFINER the view runs with the rights of the
 * account that created it. After restoring a backup on another server that
 * account often does not exist, and every query on the view fails with
 * "1045 Access denied" (the "User accounts" page gives an internal error).
 * With INVOKER the view runs with the rights of the user querying it.
 */
final class Version20261215120000 extends AbstractMigration
{
    private const VIEW_QUERY = 'SELECT requester, realm, COUNT(sub) AS accounts, COUNT(revoked) AS closed_accounts,'
        . ' MIN(issued) AS first_issued, MAX(expires) AS last_valid'
        . ' FROM realm_signing_log GROUP BY requester, realm';

    public function getDescription(): string
    {
        return 'Recreate the realm_signing_user view with SQL SECURITY INVOKER';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof MariaDb1027Platform,
            "Migration can only be executed safely on '" . MariaDb1027Platform::class . "'.",
        );

        $this->addSql('CREATE OR REPLACE SQL SECURITY INVOKER VIEW realm_signing_user AS ' . self::VIEW_QUERY);
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof MariaDb1027Platform,
            "Migration can only be executed safely on '" . MariaDb1027Platform::class . "'.",
        );

        $this->addSql('CREATE OR REPLACE SQL SECURITY DEFINER VIEW realm_signing_user AS ' . self::VIEW_QUERY);
    }
}
