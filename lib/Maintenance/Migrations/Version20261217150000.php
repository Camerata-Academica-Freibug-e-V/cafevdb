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
use OCA\CAFEVDB\Service\ConfigService;
use OCA\CAFEVDB\Service\ProjectParticipantFieldsService;
use OCA\CAFEVDB\PageRenderer\DatabaseTables;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Schema\Schema;

/** Prevent file-name collisions of file-system related participant fields and options. */
final class Version20261217150000 extends AbstractStructuralMigration
{
  /** {@inheritdoc} */
  public function getDescription(): string
  {
    return $this->l->t('Make participant field names and option labels case-sensitive and unique.');
  }

  /** {@inheritdoc} */
  public function up(Schema $schema): void
  {
    $connection = $this->entityManager->getConnection();
    $fieldsService = $this->appContainer->get(ProjectParticipantFieldsService::class);
    // Database-file field names used to be translated, existing folders
    // carry the translation in the app-locale which becomes the field name.
    $locale = explode('.', $this->appContainer->get(ConfigService::class)->getAppLocale(), 2)[0];
    $changes = ParticipantFieldNameAudit::findFileSystemNameChanges(
      $connection,
      fn(string $name) => $fieldsService->normalizeFileSystemName($name),
      fn(string $name) => $fieldsService->legacyFileSystemName($name),
      ParticipantFieldNameAudit::translationMap(
        ParticipantFieldNameAudit::findTranslatedDatabaseFileNames($connection, $locale),
      ),
    );
    $conflicts = array_merge(ParticipantFieldNameAudit::describeConflicts($connection), $changes['problems']);
    if (!empty($conflicts)) {
      throw new RuntimeException(
        'Duplicate or invalid participant field names or option labels must be resolved before this migration can run. '
        . 'Run "occ cafevdb:projects:field-names" on the server for the list of conflicts, '
        . 'and "occ cafevdb:projects:field-names --fix" to rename existing folders and files with legacy names automatically. '
        . 'Then reload the page. Conflicts: '
        . "\n  " . implode("\n  ", $conflicts)
      );
    }

    // Replace the names of file-system related fields and options by their
    // file-system name, the legacy name-sanitizer is gone.
    foreach ($changes['renames'] as $rename) {
      if ($rename['type'] === 'field') {
        $this->addSql(
          'UPDATE ' . DatabaseTables::PROJECT_PARTICIPANT_FIELDS_TABLE . ' SET name = ? WHERE id = ?',
          [ $rename['new'], $rename['field_id'] ],
        );
      } else {
        $this->addSql(
          'UPDATE ' . DatabaseTables::PROJECT_PARTICIPANT_FIELDS_OPTIONS_TABLE
          . ' SET label = ? WHERE field_id = ? AND `key` = UNHEX(?)',
          [ $rename['new'], $rename['field_id'], $rename['key'] ],
        );
      }
    }

    // Match the case-sensitive file-system, see Version20261201014543.
    $this->addSql(
      'ALTER TABLE ' . DatabaseTables::PROJECT_PARTICIPANT_FIELDS_TABLE
      . ' MODIFY name VARCHAR(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL',
    );
    $this->addSql(
      'ALTER TABLE ' . DatabaseTables::PROJECT_PARTICIPANT_FIELDS_OPTIONS_TABLE
      . ' MODIFY label VARCHAR(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL',
    );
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
    $this->addSql(
      'ALTER TABLE ' . DatabaseTables::PROJECT_PARTICIPANT_FIELDS_TABLE
      . ' MODIFY name VARCHAR(128) NOT NULL',
    );
    $this->addSql(
      'ALTER TABLE ' . DatabaseTables::PROJECT_PARTICIPANT_FIELDS_OPTIONS_TABLE
      . ' MODIFY label VARCHAR(128) DEFAULT NULL',
    );
  }
}
