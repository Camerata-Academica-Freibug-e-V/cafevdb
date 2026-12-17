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
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Query\QueryBuilder;

/** Reconcile club mandate links without changing ownership or canonical references. */
class ClubMemberMandateReconciler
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
        $query = $this->connection->createQueryBuilder()
          ->select('DISTINCT musician_id')
          ->from('SepaDebitMandates')
          ->where('project_id = :clubProjectId')
          ->andWhere('written_mandate_id IS NOT NULL')
          ->setParameter('clubProjectId', $this->clubProjectId)
          ->orderBy('musician_id');
        if ($musicianId !== null) {
          $query->andWhere('musician_id = :musicianId')->setParameter('musicianId', $musicianId);
        }
        $musicians = $query->fetchFirstColumn();
        foreach ($musicians as $id) {
          ClubMemberMandateService::lockMusician($this->connection, (int)$id);
        }
      }
      $locking = $repair && !($this->connection->getDatabasePlatform() instanceof SQLitePlatform);
      $candidates = $this->candidates($musicianId, $projectId, $locking);
      $destinations = [];
      foreach ($candidates as $candidate) {
        $key = $candidate['musician_id'] . ':' . $candidate['project_id'] . ':' . $candidate['name'];
        $destinations[$key][$candidate['file_id'] ?? 'missing'] = true;
      }
      $links = [];
      foreach ($candidates as $candidate) {
        $key = $candidate['musician_id'] . ':' . $candidate['project_id'] . ':' . $candidate['name'];
        $query = $this->connection->createQueryBuilder()
          ->select('participant.database_documents_id AS storage_id', 'storage.root_id')
          ->from('ProjectParticipants', 'participant')
          ->leftJoin('participant', 'DatabaseStorages', 'storage', 'storage.id = participant.database_documents_id')
          ->where('participant.musician_id = :musicianId')
          ->andWhere('participant.project_id = :projectId')
          ->setParameter('musicianId', $candidate['musician_id'])
          ->setParameter('projectId', $candidate['project_id']);
        $destination = $this->lockQuery($query, $locking)->fetchAssociative();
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
   * @param bool $locking
   *
   * @return array
   */
  private function candidates(?int $musicianId, ?int $projectId, bool $locking): array
  {
    $query = $this->connection->createQueryBuilder()
      ->select(
        'mandate.sequence',
        'mandate.musician_id',
        'mandate.written_mandate_id AS entry_id',
        'target.project_id',
        'target.database_documents_id AS storage_id',
        'target_storage.root_id',
        'musician.user_id_slug',
        'project.name AS project_name',
        'source_storage.root_id AS source_root_id',
        'entry.name',
        'entry.file_id',
        'entry.type AS entry_type',
        'file.type AS file_type',
      )
      ->from('SepaDebitMandates', 'mandate')
      ->innerJoin('mandate', 'Musicians', 'musician', 'musician.id = mandate.musician_id AND musician.deleted IS NULL')
      ->innerJoin('mandate', 'Projects', 'source_project', 'source_project.id = mandate.project_id AND source_project.deleted IS NULL')
      ->leftJoin('mandate', 'ProjectParticipants', 'source', 'source.project_id = mandate.project_id'
        . ' AND source.musician_id = mandate.musician_id AND source.deleted IS NULL')
      ->leftJoin('source', 'DatabaseStorages', 'source_storage', 'source_storage.id = source.database_documents_id')
      ->innerJoin('mandate', 'ProjectParticipants', 'target', 'target.musician_id = mandate.musician_id AND target.deleted IS NULL')
      ->innerJoin('target', 'Projects', 'project', 'project.id = target.project_id AND project.deleted IS NULL')
      ->leftJoin('target', 'DatabaseStorages', 'target_storage', 'target_storage.id = target.database_documents_id')
      ->leftJoin('mandate', 'DatabaseStorageDirEntries', 'entry', 'entry.id = mandate.written_mandate_id')
      ->leftJoin('entry', 'Files', 'file', 'file.id = entry.file_id')
      ->where('mandate.project_id = :clubProjectId')
      ->andWhere('mandate.written_mandate_id IS NOT NULL')
      ->setParameter('clubProjectId', $this->clubProjectId)
      ->orderBy('mandate.musician_id')
      ->addOrderBy('target.project_id')
      ->addOrderBy('mandate.sequence');
    if ($musicianId !== null) {
      $query->andWhere('mandate.musician_id = :musicianId')->setParameter('musicianId', $musicianId);
    }
    if ($projectId !== null) {
      $query->andWhere('target.project_id = :projectId')->setParameter('projectId', $projectId);
    }
    return $this->lockQuery($query, $locking)->fetchAllAssociative();
  }

  /**
   * @param array $candidate
   * @param bool $locking
   *
   * @return null|string
   */
  private function checkSource(array $candidate, bool $locking): ?string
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
      $query = $this->connection->createQueryBuilder()
        ->select('parent_id', 'type')
        ->from('DatabaseStorageDirEntries')
        ->where('id = :entryId')
        ->setParameter('entryId', $entryId);
      $entry = $this->lockQuery($query, $locking)->fetchAssociative();
      if (!$entry || $entry['parent_id'] === null || ($entryId !== (int)$candidate['entry_id'] && $entry['type'] !== 'folder')) {
        return 'broken-source-tree';
      }
      $entryId = (int)$entry['parent_id'];
    }
    $query = $this->connection->createQueryBuilder()
      ->select('1')
      ->from('EncryptedFileOwners')
      ->where('encrypted_file_id = :fileId')
      ->andWhere('musician_id = :musicianId')
      ->setParameter('fileId', $candidate['file_id'])
      ->setParameter('musicianId', $candidate['musician_id']);
    if (!$this->lockQuery($query, $locking)->fetchOne()) {
      return 'missing-file-ownership';
    }
    return null;
  }

  /**
   * @param array $candidate
   * @param bool $locking
   *
   * @return array
   */
  private function checkDestination(array $candidate, bool $locking): array
  {
    if ($candidate['storage_id'] === null) {
      if (!$this->validName($candidate['project_name']) || !$this->validName($candidate['user_id_slug'])) {
        return ['status' => 'blocked', 'reason' => 'invalid-target-storage-id'];
      }
      $storageId = 'project/participant/' . $candidate['project_name'] . '/' . $candidate['user_id_slug'] . '/';
      $query = $this->connection->createQueryBuilder()
        ->select('id')->from('DatabaseStorages')
        ->where('storage_id = :storageId')->setParameter('storageId', $storageId);
      if ($this->lockQuery($query, $locking)->fetchOne()) {
        return ['status' => 'blocked', 'reason' => 'unattached-target-storage'];
      }
      return ['status' => 'planned', 'reason' => 'missing-participant-storage'];
    }
    if ($candidate['root_id'] === null || !$this->validRoot((int)$candidate['root_id'], $locking)) {
      return ['status' => 'blocked', 'reason' => 'invalid-target-root'];
    }
    $parentId = (int)$candidate['root_id'];
    foreach ([[$this->folderName, 'folder'], [$candidate['name'], 'file']] as [$name, $type]) {
      $query = $this->connection->createQueryBuilder()
        ->select('id', 'type', 'file_id')
        ->from('DatabaseStorageDirEntries')
        ->where('parent_id = :parentId')
        ->andWhere('name = :name')
        ->setParameter('parentId', $parentId)
        ->setParameter('name', $name);
      $entries = $this->lockQuery($query, $locking)->fetchAllAssociative();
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
   * @param bool $locking
   *
   * @return bool
   */
  private function validRoot(int $rootId, bool $locking): bool
  {
    $query = $this->connection->createQueryBuilder()
      ->select('type', 'parent_id')->from('DatabaseStorageDirEntries')
      ->where('id = :rootId')->setParameter('rootId', $rootId);
    $root = $this->lockQuery($query, $locking)->fetchAssociative();
    $query = $this->connection->createQueryBuilder()
      ->select('participant.musician_id')
      ->from('ProjectParticipants', 'participant')
      ->innerJoin('participant', 'DatabaseStorages', 'storage', 'storage.id = participant.database_documents_id')
      ->where('storage.root_id = :rootId')
      ->setParameter('rootId', $rootId);
    $participants = $this->lockQuery($query, $locking)->fetchAllAssociative();
    return $root && $root['type'] === 'folder' && $root['parent_id'] === null && count($participants) === 1;
  }

  /**
   * @param QueryBuilder $query
   * @param bool $locking
   *
   * @return QueryBuilder
   */
  private function lockQuery(QueryBuilder $query, bool $locking): QueryBuilder
  {
    return $locking ? $query->forUpdate() : $query;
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
