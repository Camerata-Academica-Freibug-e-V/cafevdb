<?php
/**
 * CAFEVDB -- Orchestra Management App.
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @copyright 2026 Claus-Justus Heine
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Service;

use Closure;
use RuntimeException;

use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Connection;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Platforms\SQLitePlatform;

/** Reconcile club mandate links without changing ownership or canonical references. */
class ClubMemberMandateService
{
  /**
   * @param Connection $connection
   * @param int $clubProjectId
   * @param string $folderName
   * @param Closure $createLink Creates a participant entry through the ORM and returns its ID.
   */
  public function __construct(
    private Connection $connection,
    private int $clubProjectId,
    private string $folderName,
    private Closure $createLink,
  ) {
  }

  /**
   * Serialize participant reconciliation and mandate uploads for a musician.
   *
   * @param Connection $connection
   * @param int $musicianId
   *
   * @return void
   */
  public static function lockMusician(Connection $connection, int $musicianId): void
  {
    if (!$connection->isTransactionActive()) {
      throw new RuntimeException('Mandate synchronization requires an active transaction.');
    }
    if (!($connection->getDatabasePlatform() instanceof SQLitePlatform)) {
      $connection->fetchOne('SELECT id FROM Musicians WHERE id = ? FOR UPDATE', [$musicianId]);
    }
  }

  /**
   * Audit, preview or repair links, including hardcopies of revoked mandates.
   *
   * The writer must participate in this transaction. It must not move the source
   * entry or change the mandate's written_mandate_id.
   *
   * @param bool $repair
   * @param null|int $musicianId Restrict automatic synchronization to one musician.
   * @param null|int $projectId Restrict automatic synchronization to one participant.
   *
   * @return array{summary: array, links: array}
   */
  public function reconcile(bool $repair = false, ?int $musicianId = null, ?int $projectId = null): array
  {
    return $this->connection->transactional(function() use ($repair, $musicianId, $projectId): array {
      if ($this->clubProjectId <= 0) {
        return ['summary' => [], 'links' => []];
      }
      if ($repair) {
        $musicians = $this->connection->fetchFirstColumn(
          'SELECT DISTINCT musician_id FROM SepaDebitMandates WHERE project_id = ? AND written_mandate_id IS NOT NULL'
          . ($musicianId === null ? '' : ' AND musician_id = ?') . ' ORDER BY musician_id',
          $musicianId === null ? [$this->clubProjectId] : [$this->clubProjectId, $musicianId],
        );
        foreach ($musicians as $id) {
          self::lockMusician($this->connection, (int)$id);
        }
      }
      $locking = $repair && !($this->connection->getDatabasePlatform() instanceof SQLitePlatform) ? ' FOR UPDATE' : '';
      $candidates = $this->candidates($musicianId, $projectId, $locking);
      $destinations = [];
      foreach ($candidates as $candidate) {
        $key = $candidate['musician_id'] . ':' . $candidate['project_id'] . ':' . $candidate['name'];
        $destinations[$key][$candidate['file_id'] ?? 'missing'] = true;
      }
      $links = [];
      foreach ($candidates as $candidate) {
        $key = $candidate['musician_id'] . ':' . $candidate['project_id'] . ':' . $candidate['name'];
        $destination = $this->connection->fetchAssociative(
          'SELECT participant.database_documents_id AS storage_id, storage.root_id
           FROM ProjectParticipants participant
           LEFT JOIN DatabaseStorages storage ON storage.id = participant.database_documents_id
           WHERE participant.musician_id = ? AND participant.project_id = ?' . $locking,
          [$candidate['musician_id'], $candidate['project_id']],
        );
        if ($destination === false) {
          throw new RuntimeException('The project participant disappeared during mandate reconciliation.');
        }
        $candidate['storage_id'] = $destination['storage_id'];
        $candidate['root_id'] = $destination['root_id'];
        $reason = $this->checkSource($candidate, $locking);
        if ($reason === null && count($destinations[$key]) > 1) {
          $reason = 'ambiguous-destination';
        }
        $state = $reason === null
          ? $this->checkDestination($candidate, $locking)
          : ['status' => 'blocked', 'reason' => $reason];
        if ($repair && $state['status'] === 'planned') {
          $entryId = ($this->createLink)($candidate);
          if (!is_int($entryId) || $entryId <= 0) {
            throw new RuntimeException('The ORM did not return a participant mandate entry ID.');
          }
          $state = ['status' => 'applied', 'participant_entry_id' => $entryId];
        }
        $links[] = [
          'musician_id' => (int)$candidate['musician_id'],
          'project_id' => (int)$candidate['project_id'],
          'mandate_sequence' => (int)$candidate['sequence'],
          'entry_id' => (int)$candidate['entry_id'],
          'file_id' => $candidate['file_id'] === null ? null : (int)$candidate['file_id'],
        ] + $state;
      }
      return ['summary' => array_count_values(array_column($links, 'status')), 'links' => $links];
    });
  }

  /**
   * @param null|int $musicianId
   * @param null|int $projectId
   * @param string $locking
   *
   * @return array
   */
  private function candidates(?int $musicianId, ?int $projectId, string $locking): array
  {
    $parameters = [$this->clubProjectId];
    $where = '';
    foreach (['mandate.musician_id' => $musicianId, 'target.project_id' => $projectId] as $column => $value) {
      if ($value !== null) {
        $where .= ' AND ' . $column . ' = ?';
        $parameters[] = $value;
      }
    }
    return $this->connection->fetchAllAssociative(
      'SELECT mandate.sequence, mandate.musician_id, mandate.written_mandate_id AS entry_id,
              target.project_id, target.database_documents_id AS storage_id, target_storage.root_id,
              musician.user_id_slug, project.name AS project_name,
              source_storage.root_id AS source_root_id, entry.name, entry.file_id, entry.type AS entry_type,
              file.type AS file_type
       FROM SepaDebitMandates mandate
       JOIN Musicians musician ON musician.id = mandate.musician_id AND musician.deleted IS NULL
       JOIN Projects source_project ON source_project.id = mandate.project_id AND source_project.deleted IS NULL
       LEFT JOIN ProjectParticipants source ON source.project_id = mandate.project_id
         AND source.musician_id = mandate.musician_id AND source.deleted IS NULL
       LEFT JOIN DatabaseStorages source_storage ON source_storage.id = source.database_documents_id
       JOIN ProjectParticipants target ON target.musician_id = mandate.musician_id AND target.deleted IS NULL
       JOIN Projects project ON project.id = target.project_id AND project.deleted IS NULL
       LEFT JOIN DatabaseStorages target_storage ON target_storage.id = target.database_documents_id
       LEFT JOIN DatabaseStorageDirEntries entry ON entry.id = mandate.written_mandate_id
       LEFT JOIN Files file ON file.id = entry.file_id
       WHERE mandate.project_id = ? AND mandate.written_mandate_id IS NOT NULL' . $where . '
       ORDER BY mandate.musician_id, target.project_id, mandate.sequence' . $locking,
      $parameters,
    );
  }

  /**
   * @param array $candidate
   * @param string $locking
   *
   * @return null|string
   */
  private function checkSource(array $candidate, string $locking): ?string
  {
    if ($candidate['entry_type'] !== 'file' || $candidate['file_type'] !== 'encrypted'
        || !$this->validName($candidate['name']) || !$this->validName($this->folderName)) {
      return 'invalid-mandate-source';
    }
    $sourceRoot = $candidate['source_root_id'];
    if ($sourceRoot === null || !$this->validRoot((int)$sourceRoot, $locking)) {
      return 'invalid-source-root';
    }
    $entryId = (int)$candidate['entry_id'];
    $visited = [];
    while ($entryId !== (int)$sourceRoot) {
      if (isset($visited[$entryId])) {
        return 'broken-source-tree';
      }
      $visited[$entryId] = true;
      $entry = $this->connection->fetchAssociative(
        'SELECT parent_id, type FROM DatabaseStorageDirEntries WHERE id = ?' . $locking,
        [$entryId],
      );
      if (!$entry || $entry['parent_id'] === null || ($entryId !== (int)$candidate['entry_id'] && $entry['type'] !== 'folder')) {
        return 'broken-source-tree';
      }
      $entryId = (int)$entry['parent_id'];
    }
    if (!$this->connection->fetchOne(
      'SELECT 1 FROM EncryptedFileOwners WHERE encrypted_file_id = ? AND musician_id = ?' . $locking,
      [$candidate['file_id'], $candidate['musician_id']],
    )) {
      return 'missing-file-ownership';
    }
    return null;
  }

  /**
   * @param array $candidate
   * @param string $locking
   *
   * @return array
   */
  private function checkDestination(array $candidate, string $locking): array
  {
    if ($candidate['storage_id'] === null) {
      if (!$this->validName($candidate['project_name']) || !$this->validName($candidate['user_id_slug'])) {
        return ['status' => 'blocked', 'reason' => 'invalid-target-storage-id'];
      }
      $storageId = 'project/participant/' . $candidate['project_name'] . '/' . $candidate['user_id_slug'] . '/';
      if ($this->connection->fetchOne('SELECT id FROM DatabaseStorages WHERE storage_id = ?' . $locking, [$storageId])) {
        return ['status' => 'blocked', 'reason' => 'unattached-target-storage'];
      }
      return ['status' => 'planned', 'reason' => 'missing-participant-storage'];
    }
    if ($candidate['root_id'] === null || !$this->validRoot((int)$candidate['root_id'], $locking)) {
      return ['status' => 'blocked', 'reason' => 'invalid-target-root'];
    }
    $parentId = (int)$candidate['root_id'];
    foreach ([[$this->folderName, 'folder'], [$candidate['name'], 'file']] as [$name, $type]) {
      $entries = $this->connection->fetchAllAssociative(
        'SELECT id, type, file_id FROM DatabaseStorageDirEntries WHERE parent_id = ? AND name = ?' . $locking,
        [$parentId, $name],
      );
      if ($entries === []) {
        return ['status' => 'planned', 'reason' => 'missing-participant-link'];
      }
      if (count($entries) !== 1 || $entries[0]['type'] !== $type
          || ($type === 'file' && (int)$entries[0]['file_id'] !== (int)$candidate['file_id'])) {
        return ['status' => 'blocked', 'reason' => 'destination-name-conflict'];
      }
      $parentId = (int)$entries[0]['id'];
    }
    return ['status' => 'unchanged', 'participant_entry_id' => $parentId];
  }

  /**
   * @param int $rootId
   * @param string $locking
   *
   * @return bool
   */
  private function validRoot(int $rootId, string $locking): bool
  {
    $root = $this->connection->fetchAssociative(
      'SELECT type, parent_id FROM DatabaseStorageDirEntries WHERE id = ?' . $locking,
      [$rootId],
    );
    $participants = $this->connection->fetchAllAssociative(
      'SELECT participant.musician_id FROM ProjectParticipants participant
       JOIN DatabaseStorages storage ON storage.id = participant.database_documents_id WHERE storage.root_id = ?' . $locking,
      [$rootId],
    );
    return $root && $root['type'] === 'folder' && $root['parent_id'] === null && count($participants) === 1;
  }

  /**
   * @param null|string $name
   *
   * @return bool
   */
  private function validName(?string $name): bool
  {
    return $name !== null && $name !== '' && !in_array($name, ['.', '..'], true)
      && !preg_match('/[\/\\\\\x00-\x1f]/', $name) && mb_strlen($name) <= 256;
  }
}
