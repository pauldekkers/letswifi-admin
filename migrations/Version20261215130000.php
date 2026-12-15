<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\MariaDb1027Platform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Speed up the realm_signing_user view ("User accounts" page).
 *
 * The view groups realm_signing_log by requester and realm. This index holds
 * every column the view uses, so MariaDB can compute the view from the index
 * alone instead of reading the wide rows (with their CSR and certificate).
 * Leaving out a column makes it slower than having no index at all.
 */
final class Version20261215130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add a covering index on realm_signing_log for the realm_signing_user view';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof MariaDb1027Platform,
            "Migration can only be executed safely on '" . MariaDb1027Platform::class . "'.",
        );

        $this->addSql(
            'CREATE INDEX IF NOT EXISTS idx_realm_signing_user'
            . ' ON realm_signing_log (requester, realm, issued, expires, revoked, sub)',
        );
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof MariaDb1027Platform,
            "Migration can only be executed safely on '" . MariaDb1027Platform::class . "'.",
        );

        $this->addSql('DROP INDEX IF EXISTS idx_realm_signing_user ON realm_signing_log');
    }
}
