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

namespace OCA\CAFEVDB\Maintenance;

use Closure;
use Throwable;

use OCA\CAFEVDB\Database\Doctrine\ORM\Entities;
use OCA\CAFEVDB\PageRenderer\DatabaseTables;
use OCA\CAFEVDB\Service\MusicianService;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Connection;

/**
 * Find participant fields with duplicate names inside the same project and
 * field data options with duplicate labels inside the same field. Soft-deleted
 * rows are included as they take part in the unique indices, too. Names are
 * compared case-sensitively (utf8mb4_bin), as the file-system does and as the
 * columns are compared after the migration which creates the unique indices.
 */
class ParticipantFieldNameAudit
{
  /**
   * @param Connection $connection
   *
   * @return array<int, array{project: string, name: string, ids: string, deleted: string}>
   */
  public static function findDuplicateFields(Connection $connection): array
  {
    return $connection->fetchAllAssociative(
      'SELECT p.name AS project, f.name AS name,
         GROUP_CONCAT(f.id ORDER BY f.id SEPARATOR ", ") AS ids,
         GROUP_CONCAT(IF(f.deleted IS NULL, "no", "yes") ORDER BY f.id SEPARATOR ", ") AS deleted
       FROM ' . DatabaseTables::PROJECT_PARTICIPANT_FIELDS_TABLE . ' f
       INNER JOIN ' . DatabaseTables::PROJECTS_TABLE . ' p ON p.id = f.project_id
       GROUP BY f.project_id, f.name COLLATE utf8mb4_bin
       HAVING COUNT(*) > 1
       ORDER BY p.name, f.name'
    );
  }

  /**
   * @param Connection $connection
   *
   * @return array<int, array{project: string, field: string, label: string, keys: string, deleted: string}>
   */
  public static function findDuplicateOptions(Connection $connection): array
  {
    return $connection->fetchAllAssociative(
      'SELECT p.name AS project, f.name AS field, o.label AS label,
         GROUP_CONCAT(BIN2UUID(o.`key`) ORDER BY o.`key` SEPARATOR ", ") AS `keys`,
         GROUP_CONCAT(IF(o.deleted IS NULL, "no", "yes") ORDER BY o.`key` SEPARATOR ", ") AS deleted
       FROM ' . DatabaseTables::PROJECT_PARTICIPANT_FIELDS_OPTIONS_TABLE . ' o
       INNER JOIN ' . DatabaseTables::PROJECT_PARTICIPANT_FIELDS_TABLE . ' f ON f.id = o.field_id
       INNER JOIN ' . DatabaseTables::PROJECTS_TABLE . ' p ON p.id = f.project_id
       WHERE o.label IS NOT NULL
       GROUP BY o.field_id, o.label COLLATE utf8mb4_bin
       HAVING COUNT(*) > 1
       ORDER BY p.name, f.name, o.label'
    );
  }

  /**
   * Find folders in the per-participant database storages which still carry
   * a stale translation of the name of a database-file field. Before field
   * names became untranslatable the folder name followed the translation of
   * the field name in the locale of the operating user. Now the folder name
   * is the (untranslated) field name, and the folders have to be renamed.
   *
   * Only fields with multiplicity other than "simple" are inspected, as only
   * those have a dedicated folder. Soft-deleted fields are included.
   *
   * @param Connection $connection
   *
   * @return array<int, array{project: string, field_id: string, field: string, locale: string, stale: string, entries: string, current_exists: string}>
   */
  public static function findStaleDatabaseFileFolders(Connection $connection): array
  {
    return $connection->fetchAllAssociative(
      'SELECT p.name AS project, f.id AS field_id, f.name AS field, t.locale AS locale, t.content AS stale,
         GROUP_CONCAT(DISTINCT de.id ORDER BY de.id SEPARATOR ", ") AS entries,
         IF(SUM(EXISTS(
           SELECT 1 FROM ' . DatabaseTables::DATABASE_STORAGE_DIR_ENTRIES_TABLE . ' ce
           WHERE ce.parent_id = de.parent_id AND ce.type = "folder"
             AND ce.name COLLATE utf8mb4_bin = f.name COLLATE utf8mb4_bin
         )) > 0, "yes", "no") AS current_exists
       FROM ' . DatabaseTables::FIELD_TRANSLATIONS_TABLE . ' t
       INNER JOIN ' . DatabaseTables::PROJECT_PARTICIPANT_FIELDS_TABLE . ' f
         ON t.foreign_key = CAST(f.id AS CHAR)
       INNER JOIN ' . DatabaseTables::PROJECTS_TABLE . ' p ON p.id = f.project_id
       INNER JOIN ' . DatabaseTables::PROJECT_PARTICIPANTS_TABLE . ' pp ON pp.project_id = f.project_id
       INNER JOIN ' . DatabaseTables::DATABASE_STORAGES_TABLE . ' s ON s.id = pp.database_documents_id
       INNER JOIN ' . DatabaseTables::DATABASE_STORAGE_DIR_ENTRIES_TABLE . ' de
         ON de.parent_id = s.root_id AND de.type = "folder"
         AND de.name COLLATE utf8mb4_bin = t.content COLLATE utf8mb4_bin
       WHERE t.object_class = ? AND t.field = "name"
         AND f.data_type = "db-file" AND f.multiplicity <> "simple"
         AND t.content COLLATE utf8mb4_bin <> f.name COLLATE utf8mb4_bin
       GROUP BY f.id, t.locale, t.content
       ORDER BY p.name, f.name, t.locale',
      [ Entities\ProjectParticipantField::class ],
    );
  }

  /**
   * Find files of fields with multiplicity "simple" which are named after a
   * stale translation of the field name. Those files reside directly in the
   * participant's storage root and are named "FIELDNAME-USERSLUG.EXT", see
   * MusicianService::slugifyFileName().
   *
   * @param Connection $connection
   *
   * @return array<int, array{project: string, field_id: string, field: string, locale: string, entry_id: string, stale: string, expected: string, stale_base: string}>
   */
  public static function findStaleDatabaseFileNames(Connection $connection): array
  {
    $candidates = $connection->fetchAllAssociative(
      'SELECT p.name AS project, f.id AS field_id, f.name AS field, t.locale AS locale,
         t.content AS stale_base, m.user_id_slug AS slug, de.id AS entry_id, de.name AS name
       FROM ' . DatabaseTables::FIELD_TRANSLATIONS_TABLE . ' t
       INNER JOIN ' . DatabaseTables::PROJECT_PARTICIPANT_FIELDS_TABLE . ' f
         ON t.foreign_key = CAST(f.id AS CHAR)
       INNER JOIN ' . DatabaseTables::PROJECTS_TABLE . ' p ON p.id = f.project_id
       INNER JOIN ' . DatabaseTables::PROJECT_PARTICIPANTS_TABLE . ' pp ON pp.project_id = f.project_id
       INNER JOIN Musicians m ON m.id = pp.musician_id
       INNER JOIN ' . DatabaseTables::DATABASE_STORAGES_TABLE . ' s ON s.id = pp.database_documents_id
       INNER JOIN ' . DatabaseTables::DATABASE_STORAGE_DIR_ENTRIES_TABLE . ' de
         ON de.parent_id = s.root_id AND de.type = "file"
         AND LEFT(de.name COLLATE utf8mb4_bin, CHAR_LENGTH(t.content) + 1) = CONCAT(t.content, "-") COLLATE utf8mb4_bin
       WHERE t.object_class = ? AND t.field = "name"
         AND f.data_type = "db-file" AND f.multiplicity = "simple"
         AND t.content COLLATE utf8mb4_bin <> f.name COLLATE utf8mb4_bin
       ORDER BY p.name, f.name, t.locale, de.id',
      [ Entities\ProjectParticipantField::class ],
    );

    $result = [];
    foreach ($candidates as $row) {
      $stale = MusicianService::slugifyFileName($row['stale_base'], (string)$row['slug'], ignoreExtension: true);
      $baseName = pathinfo($row['name'], PATHINFO_FILENAME);
      if ($baseName !== $stale) {
        continue;
      }
      $extension = pathinfo($row['name'], PATHINFO_EXTENSION);
      $expected = MusicianService::slugifyFileName($row['field'], (string)$row['slug'], ignoreExtension: true)
        . ($extension === '' ? '' : '.' . $extension);
      $result[] = [
        'project' => $row['project'],
        'field_id' => $row['field_id'],
        'field' => $row['field'],
        'locale' => $row['locale'],
        'entry_id' => $row['entry_id'],
        'stale' => $row['name'],
        'expected' => $expected,
        'stale_base' => $row['stale_base'],
      ];
    }

    return $result;
  }

  /**
   * @param Connection $connection
   *
   * @return string[] Human readable descriptions of all conflicts, empty if there are none.
   */
  public static function describeConflicts(Connection $connection): array
  {
    $messages = [];
    foreach (self::findDuplicateFields($connection) as $row) {
      $messages[] = sprintf(
        'project "%s": field name "%s" is used by the fields with ids %s (soft-deleted: %s)',
        $row['project'], $row['name'], $row['ids'], $row['deleted'],
      );
    }
    foreach (self::findDuplicateOptions($connection) as $row) {
      $messages[] = sprintf(
        'project "%s", field "%s": option label "%s" is used by the options with keys %s (soft-deleted: %s)',
        $row['project'], $row['field'], $row['label'], $row['keys'], $row['deleted'],
      );
    }
    return $messages;
  }

  /**
   * Compute the file-system names of file-system related fields (cloud
   * files and folders, database files) and their options, and diagnose names
   * which cannot be turned into a valid file-name or which would collide
   * after the normalization. Soft-deleted entries are included.
   *
   * @param Connection $connection
   *
   * @param Closure $normalize Receives a name and returns the normalized
   * file-system name, throwing if this is not possible.
   *
   * @param Closure $legacy Receives a name and returns the file-system name
   * the legacy name-sanitizer has derived from it, i.e. the name of
   * already existing folders. A name is reported as problem if this differs
   * from the normalized name, as the existing folders would not be found
   * anymore. The existing folders and files have to be renamed, see
   * ProjectParticipantFieldsService::renameFileSystemEntries().
   *
   * @return array{
   *   renames: array<int, array{type: string, field_id: int, key: ?string, project: string, field: string, old: string, new: string}>,
   *   legacy: array<int, array{type: string, field_id: int, key: ?string, project: string, field: string, old: string, new: string, legacy: string}>,
   *   problems: string[]
   * }
   */
  public static function findFileSystemNameChanges(Connection $connection, Closure $normalize, Closure $legacy): array
  {
    $dataTypes = '"cloud-file", "cloud-folder", "db-file"';
    $fields = $connection->fetchAllAssociative(
      'SELECT f.id AS field_id, NULL AS opt_key, p.name AS project, f.name AS field, f.name AS name,
         f.data_type IN (' . $dataTypes . ') AS is_file
       FROM ' . DatabaseTables::PROJECT_PARTICIPANT_FIELDS_TABLE . ' f
       INNER JOIN ' . DatabaseTables::PROJECTS_TABLE . ' p ON p.id = f.project_id
       ORDER BY f.id'
    );
    $options = $connection->fetchAllAssociative(
      'SELECT o.field_id AS field_id, HEX(o.`key`) AS opt_key, p.name AS project, f.name AS field, o.label AS name,
         (f.data_type IN (' . $dataTypes . ') AND f.multiplicity <> "simple") AS is_file
       FROM ' . DatabaseTables::PROJECT_PARTICIPANT_FIELDS_OPTIONS_TABLE . ' o
       INNER JOIN ' . DatabaseTables::PROJECT_PARTICIPANT_FIELDS_TABLE . ' f ON f.id = o.field_id
       INNER JOIN ' . DatabaseTables::PROJECTS_TABLE . ' p ON p.id = f.project_id
       WHERE o.label IS NOT NULL
       ORDER BY o.field_id, o.`key`'
    );

    $renames = [];
    $legacyEntries = [];
    $problems = [];
    // The unique indices use a PAD SPACE collation, hence trailing blanks do not count.
    $groups = [];
    foreach (['field' => $fields, 'option' => $options] as $type => $rows) {
      foreach ($rows as $row) {
        // Other names are not changed, but still take part in the collision check.
        $new = $row['name'];
        // An empty option label is valid, the file-name falls back to the key.
        $normalizable = (bool)$row['is_file'] && !($type === 'option' && $row['name'] === '');
        try {
          if ($normalizable) {
            $new = $normalize($row['name']);
            $legacyName = $legacy($row['name']);
            if ($legacyName !== $new) {
              $legacyEntries[] = [
                'type' => $type,
                'field_id' => (int)$row['field_id'],
                'key' => $row['opt_key'],
                'project' => $row['project'],
                'field' => $row['field'],
                'old' => $row['name'],
                'new' => $new,
                'legacy' => $legacyName,
              ];
              $problems[] = sprintf(
                'project "%s", field "%s": the %s "%s" would be renamed to "%s", but existing folders are named "%s". '
                . 'Run "occ cafevdb:projects:field-names --fix" to rename the existing folders and files, '
                . 'or rename it manually to a name which does not contain white-space, slashes, dots or other special characters.',
                $row['project'], $row['field'], $type === 'field' ? 'field name' : 'option label', $row['name'], $new, $legacyName,
              );
            }
          }
        } catch (Throwable $t) {
          $problems[] = sprintf(
            'project "%s", field "%s": the %s "%s" is not a valid file-name: %s',
            $row['project'], $row['field'], $type === 'field' ? 'field name' : 'option label', $row['name'], $t->getMessage(),
          );
          continue;
        }
        $entry = [
          'type' => $type,
          'field_id' => (int)$row['field_id'],
          'key' => $row['opt_key'],
          'project' => $row['project'],
          'field' => $row['field'],
          'old' => $row['name'],
          'new' => $new,
        ];
        $scope = $type === 'field' ? 'p:' . $row['project'] : 'f:' . $row['field_id'];
        $groups[$type . $scope][rtrim($new, ' ')][] = $entry;
      }
    }

    foreach ($groups as $names) {
      foreach ($names as $entries) {
        $changed = array_filter($entries, fn(array $entry) => $entry['old'] !== $entry['new']);
        if (count($entries) > 1 && !empty($changed)) {
          $first = $entries[0];
          $problems[] = sprintf(
            'project "%s"%s: the names %s all map to the file-system name "%s"',
            $first['project'],
            $first['type'] === 'option' ? sprintf(', field "%s"', $first['field']) : '',
            implode(', ', array_map(fn(array $entry) => '"' . $entry['old'] . '"', $entries)),
            $first['new'],
          );
        }
        foreach ($changed as $entry) {
          $renames[] = $entry;
        }
      }
    }

    return [ 'renames' => $renames, 'legacy' => $legacyEntries, 'problems' => $problems ];
  }
}
