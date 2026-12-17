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

use RuntimeException;

use OCA\CAFEVDB\Database\Doctrine\Migrations\AbstractStructuralMigration;
use OCA\CAFEVDB\Maintenance\ParticipantFieldNameAudit;
use OCA\CAFEVDB\PageRenderer\DatabaseTables;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Schema\Schema;

/** Prevent file-name collisions of file-system related participant fields and options. */
final class Version20261217150000 extends AbstractStructuralMigration
{
  /** {@inheritdoc} */
  public function getDescription(): string
  {
    return $this->l->t('Add unique indices for participant field names and option labels.');
  }

  /** {@inheritdoc} */
  public function up(Schema $schema): void
  {
    $conflicts = ParticipantFieldNameAudit::describeConflicts($this->connection);
    if (!empty($conflicts)) {
      throw new RuntimeException(
        'Duplicate participant field names or option labels must be renamed before this migration can run. '
        . 'Run "occ cafevdb:projects:field-names" for the list of conflicts. Conflicts: '
        . "\n  " . implode("\n  ", $conflicts)
      );
    }

    $this->addSql(
      'CREATE UNIQUE INDEX UNIQ_F6F5D9C6166D1F9C5E237E06 ON '
      . DatabaseTables::PROJECT_PARTICIPANT_FIELDS_TABLE . ' (project_id, name)',
    );
    $this->addSql(
      'CREATE UNIQUE INDEX UNIQ_FA443FE443707B0EA750E8 ON '
      . DatabaseTables::PROJECT_PARTICIPANT_FIELDS_OPTIONS_TABLE . ' (field_id, label)',
    );
  }

  /** {@inheritdoc} */
  public function down(Schema $schema): void
  {
    $this->addSql(
      'DROP INDEX UNIQ_F6F5D9C6166D1F9C5E237E06 ON ' . DatabaseTables::PROJECT_PARTICIPANT_FIELDS_TABLE,
    );
    $this->addSql(
      'DROP INDEX UNIQ_FA443FE443707B0EA750E8 ON ' . DatabaseTables::PROJECT_PARTICIPANT_FIELDS_OPTIONS_TABLE,
    );
  }
}
