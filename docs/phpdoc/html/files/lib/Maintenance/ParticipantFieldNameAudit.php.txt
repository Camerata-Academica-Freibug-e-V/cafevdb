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
    $qb = $connection->createQueryBuilder();
    return $qb
      ->select(
        'p.name AS project',
        'f.name AS name',
        'GROUP_CONCAT(f.id ORDER BY f.id SEPARATOR ", ") AS ids',
        'GROUP_CONCAT(IF(f.deleted IS NULL, "no", "yes") ORDER BY f.id SEPARATOR ", ") AS deleted',
      )
      ->from(DatabaseTables::PROJECT_PARTICIPANT_FIELDS_TABLE, 'f')
      ->innerJoin('f', DatabaseTables::PROJECTS_TABLE, 'p', 'p.id = f.project_id')
      ->groupBy('f.project_id', 'f.name COLLATE utf8mb4_bin')
      ->having('COUNT(*) > 1')
      ->orderBy('p.name')
      ->addOrderBy('f.name')
      ->executeQuery()
      ->fetchAllAssociative();
  }

  /**
   * @param Connection $connection
   *
   * @return array<int, array{project: string, field: string, label: string, keys: string, deleted: string}>
   */
  public static function findDuplicateOptions(Connection $connection): array
  {
    $qb = $connection->createQueryBuilder();
    return $qb
      ->select(
        'p.name AS project',
        'f.name AS field',
        'o.label AS label',
        'GROUP_CONCAT(BIN2UUID(o.`key`) ORDER BY o.`key` SEPARATOR ", ") AS `keys`',
        'GROUP_CONCAT(IF(o.deleted IS NULL, "no", "yes") ORDER BY o.`key` SEPARATOR ", ") AS deleted',
      )
      ->from(DatabaseTables::PROJECT_PARTICIPANT_FIELDS_OPTIONS_TABLE, 'o')
      ->innerJoin('o', DatabaseTables::PROJECT_PARTICIPANT_FIELDS_TABLE, 'f', 'f.id = o.field_id')
      ->innerJoin('f', DatabaseTables::PROJECTS_TABLE, 'p', 'p.id = f.project_id')
      ->where($qb->expr()->isNotNull('o.label'))
      ->groupBy('o.field_id', 'o.label COLLATE utf8mb4_bin')
      ->having('COUNT(*) > 1')
      ->orderBy('p.name')
      ->addOrderBy('f.name')
      ->addOrderBy('o.label')
      ->executeQuery()
      ->fetchAllAssociative();
  }

  /**
   * Find database-file fields which carry a translation of their name in
   * the given locale differing from the stored name. Before the names of
   * these fields became untranslatable the name displayed (and used for
   * folder and file names) was the translation in the app-locale, so the
   * field name has to be set to that translation.
   *
   * @param Connection $connection
   *
   * @param string $locale The app-locale, e.g. "de_DE".
   *
   * @return array<int, array{project: string, field_id: string, field: string, translation: string}>
   */
  public static function findTranslatedDatabaseFileNames(Connection $connection, string $locale): array
  {
    $qb = $connection->createQueryBuilder();
    return $qb
      ->select('p.name AS project', 'f.id AS field_id', 'f.name AS field', 't.content AS translation')
      ->from(DatabaseTables::FIELD_TRANSLATIONS_TABLE, 't')
      ->innerJoin('t', DatabaseTables::PROJECT_PARTICIPANT_FIELDS_TABLE, 'f', 't.foreign_key = CAST(f.id AS CHAR)')
      ->innerJoin('f', DatabaseTables::PROJECTS_TABLE, 'p', 'p.id = f.project_id')
      ->where($qb->expr()->eq('t.object_class', $qb->createNamedParameter(Entities\ProjectParticipantField::class)))
      ->andWhere($qb->expr()->eq('t.field', $qb->createNamedParameter('name')))
      ->andWhere($qb->expr()->eq('t.locale', $qb->createNamedParameter($locale)))
      ->andWhere($qb->expr()->eq('f.data_type', $qb->createNamedParameter('db-file')))
      ->andWhere($qb->expr()->isNotNull('t.content'))
      ->andWhere($qb->expr()->neq('t.content', $qb->createNamedParameter('')))
      ->andWhere('t.content COLLATE utf8mb4_bin <> f.name COLLATE utf8mb4_bin')
      ->orderBy('p.name')
      ->addOrderBy('f.id')
      ->executeQuery()
      ->fetchAllAssociative();
  }

  /**
   * @param array<int, array{field_id: string, translation: string}> $translated Result of findTranslatedDatabaseFileNames().
   *
   * @return array<int, string> Translations indexed by field id.
   */
  public static function translationMap(array $translated): array
  {
    $map = [];
    foreach ($translated as $row) {
      $map[(int)$row['field_id']] = $row['translation'];
    }
    return $map;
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
   * @param array<int, string> $translations Pending translated names of
   * database-file fields indexed by field id, see
   * findTranslatedDatabaseFileNames(). Existing folders carry the legacy name
   * of the translation, hence the translation is taken as the effective name
   * of these fields. The stored name is renamed to the normalized translation.
   *
   * @return array{
   *   renames: array<int, array{type: string, field_id: int, key: ?string, project: string, field: string, old: string, new: string}>,
   *   legacy: array<int, array{type: string, field_id: int, key: ?string, project: string, field: string, old: string, new: string, legacy: string}>,
   *   problems: string[]
   * }
   */
  public static function findFileSystemNameChanges(Connection $connection, Closure $normalize, Closure $legacy, array $translations = []): array
  {
    $dataTypes = '"cloud-file", "cloud-folder", "db-file"';
    $qb = $connection->createQueryBuilder();
    $fields = $qb
      ->select(
        'f.id AS field_id',
        'NULL AS opt_key',
        'p.name AS project',
        'f.name AS field',
        'f.name AS name',
        'f.data_type IN (' . $dataTypes . ') AS is_file',
      )
      ->from(DatabaseTables::PROJECT_PARTICIPANT_FIELDS_TABLE, 'f')
      ->innerJoin('f', DatabaseTables::PROJECTS_TABLE, 'p', 'p.id = f.project_id')
      ->orderBy('f.id')
      ->executeQuery()
      ->fetchAllAssociative();
    $qb = $connection->createQueryBuilder();
    $options = $qb
      ->select(
        'o.field_id AS field_id',
        'HEX(o.`key`) AS opt_key',
        'p.name AS project',
        'f.name AS field',
        'o.label AS name',
        '(f.data_type IN (' . $dataTypes . ') AND f.multiplicity <> "simple") AS is_file',
      )
      ->from(DatabaseTables::PROJECT_PARTICIPANT_FIELDS_OPTIONS_TABLE, 'o')
      ->innerJoin('o', DatabaseTables::PROJECT_PARTICIPANT_FIELDS_TABLE, 'f', 'f.id = o.field_id')
      ->innerJoin('f', DatabaseTables::PROJECTS_TABLE, 'p', 'p.id = f.project_id')
      ->where($qb->expr()->isNotNull('o.label'))
      ->orderBy('o.field_id')
      ->addOrderBy('o.`key`')
      ->executeQuery()
      ->fetchAllAssociative();

    $renames = [];
    $legacyEntries = [];
    $problems = [];
    // The unique indices use a PAD SPACE collation, hence trailing blanks do not count.
    $groups = [];
    foreach (['field' => $fields, 'option' => $options] as $type => $rows) {
      foreach ($rows as $row) {
        // Other names are not changed, but still take part in the collision check.
        $new = $row['name'];
        $stored = $row['name'];
        if ($type === 'field' && isset($translations[(int)$row['field_id']])) {
          $row['name'] = $translations[(int)$row['field_id']];
          $new = $row['name'];
        }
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
          'old' => $stored,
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
