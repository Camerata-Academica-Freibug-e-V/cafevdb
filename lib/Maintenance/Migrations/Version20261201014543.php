<?php
/**
 * Orchestra member, musician and project management application.
 *
 * CAFEVDB -- Camerata Academica Freiburg e.V. DataBase.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @copyright 2026 Claus-Justus Heine
 * @license AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\CAFEVDB\Maintenance\Migrations;

use OCA\CAFEVDB\Database\Doctrine\Migrations\AbstractStructuralMigration;
use OCA\CAFEVDB\PageRenderer\DatabaseTables;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Schema\Schema;

/** Match the cloud filesystem's case-sensitive directory-entry names. */
final class Version20261201014543 extends AbstractStructuralMigration
{
  /** {@inheritdoc} */
  public function getDescription(): string
  {
    return $this->l->t('Make database-storage file and folder names case-sensitive.');
  }

  /** {@inheritdoc} */
  public function up(Schema $schema): void
  {
    $this->addSql(
      'ALTER TABLE ' . DatabaseTables::DATABASE_STORAGE_DIR_ENTRIES_TABLE
      . ' MODIFY name VARCHAR(256) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL',
    );
  }

  /** {@inheritdoc} */
  public function down(Schema $schema): void
  {
    // Restore the table's default collation. The unique index rejects any
    // case variants which would collide, rather than discarding entries.
    $this->addSql(
      'ALTER TABLE ' . DatabaseTables::DATABASE_STORAGE_DIR_ENTRIES_TABLE
      . ' MODIFY name VARCHAR(256) NOT NULL',
    );
  }
}
