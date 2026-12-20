<?php
/**
 * CAFEVDB -- Orchestra Management App.
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @copyright 2026 Claus-Justus Heine
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Integration;

use DateTimeImmutable;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

use OCA\CAFEVDB\Common\Transliterator;
use OCA\CAFEVDB\Database\EntityManager;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities\EncryptedFile;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities;
use OCA\CAFEVDB\Service\ClubMemberMandateService;
use OCA\CAFEVDB\Service\MusicianService;
use OCA\CAFEVDB\Service\ParticipantFileAuditService;
use OCA\CAFEVDB\Service\ParticipantFileRepairService;
use OCA\CAFEVDB\Service\ProjectParticipantFieldsService;
use OCA\CAFEVDB\Service\ProjectService;
use OCA\CAFEVDB\PageRenderer\DatabaseTables;
use OCA\CAFEVDB\Settings\ConfigConstants;
use OCA\CAFEVDB\Storage\Database\ProjectParticipantsStorage;
use OCA\CAFEVDB\Storage\UserStorage;
use OCA\CAFEVDB\Tests\Unit\Database\Doctrine\ORM\Entities\EntityGeneratorTrait;
use OCA\CAFEVDB\Tests\Unit\Maintenance\Migrations\SetupMigrationTrait;
use OCA\CAFEVDB\Tests\Unit\Service\SetupCalendarBackendTrait;

/** Exercise audit queries and ORM repairs against the migrated MariaDB schema. */
#[CoversNothing]
class ParticipantFileAuditServiceTest extends TestCase
{
  use EntityGeneratorTrait;
  use SetupMigrationTrait;
  use SetupCalendarBackendTrait;

  /** @return void */
  public function testSoftDeletingInUseClubParticipantPreservesDocuments(): void
  {
    $this->generateCalendarBackend();
    $this->applyMigrations('latest');
    $config = $this->mockProvider->getConfigService();
    $previousClubProject = $config->getConfigValue(ConfigConstants::CLUB_MEMBER_PROJECT_ID_KEY, 0);
    try {
      $this->generateProjectParticipant(persist: true, now: new DateTimeImmutable('2099-01-01'), delete: false);
      self::assertTrue($config->setConfigValue(ConfigConstants::CLUB_MEMBER_PROJECT_ID_KEY, $this->project->getId()));
      $payment = $this->generateCompositePayment(persist: true);
      $datum = $this->generateReceivable(persist: true);
      self::assertFalse($this->participant->unused());

      $projectService = new ProjectService(
        configService: $config,
        entityManager: $this->entityManager,
        eventDispatcher: $this->mockProvider->getEventDispatcher(),
        musicianService: $this->appContainer->get(MusicianService::class),
        participantFieldsService: $this->appContainer->get(ProjectParticipantFieldsService::class),
        transliterator: $this->appContainer->get(Transliterator::class),
        userStorage: $this->appContainer->get(UserStorage::class),
      );
      $this->mockProvider->registerClassInstance(ProjectService::class, $projectService, global: true);

      $mandate = (new Entities\SepaDebitMandate)
        ->setMusician($this->musician)
        ->setProject($this->project)
        ->setSepaBankAccount($this->musician->getSepaBankAccounts()->first())
        ->setMandateReference('SOFT-DELETE')
        ->setSequence(1)
        ->setNonRecurring(false)
        ->setMandateDate('2099-01-01');
      $mandateFile = new EncryptedFile('mandate.pdf', 'signed mandate', 'application/pdf', $this->musician);
      $supportFile = new EncryptedFile('support.pdf', 'supporting document', 'application/pdf', $this->musician);
      $this->entityManager->beginTransaction();
      $this->entityManager->persist($mandate);
      $this->entityManager->persist($mandateFile);
      $this->entityManager->persist($supportFile);
      $storage = new ProjectParticipantsStorage(['configService' => $config, 'participant' => $this->participant]);
      $mandateEntry = $storage->addDebitMandate($mandate, $mandateFile, flush: false);
      self::assertNotNull($mandateEntry);
      $mandate->setWrittenMandate($mandateEntry);
      $root = $this->participant->getDatabaseDocuments()->getRoot();
      $supportFolder = $root->addSubFolder('Supporting');
      $supportEntry = $supportFolder->addDocument($supportFile);
      self::assertNotNull($supportEntry);
      $datum->setSupportingDocument($supportEntry);
      $this->entityManager->persist($supportFolder);
      $this->entityManager->persist($supportEntry);
      $this->entityManager->flush();
      $this->entityManager->commit();

      $projectId = $this->project->getId();
      $musicianId = $this->musician->getId();
      $storageId = $this->participant->getDatabaseDocuments()->getId();
      $rootId = $root->getId();
      $mandateEntryId = $mandateEntry->getId();
      $mandateFolderName = $mandateEntry->getParent()->getName();
      $mandateEntryName = $mandateEntry->getName();
      $supportEntryId = $supportEntry->getId();
      $fileIds = [$mandateFile->getId(), $supportFile->getId()];
      $paymentId = $payment->getId();
      $audit = new ParticipantFileAuditService($this->entityManager->getConnection(), $projectId);
      $findingsForFiles = static fn(array $report): array => array_values(array_filter(
        $report['findings'],
        static fn(array $finding): bool => in_array($finding['file_id'] ?? null, $fileIds, true),
      ));
      self::assertSame([], $findingsForFiles($audit->audit()));

      $projectService->deleteProjectParticipant($this->participant);
      self::assertNotContains($supportFile, Entities\DatabaseStorageFile::getOrphans());
      $mandateEntryName = 'retained-mandate.pdf';
      $this->entityManager->beginTransaction();
      $mandateEntry->setName($mandateEntryName);
      $this->entityManager->flush();
      $this->entityManager->commit();
      $this->entityManager->clear();

      $filterState = $this->entityManager->setFilterEnabled(EntityManager::SOFT_DELETEABLE_FILTER, false);
      try {
        $participant = $this->entityManager->find(Entities\ProjectParticipant::class, [
          'project' => $projectId,
          'musician' => $musicianId,
        ]);
        self::assertNotNull($participant);
        self::assertNotNull($participant->getDeleted());
        self::assertSame($storageId, $participant->getDatabaseDocuments()->getId());
        $root = $participant->getDatabaseDocuments()->getRoot();
        self::assertSame($rootId, $root->getId());
        $this->assertDocumentInFolder($root, $mandateFolderName, $mandateEntryName, $mandateEntryId, $fileIds[0], 'signed mandate');
        $this->assertDocumentInFolder($root, 'Supporting', 'support.pdf', $supportEntryId, $fileIds[1], 'supporting document');
        self::assertNotNull($this->entityManager->find(Entities\CompositePayment::class, $paymentId));
        $references = array_values(array_filter(
          $audit->documentReferences(),
          static fn(array $reference): bool => (int)$reference['musician_id'] === $musicianId
            && (int)$reference['project_id'] === $projectId
            && in_array((int)$reference['entry_id'], [$mandateEntryId, $supportEntryId], true),
        ));
        self::assertEqualsCanonicalizing(['debit-mandate', 'participant-field-support'], array_column($references, 'source'));
        self::assertSame([], $findingsForFiles($audit->audit()));
      } finally {
        $this->entityManager->setFilterEnabled(EntityManager::SOFT_DELETEABLE_FILTER, $filterState);
      }
    } finally {
      Entities\DatabaseStorageFile::clearOrphans();
      $config->setConfigValue(ConfigConstants::CLUB_MEMBER_PROJECT_ID_KEY, $previousClubProject);
      $this->unapplyMigrations();
    }
  }

  /** @return void */
  public function testHardDeletingUnusedParticipantRemovesStorageAndFieldData(): void
  {
    $this->generateCalendarBackend();
    $this->applyMigrations('latest');
    try {
      $this->generateProjectParticipant(persist: true, now: new DateTimeImmutable('2099-01-01'), delete: false);
      $datum = $this->generateReceivable(persist: true);
      self::assertTrue($this->participant->unused());
      self::assertTrue($datum->unused());

      $config = $this->mockProvider->getConfigService();
      $projectService = new ProjectService(
        configService: $config,
        entityManager: $this->entityManager,
        eventDispatcher: $this->mockProvider->getEventDispatcher(),
        musicianService: $this->appContainer->get(MusicianService::class),
        participantFieldsService: $this->appContainer->get(ProjectParticipantFieldsService::class),
        transliterator: $this->appContainer->get(Transliterator::class),
        userStorage: $this->appContainer->get(UserStorage::class),
      );
      $this->mockProvider->registerClassInstance(ProjectService::class, $projectService, global: true);

      $root = (new Entities\DatabaseStorageFolder)->setName('');
      $storage = (new Entities\DatabaseStorage)
        ->setStorageId('project/participant/' . $this->project->getName() . '/' . $this->musician->getUserIdSlug() . '/')
        ->setRoot($root);
      $root->setStorage($storage);
      $this->participant->setDatabaseDocuments($storage);
      $folder = $root->addSubFolder('Documents');
      $exclusiveFile = new EncryptedFile('support.pdf', 'support', 'application/pdf', $this->musician);
      $sharedFile = new EncryptedFile('shared.pdf', 'shared', 'application/pdf', $this->musician);
      $supportEntry = $folder->addDocument($exclusiveFile);
      $sharedEntry = $folder->addDocument($sharedFile);
      $otherRoot = (new Entities\DatabaseStorageFolder)->setName('other');
      $otherStorage = (new Entities\DatabaseStorage)
        ->setStorageId('integration/shared-file/' . bin2hex(random_bytes(8)))
        ->setRoot($otherRoot);
      $otherRoot->setStorage($otherStorage);
      $otherEntry = $otherRoot->addDocument($sharedFile);
      self::assertNotNull($supportEntry);
      self::assertNotNull($sharedEntry);
      self::assertNotNull($otherEntry);
      $datum->setSupportingDocument($supportEntry);

      $this->entityManager->beginTransaction();
      $this->entityManager->persist($root);
      $this->entityManager->persist($storage);
      $this->entityManager->persist($folder);
      $this->entityManager->persist($exclusiveFile);
      $this->entityManager->persist($sharedFile);
      $this->entityManager->persist($supportEntry);
      $this->entityManager->persist($sharedEntry);
      $this->entityManager->persist($otherRoot);
      $this->entityManager->persist($otherStorage);
      $this->entityManager->persist($otherEntry);
      $this->entityManager->flush();
      $this->entityManager->commit();

      $projectId = $this->project->getId();
      $musicianId = $this->musician->getId();
      $storageId = $storage->getId();
      $entryIds = [$root->getId(), $folder->getId(), $supportEntry->getId(), $sharedEntry->getId()];
      $exclusiveFileId = $exclusiveFile->getId();
      $sharedFileId = $sharedFile->getId();
      $otherEntryId = $otherEntry->getId();
      $otherStorageId = $otherStorage->getId();
      $connection = $this->entityManager->getConnection();
      self::assertSame(1, (int)$connection->fetchOne(
        'SELECT COUNT(*) FROM ProjectParticipantFieldsData WHERE project_id = ? AND musician_id = ? AND supporting_document_id = ?',
        [$projectId, $musicianId, $supportEntry->getId()],
      ));
      self::assertSame(1, (int)$connection->fetchOne('SELECT COUNT(*) FROM DatabaseStorages WHERE id = ?', [$storageId]));
      self::assertSame(4, (int)$connection->fetchOne(
        'SELECT COUNT(*) FROM DatabaseStorageDirEntries WHERE id IN (?, ?, ?, ?)',
        $entryIds,
      ));
      $this->entityManager->clear();

      $participant = $this->entityManager->find(Entities\ProjectParticipant::class, [
        'project' => $projectId,
        'musician' => $musicianId,
      ]);
      self::assertNotNull($participant);
      $projectService->deleteProjectParticipant($participant);
      $this->entityManager->clear();

      self::assertSame(0, (int)$connection->fetchOne(
        'SELECT COUNT(*) FROM ProjectParticipants WHERE project_id = ? AND musician_id = ?',
        [$projectId, $musicianId],
      ));
      self::assertSame(0, (int)$connection->fetchOne(
        'SELECT COUNT(*) FROM ProjectParticipantFieldsData WHERE project_id = ? AND musician_id = ?',
        [$projectId, $musicianId],
      ));
      self::assertSame(0, (int)$connection->fetchOne('SELECT COUNT(*) FROM DatabaseStorages WHERE id = ?', [$storageId]));
      self::assertSame(0, (int)$connection->fetchOne(
        'SELECT COUNT(*) FROM DatabaseStorageDirEntries WHERE id IN (?, ?, ?, ?)',
        $entryIds,
      ));
      self::assertNull($this->entityManager->find(Entities\EncryptedFile::class, $exclusiveFileId));
      $otherEntry = $this->entityManager->find(Entities\DatabaseStorageFile::class, $otherEntryId);
      self::assertNotNull($otherEntry);
      self::assertSame($sharedFileId, $otherEntry->getFile()->getId());
      self::assertSame('shared', $otherEntry->getData());
      self::assertNotNull($this->entityManager->find(Entities\DatabaseStorage::class, $otherStorageId));
      self::assertNotNull($this->entityManager->find(Entities\EncryptedFile::class, $sharedFileId));
      self::assertNotNull($this->entityManager->find(Entities\Project::class, $projectId));
      self::assertNotNull($this->entityManager->find(Entities\Musician::class, $musicianId));
    } finally {
      Entities\DatabaseStorageFile::clearOrphans();
      $this->unapplyMigrations();
    }
  }

  /** @return void */
  public function testRemovingFileEntriesCleansUpOnlyTheLastLink(): void
  {
    $this->generateCalendarBackend();
    $this->applyMigrations('latest');
    try {
      $this->generateProjectParticipant(persist: true, now: new DateTimeImmutable('2099-01-01'), delete: false);
      $root = (new Entities\DatabaseStorageFolder)->setName('');
      $file = new EncryptedFile('linked.txt', 'shared document', 'text/plain', $this->musician);
      $first = $root->addDocument($file, 'first.txt');
      $last = $root->addDocument($file, 'last.txt');
      self::assertNotNull($first);
      self::assertNotNull($last);
      $this->entityManager->beginTransaction();
      $this->entityManager->persist($root);
      $this->entityManager->persist($first);
      $this->entityManager->persist($last);
      $this->entityManager->flush();
      $this->entityManager->commit();
      $fileId = $file->getId();
      $lastId = $last->getId();

      $this->entityManager->beginTransaction();
      $this->entityManager->remove($first);
      $this->entityManager->flush();
      $this->entityManager->commit();
      $this->entityManager->clear();
      self::assertNotNull($this->entityManager->find(Entities\EncryptedFile::class, $fileId));

      $last = $this->entityManager->find(Entities\DatabaseStorageFile::class, $lastId);
      self::assertNotNull($last);
      $this->entityManager->beginTransaction();
      $this->entityManager->remove($last);
      $this->entityManager->flush();
      $this->entityManager->commit();
      $this->entityManager->clear();
      self::assertNull($this->entityManager->find(Entities\EncryptedFile::class, $fileId));
    } finally {
      Entities\DatabaseStorageFile::clearOrphans();
      $this->unapplyMigrations();
    }
  }

  /**
   * @param Entities\DatabaseStorageFolder $root
   * @param string $folderName
   * @param string $fileName
   * @param int $entryId
   * @param int $fileId
   * @param string $contents
   *
   * @return void
   */
  private function assertDocumentInFolder(
    Entities\DatabaseStorageFolder $root,
    string $folderName,
    string $fileName,
    int $entryId,
    int $fileId,
    string $contents,
  ): void {
    $folder = $root->getFolderByName($folderName);
    self::assertNotNull($folder);
    $entry = $folder->getFileByName($fileName);
    self::assertNotNull($entry);
    self::assertSame($entryId, $entry->getId());
    self::assertSame($fileId, $entry->getFile()->getId());
    self::assertGreaterThanOrEqual(1, $entry->getNumberOfLinks());
    self::assertSame($contents, $entry->getData());
  }

  /** @return void */
  public function testClubMandateLinksForNewAndExistingParticipants(): void
  {
    $this->generateCalendarBackend();
    $this->applyMigrations('latest');
    $config = $this->mockProvider->getConfigService();
    $mandateService = $this->mockProvider->getClubMemberMandateService();
    self::assertSame($mandateService, $this->mockProvider->getAppContainer()->get(ClubMemberMandateService::class));
    $previousClubProject = $config->getConfigValue(ConfigConstants::CLUB_MEMBER_PROJECT_ID_KEY, 0);
    try {
      $this->generateProjectParticipant(persist: true, now: new DateTimeImmutable('2099-01-01'), delete: false);
      self::assertTrue($config->setConfigValue(ConfigConstants::CLUB_MEMBER_PROJECT_ID_KEY, $this->project->getId()));

      $oldProject = (new Entities\Project)->setId(2147483000)->setName('MandateOld2099')->setYear(2099);
      $oldParticipant = new Entities\ProjectParticipant(musician: $this->musician, project: $oldProject);
      $this->entityManager->beginTransaction();
      $this->entityManager->persist($oldProject);
      $this->entityManager->persist($oldParticipant);
      $this->entityManager->flush();
      $this->entityManager->commit();

      $mandate = (new Entities\SepaDebitMandate)
        ->setMusician($this->musician)
        ->setProject($this->project)
        ->setSepaBankAccount($this->musician->getSepaBankAccounts()->first())
        ->setMandateReference('CLUB-RECONCILE')
        ->setSequence(1)
        ->setNonRecurring(false)
        ->setMandateDate('2099-01-01');
      $file = new EncryptedFile('mandate', 'signed mandate', 'application/octet-stream', $this->musician);
      $this->entityManager->beginTransaction();
      $this->entityManager->persist($file);
      $this->entityManager->persist($mandate);
      $storage = new ProjectParticipantsStorage(['configService' => $config, 'participant' => $this->participant]);
      $source = $storage->addDebitMandate($mandate, $file, flush: false);
      $mandate->setWrittenMandate($source);
      $this->entityManager->flush();
      $this->entityManager->commit();

      $newProject = (new Entities\Project)->setId(2147483001)->setName('MandateNew2099')->setYear(2099);
      $newParticipant = new Entities\ProjectParticipant(musician: $this->musician, project: $newProject);
      $this->entityManager->beginTransaction();
      $this->entityManager->persist($newProject);
      $this->entityManager->persist($newParticipant);
      $this->entityManager->flush();
      $this->entityManager->commit();

      self::assertSame(2, (int)$this->entityManager->getConnection()->fetchOne(
        'SELECT COUNT(*) FROM DatabaseStorageDirEntries WHERE file_id = ?',
        [$file->getId()],
      ));
      $report = $mandateService->reconcileClubMandates();
      self::assertSame(['unchanged' => 2, 'planned' => 1], $report['summary']);
      self::assertSame(['unchanged' => 2, 'applied' => 1], $mandateService->reconcileClubMandates(true)['summary']);
      self::assertSame(['unchanged' => 3], $mandateService->reconcileClubMandates(true)['summary']);
      self::assertSame($source->getId(), $mandate->getWrittenMandate()->getId());
      self::assertSame(3, (int)$this->entityManager->getConnection()->fetchOne(
        'SELECT COUNT(*) FROM DatabaseStorageDirEntries WHERE file_id = ?',
        [$file->getId()],
      ));
    } finally {
      $config->setConfigValue(ConfigConstants::CLUB_MEMBER_PROJECT_ID_KEY, $previousClubProject);
      $this->unapplyMigrations();
    }
  }

  /** @return void */
  public function testBlockedClubMandateReconciliationRollsBackEarlierLink(): void
  {
    $this->generateCalendarBackend();
    $this->applyMigrations('latest');
    $config = $this->mockProvider->getConfigService();
    $mandateService = $this->mockProvider->getClubMemberMandateService();
    $previousClubProject = $config->getConfigValue(ConfigConstants::CLUB_MEMBER_PROJECT_ID_KEY, 0);
    try {
      $this->generateProjectParticipant(persist: true, now: new DateTimeImmutable('2099-01-01'), delete: false);
      self::assertTrue($config->setConfigValue(ConfigConstants::CLUB_MEMBER_PROJECT_ID_KEY, $this->project->getId()));
      $targetProject = (new Entities\Project)->setId(2147483002)->setName('MandateRollback2099')->setYear(2099);
      $target = new Entities\ProjectParticipant(musician: $this->musician, project: $targetProject);
      $this->entityManager->beginTransaction();
      $this->entityManager->persist($targetProject);
      $this->entityManager->persist($target);
      $this->entityManager->flush();
      $this->entityManager->commit();

      $this->entityManager->beginTransaction();
      $sourceStorage = new ProjectParticipantsStorage(['configService' => $config, 'participant' => $this->participant]);
      $files = [];
      $sources = [];
      foreach ([1, 2] as $sequence) {
        $mandate = (new Entities\SepaDebitMandate)
          ->setMusician($this->musician)
          ->setProject($this->project)
          ->setSepaBankAccount($this->musician->getSepaBankAccounts()->first())
          ->setMandateReference('ROLLBACK-' . $sequence)
          ->setSequence($sequence)
          ->setNonRecurring(false)
          ->setMandateDate('2099-01-01');
        $file = new EncryptedFile('mandate' . $sequence, 'signed mandate', 'application/octet-stream', $this->musician);
        $this->entityManager->persist($file);
        $this->entityManager->persist($mandate);
        $source = $sourceStorage->addDebitMandate($mandate, $file, flush: false);
        self::assertNotNull($source);
        $mandate->setWrittenMandate($source);
        $files[] = $file;
        $sources[] = $source;
      }
      $conflictingFile = new EncryptedFile('conflict', 'conflicting file', 'application/octet-stream', $this->musician);
      $this->entityManager->persist($conflictingFile);
      $this->entityManager->flush();
      $musicianId = $this->musician->getId();
      $targetProjectId = $targetProject->getId();
      $sourceName = $sources[1]->getName();
      $conflictingFileId = $conflictingFile->getId();
      $this->entityManager->clear();
      $target = $this->entityManager->find(Entities\ProjectParticipant::class, [
        'musician' => $musicianId,
        'project' => $targetProjectId,
      ]);
      self::assertNotNull($target);
      $conflictingFile = $this->entityManager->find(EncryptedFile::class, $conflictingFileId);
      self::assertNotNull($conflictingFile);
      $targetRoot = (new Entities\DatabaseStorageFolder)->setName('');
      $storageId = 'project/participant/' . $targetProject->getName() . '/' . $this->musician->getUserIdSlug() . '/';
      $targetStorage = (new Entities\DatabaseStorage)->setStorageId($storageId)->setRoot($targetRoot);
      $targetRoot->setStorage($targetStorage);
      $target->setDatabaseDocuments($targetStorage);
      $targetFolder = $targetRoot->addSubFolder($this->mockProvider->getL10N()->t('DebitMandates'));
      $conflictingEntry = $targetFolder->addDocument($conflictingFile, $sourceName);
      $this->entityManager->persist($targetRoot);
      $this->entityManager->persist($targetStorage);
      $this->entityManager->persist($targetFolder);
      $this->entityManager->persist($conflictingEntry);
      $this->entityManager->flush();
      $this->entityManager->commit();

      $connection = $this->entityManager->getConnection();
      $fileId = $files[0]->getId();
      self::assertSame($targetStorage->getId(), (int)$connection->fetchOne(
        'SELECT database_documents_id FROM ProjectParticipants WHERE musician_id = ? AND project_id = ?',
        [$musicianId, $targetProjectId],
      ));
      self::assertSame(1, (int)$connection->fetchOne('SELECT COUNT(*) FROM DatabaseStorageDirEntries WHERE file_id = ?', [$fileId]));
      $preview = $mandateService->reconcileClubMandates(false, $target);
      self::assertSame(['planned' => 1, 'blocked' => 1], $preview['summary'], json_encode($preview, JSON_THROW_ON_ERROR));
      try {
        $mandateService->reconcileClubMandates(true, $target);
        self::fail('Blocked automatic reconciliation must fail.');
      } catch (RuntimeException $exception) {
        $prefix = 'Club mandate links could not be synchronized: ';
        self::assertStringStartsWith($prefix, $exception->getMessage());
        $report = json_decode(substr($exception->getMessage(), strlen($prefix)), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['applied' => 1, 'blocked' => 1], $report['summary'], json_encode($report, JSON_THROW_ON_ERROR));
      }
      self::assertSame(1, (int)$connection->fetchOne('SELECT COUNT(*) FROM DatabaseStorageDirEntries WHERE file_id = ?', [$fileId]));
      self::assertFalse($connection->isTransactionActive());
    } finally {
      $config->setConfigValue(ConfigConstants::CLUB_MEMBER_PROJECT_ID_KEY, $previousClubProject);
      $this->unapplyMigrations();
    }
  }

  /** @return void */
  public function testEncryptionDiagnosticsReadBinarySealMetadata(): void
  {
    $this->generateCalendarBackend();
    $this->applyMigrations('latest');
    try {
      $this->generateProjectParticipant(persist: true, now: new DateTimeImmutable('2099-01-01'), delete: false);
      $userId = $this->musician->getUserIdSlug();
      $file = new EncryptedFile('audit-test', 'initial', 'application/octet-stream', $this->musician);
      $this->entityManager->beginTransaction();
      $this->entityManager->persist($file);
      $this->entityManager->flush();
      $this->entityManager->commit();

      $connection = $this->entityManager->getConnection();
      $service = new ParticipantFileAuditService($connection, 0);
      $status = static fn(string $id): array => [
        'user_exists' => true,
        'logged_in' => true,
        'public_key_present' => true,
        'private_key_present' => true,
      ];
      foreach ([
        ["00000004|\0xyz|" . $userId . ':secret-key', 'sealed', true],
        ["00000004|\0xyz!$userId:secret-key", 'invalid-seal', null],
        ['00000004|x', 'invalid-seal', null],
      ] as [$data, $expectedStatus, $expectedRecipient]) {
        $connection->executeStatement('UPDATE FileData SET data = ? WHERE file_id = ?', [$data, $file->getId()]);
        $report = $service->audit(includeFileNames: true, includeFieldNames: true, userStatus: $status);
        $diagnostics = array_values(array_filter(
          $report['encryption_diagnostics'],
          static fn(array $diagnostic): bool => $diagnostic['file_id'] === $file->getId(),
        ));
        self::assertCount(1, $diagnostics);
        self::assertSame($expectedStatus, $diagnostics[0]['seal_status']);
        self::assertSame($expectedRecipient, $diagnostics[0]['recipient_present']);
        self::assertStringNotContainsString('secret-key', json_encode($report, JSON_THROW_ON_ERROR));
        self::assertSame($data, $connection->fetchOne('SELECT data FROM FileData WHERE file_id = ?', [$file->getId()]));
      }
    } finally {
      $this->unapplyMigrations();
    }
  }

  /** @return void */
  public function testRepairMovesOrphanEntryThroughOrmAndRecordsCacheChanges(): void
  {
    $this->generateCalendarBackend();
    $this->applyMigrations('latest');
    try {
      $this->generateProjectParticipant(persist: true, now: new DateTimeImmutable('2099-01-01'), delete: false);
      $connection = $this->entityManager->getConnection();
      $storageId = 'integration/participant-repair/' . bin2hex(random_bytes(8));
      $participantRoot = (new Entities\DatabaseStorageFolder)->setName('');
      $storage = (new Entities\DatabaseStorage)->setStorageId($storageId)->setRoot($participantRoot);
      $participantRoot->setStorage($storage);
      $this->participant->setDatabaseDocuments($storage);
      $mandatesFolder = $this->mockProvider->getL10N()->t('DebitMandates');

      $orphanRoot = (new Entities\DatabaseStorageFolder)->setName('orphan');
      $file = new EncryptedFile('mandate.pdf', 'signed mandate', 'application/pdf', $this->musician);
      $orphanEntry = $orphanRoot->addDocument($file);
      $mandate = (new Entities\SepaDebitMandate)
        ->setMusician($this->musician)
        ->setProject($this->project)
        ->setSepaBankAccount($this->musician->getSepaBankAccounts()->first())
        ->setMandateReference('REVOKED-REPAIR')
        ->setSequence(1)
        ->setNonRecurring(false)
        ->setMandateDate('2099-01-01')
        ->setDeleted(new DateTimeImmutable('2000-01-01'))
        ->setWrittenMandate($orphanEntry);
      $this->entityManager->persist($storage);
      $this->entityManager->persist($participantRoot);
      $this->entityManager->persist($orphanRoot);
      $this->entityManager->persist($mandate);
      $this->entityManager->flush();
      $orphanEntryId = $orphanEntry->getId();
      $participantRootId = $participantRoot->getId();

      $service = new ParticipantFileRepairService(
        $connection,
        0,
        fn(array $finding): array => [$mandatesFolder],
        function(int $rootId, array $folders, string $fileName, int $fileId, ?int $moveEntryId): int {
          $folder = $this->entityManager->find(Entities\DatabaseStorageFolder::class, $rootId);
          if ($folder === null) {
            throw new RuntimeException('The participant storage root disappeared during test repair.');
          }
          foreach ($folders as $name) {
            $folder = $folder->addSubFolder($name);
            $this->entityManager->persist($folder);
          }
          if ($moveEntryId !== null) {
            $entry = $this->entityManager->find(Entities\DatabaseStorageFile::class, $moveEntryId);
            if (!$entry instanceof Entities\DatabaseStorageFile || $entry->getFile()?->getId() !== $fileId) {
              throw new RuntimeException('The source file entry disappeared during test repair.');
            }
            $entry->setParent($folder);
          } else {
            $fileEntity = $this->entityManager->find(Entities\EncryptedFile::class, $fileId);
            if ($fileEntity === null) {
              throw new RuntimeException('The encrypted file disappeared during test repair.');
            }
            $entry = $folder->addDocument($fileEntity, $fileName);
          }
          if (!$entry instanceof Entities\DatabaseStorageFile) {
            throw new RuntimeException('The ORM did not create the participant file entry.');
          }
          $this->entityManager->persist($entry);
          $this->entityManager->flush();
          return (int)$entry->getId();
        },
      );
      $report = $service->repair();

      self::assertSame([], $report['remaining']['findings']);
      self::assertSame(
        $orphanEntryId,
        (int)$connection->fetchOne('SELECT written_mandate_id FROM SepaDebitMandates WHERE sequence = ?', [1]),
      );
      self::assertSame(1, (int)$connection->fetchOne(
        'SELECT COUNT(*) FROM DatabaseStorageDirEntries WHERE file_id = ?',
        [$file->getId()],
      ));
      $deleted = $connection->fetchOne('SELECT deleted FROM SepaDebitMandates WHERE sequence = ?', [1]);
      self::assertSame('2000-01-01', (new DateTimeImmutable((string)$deleted))->format('Y-m-d'));
      $paths = $connection->fetchFirstColumn(
        'SELECT path FROM ' . DatabaseTables::DATABASE_STORAGE_CACHE_CHANGES_TABLE . ' WHERE storage_id = ?',
        [$storageId],
      );
      self::assertContains($mandatesFolder . '/mandate.pdf', $paths);
      self::assertNull($connection->fetchOne(
        'SELECT old_path FROM ' . DatabaseTables::DATABASE_STORAGE_CACHE_CHANGES_TABLE . ' WHERE storage_id = ? AND path = ?',
        [$storageId, $mandatesFolder . '/mandate.pdf'],
      ));
      self::assertSame(
        1,
        (int)$connection->fetchOne(
          'SELECT COUNT(*) FROM DatabaseStorageDirEntries WHERE id = ? AND parent_id IS NOT NULL',
          [(int)$connection->fetchOne('SELECT written_mandate_id FROM SepaDebitMandates WHERE sequence = ?', [1])],
        ),
      );
      self::assertNotSame(0, $participantRootId);
    } finally {
      $this->unapplyMigrations();
    }
  }
}
