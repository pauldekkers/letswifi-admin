<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\MariaDb1027Platform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Speed up the "Pseudo accounts" page, which hides accounts that expired more
 * than 6 months ago and sorts on expires.
 *
 * Without these indexes MariaDB reads every (wide) row to check its expires
 * date. With them, the list and the count come from the index alone:
 * (expires) for super admins, (realm, expires) for realm admins.
 */
final class Version20261215140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add indexes on realm_signing_log (expires) and (realm, expires)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof MariaDb1027Platform,
            "Migration can only be executed safely on '" . MariaDb1027Platform::class . "'.",
        );

        $this->addSql('CREATE INDEX IF NOT EXISTS idx_realm_signing_log_expires ON realm_signing_log (expires)');
        $this->addSql(
            'CREATE INDEX IF NOT EXISTS idx_realm_signing_log_realm_expires ON realm_signing_log (realm, expires)',
        );
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof MariaDb1027Platform,
            "Migration can only be executed safely on '" . MariaDb1027Platform::class . "'.",
        );

        $this->addSql('DROP INDEX IF EXISTS idx_realm_signing_log_expires ON realm_signing_log');
        // MariaDB dropped the foreign key's own index on realm when (realm,
        // expires) was added; the foreign key needs it back first.
        $this->addSql('CREATE INDEX IF NOT EXISTS realm ON realm_signing_log (realm)');
        $this->addSql('DROP INDEX IF EXISTS idx_realm_signing_log_realm_expires ON realm_signing_log');
    }
}
