<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\MariaDb1027Platform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Give the realm_signing_user view a unique id: realm, ':' and requester.
 *
 * A row in the view is one requester in one realm. The requester alone was
 * used as its id, so someone with accounts in two realms showed up twice with
 * the same realm, and revoking could pick the other realm. A realm name
 * contains no ':', so the id is unique.
 */
final class Version20261216120000 extends AbstractMigration
{
    private const VIEW_QUERY = 'SELECT requester, realm, COUNT(sub) AS accounts, COUNT(revoked) AS closed_accounts,'
        . ' MIN(issued) AS first_issued, MAX(expires) AS last_valid'
        . ' FROM realm_signing_log GROUP BY requester, realm';

    private const VIEW_QUERY_WITH_ID = "SELECT CONCAT(realm, ':', requester) AS id,"
        . ' requester, realm, COUNT(sub) AS accounts, COUNT(revoked) AS closed_accounts,'
        . ' MIN(issued) AS first_issued, MAX(expires) AS last_valid'
        . ' FROM realm_signing_log GROUP BY requester, realm';

    public function getDescription(): string
    {
        return 'Add a unique id (realm:requester) to the realm_signing_user view';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof MariaDb1027Platform,
            "Migration can only be executed safely on '" . MariaDb1027Platform::class . "'.",
        );

        $this->addSql('CREATE OR REPLACE SQL SECURITY INVOKER VIEW realm_signing_user AS ' . self::VIEW_QUERY_WITH_ID);
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof MariaDb1027Platform,
            "Migration can only be executed safely on '" . MariaDb1027Platform::class . "'.",
        );

        $this->addSql('CREATE OR REPLACE SQL SECURITY INVOKER VIEW realm_signing_user AS ' . self::VIEW_QUERY);
    }
}
