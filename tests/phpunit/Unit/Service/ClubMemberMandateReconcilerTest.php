<?php
/**
 * CAFEVDB -- Orchestra Management App.
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @copyright 2026 Claus-Justus Heine
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Unit\Service;

use RuntimeException;

use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;

use OCA\RotDrop\Tests\DatabaseProvider;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities;
use OCA\CAFEVDB\Database\EntityManager;
use OCA\CAFEVDB\Service\ClubMemberMandateService;
use OCA\CAFEVDB\Service\ClubMemberMandateReconciler;
use OCA\CAFEVDB\Service\ConfigService;
use OCA\CAFEVDB\Storage\Database\DatabaseStorageNodeNameTrait;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Connection;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\DriverManager;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Platforms\Exception\NotSupported;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Platforms\MySQLPlatform;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Query\QueryBuilder;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Result;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Tools\DsnParser;
use OCP\IL10N;

/** Exercise metadata classification and transactional repair against MariaDB. */
#[Attributes\CoversClass(ClubMemberMandateReconciler::class)]
#[Attributes\CoversClass(ClubMemberMandateService::class)]
#[Attributes\UsesTrait(DatabaseStorageNodeNameTrait::class)]
class ClubMemberMandateReconcilerTest extends TestCase
{
  private Connection $connection;
  private ClubMemberMandateReconciler $service;
  private int $writes = 0;

  /** {@inheritdoc} */
  protected function setUp(): void
  {
    $databaseProvider = \OCP\Server::get(DatabaseProvider::class);
    if (!$databaseProvider->getDatabaseConfig()) {
      $databaseProvider->startServer();
    }
    $config = $databaseProvider->getDatabaseConfig();
    if ($config === null) {
      throw new RuntimeException('The test database server did not start.');
    }
    $params = [
      'driver' => 'pdo_mysql',
      'dbname' => $config->databaseName,
      'host' => $config->databaseServer,
      'user' => $config->databaseUser,
      'password' => $config->databasePassword,
    ];
    if (str_contains($params['host'], '://')) {
      $params = array_merge($params, (new DsnParser())->parse($params['host']));
    }
    $this->connection = DriverManager::getConnection($params);
    foreach ([
      'CREATE TEMPORARY TABLE Musicians (id INTEGER PRIMARY KEY, deleted TEXT, user_id_slug TEXT)',
      'CREATE TEMPORARY TABLE Projects (id INTEGER PRIMARY KEY, deleted TEXT, name TEXT)',
      'CREATE TEMPORARY TABLE ProjectParticipants (musician_id INTEGER, project_id INTEGER, deleted TEXT, database_documents_id INTEGER)',
      'CREATE TEMPORARY TABLE DatabaseStorages (id INTEGER PRIMARY KEY AUTO_INCREMENT, root_id INTEGER, storage_id TEXT)',
      'CREATE TEMPORARY TABLE DatabaseStorageDirEntries (id INTEGER PRIMARY KEY AUTO_INCREMENT, parent_id INTEGER, name VARCHAR(256), type TEXT, file_id INTEGER, UNIQUE(parent_id, name))',
      'CREATE TEMPORARY TABLE Files (id INTEGER PRIMARY KEY, type TEXT)',
      'CREATE TEMPORARY TABLE EncryptedFileOwners (encrypted_file_id INTEGER, musician_id INTEGER)',
      'CREATE TEMPORARY TABLE SepaDebitMandates (sequence INTEGER, musician_id INTEGER, project_id INTEGER, written_mandate_id INTEGER, deleted TEXT)',
      "INSERT INTO Musicians VALUES (10, NULL, 'musician')",
      "INSERT INTO Projects VALUES (20, NULL, 'club'), (30, NULL, 'project')",
      'INSERT INTO ProjectParticipants VALUES (10, 20, NULL, 1), (10, 30, NULL, 2)',
      "INSERT INTO DatabaseStorages VALUES (1, 100, 'project/participant/club/musician/'),
       (2, 200, 'project/participant/project/musician/')",
      "INSERT INTO DatabaseStorageDirEntries VALUES (100, NULL, '', 'folder', NULL),
       (101, 100, 'DebitMandates', 'folder', NULL), (102, 101, 'mandate.pdf', 'file', 1),
       (200, NULL, '', 'folder', NULL)",
      "INSERT INTO Files VALUES (1, 'encrypted')",
      'INSERT INTO EncryptedFileOwners VALUES (1, 10)',
      'INSERT INTO SepaDebitMandates VALUES (1, 10, 20, 102, NULL)',
    ] as $sql) {
      $this->connection->executeStatement($sql);
    }
    $this->service = new ClubMemberMandateReconciler($this->connection, 20, 'DebitMandates', $this->createLink(...));
  }

  /** {@inheritdoc} */
  protected function tearDown(): void
  {
    $this->connection->close();
  }

  /** @return void */
  public function testAuditIsReadOnlyAndIncludesParticipantsWithoutStorage(): void
  {
    $this->connection->executeStatement('DELETE FROM DatabaseStorages WHERE id = 2');
    $this->connection->executeStatement('UPDATE ProjectParticipants SET database_documents_id = NULL WHERE project_id = 30');
    $before = $this->snapshot();
    $report = $this->service->reconcile();
    self::assertSame(['unchanged' => 1, 'planned' => 1], $report['summary']);
    self::assertSame('missing-participant-storage', $report['links'][1]['reason']);
    self::assertSame(0, $this->writes);
    self::assertSame($before, $this->snapshot());
    self::assertStringNotContainsString('mandate.pdf', json_encode($report, JSON_THROW_ON_ERROR));
  }

  /** @return void */
  public function testServiceUsesConfiguredProjectAndLocalizedStorageNameAtCallTime(): void
  {
    $this->connection->executeStatement(
      "INSERT INTO DatabaseStorageDirEntries VALUES (201, 200, 'localized-mandates', 'folder', NULL),
       (202, 201, 'mandate.pdf', 'file', 1)",
    );
    $config = $this->createStub(ConfigService::class);
    $clubProjectId = 20;
    $config->method('getConfigValue')->willReturnCallback(static function() use (&$clubProjectId): int {
      return $clubProjectId;
    });
    $l10n = $this->createStub(IL10N::class);
    $l10n->method('t')->willReturn('localized-mandates');
    $config->method('getAppL10n')->willReturn($l10n);
    $entityManager = $this->createStub(EntityManager::class);
    $entityManager->method('getConnection')->willReturn($this->connection);
    $service = new ClubMemberMandateService($config, $entityManager);

    self::assertSame(['planned' => 1, 'unchanged' => 1], $service->reconcileClubMandates()['summary']);
    $this->connection->executeStatement("UPDATE DatabaseStorageDirEntries SET name = 'localized-mandates' WHERE id = 101");
    self::assertSame(['unchanged' => 2], $service->reconcileClubMandates()['summary']);
    $clubProjectId = 0;
    self::assertSame(['summary' => [], 'links' => []], $service->reconcileClubMandates());
  }

  /** @return void */
  public function testServiceRollsBackBlockedAutomaticReconciliation(): void
  {
    $this->connection->executeStatement(
      "INSERT INTO DatabaseStorageDirEntries VALUES (201, 200, 'DebitMandates', 'file', 1)",
    );
    $config = $this->createStub(ConfigService::class);
    $config->method('getConfigValue')->willReturn(20);
    $l10n = $this->createStub(IL10N::class);
    $l10n->method('t')->willReturn('DebitMandates');
    $config->method('getAppL10n')->willReturn($l10n);
    $entityManager = $this->createMock(EntityManager::class);
    $entityManager->method('getConnection')->willReturn($this->connection);
    $entityManager->expects(self::once())->method('beginTransaction')->willReturnCallback($this->connection->beginTransaction(...));
    $entityManager->expects(self::once())->method('rollback')->willReturnCallback($this->connection->rollBack(...));
    $entityManager->expects(self::never())->method('commit');
    $entityManager->expects(self::never())->method('flush');
    $musician = $this->createStub(Entities\Musician::class);
    $musician->method('getId')->willReturn(10);
    $project = $this->createStub(Entities\Project::class);
    $project->method('getId')->willReturn(30);
    $participant = $this->createStub(Entities\ProjectParticipant::class);
    $participant->method('getMusician')->willReturn($musician);
    $participant->method('getProject')->willReturn($project);
    $service = new ClubMemberMandateService($config, $entityManager);
    $before = $this->snapshot();
    try {
      $service->reconcileClubMandates(true, $participant);
      self::fail('Blocked automatic reconciliation must fail.');
    } catch (RuntimeException $exception) {
      self::assertStringContainsString('Club mandate links could not be synchronized:', $exception->getMessage());
    }
    self::assertFalse($this->connection->isTransactionActive());
    self::assertSame($before, $this->snapshot());
  }

  /** @return void */
  public function testRepairCreatesMissingStorageAndRetainsRevokedCanonicalHardcopy(): void
  {
    $this->connection->executeStatement('DELETE FROM DatabaseStorages WHERE id = 2');
    $this->connection->executeStatement('UPDATE ProjectParticipants SET database_documents_id = NULL WHERE project_id = 30');
    $this->connection->executeStatement("UPDATE SepaDebitMandates SET deleted = '2000-01-01'");
    $report = $this->service->reconcile(true);
    self::assertSame(['unchanged' => 1, 'applied' => 1], $report['summary']);
    self::assertSame(102, (int)$this->connection->fetchOne('SELECT written_mandate_id FROM SepaDebitMandates'));
    self::assertSame('2000-01-01', $this->connection->fetchOne('SELECT deleted FROM SepaDebitMandates'));
    self::assertSame(2, (int)$this->connection->fetchOne('SELECT COUNT(*) FROM DatabaseStorageDirEntries WHERE file_id = 1'));
    $before = $this->snapshot();
    self::assertSame(['unchanged' => 2], $this->service->reconcile(true)['summary']);
    self::assertSame(1, $this->writes);
    self::assertSame($before, $this->snapshot());
  }

  /** @return void */
  public function testTargetRestrictionCoversReactivationWithoutTouchingOtherParticipants(): void
  {
    $this->connection->executeStatement("UPDATE ProjectParticipants SET deleted = '2000-01-01' WHERE project_id = 30");
    self::assertSame([], $this->service->reconcile(true, 10, 30)['links']);
    $this->connection->executeStatement('UPDATE ProjectParticipants SET deleted = NULL WHERE project_id = 30');
    self::assertSame(['applied' => 1], $this->service->reconcile(true, 10, 30)['summary']);
    self::assertSame(['unchanged' => 1], $this->service->reconcile(true, 10, 30)['summary']);
  }

  /** @return void */
  public function testUnattachedStorageIsReportedInsteadOfReused(): void
  {
    $this->connection->executeStatement('UPDATE ProjectParticipants SET database_documents_id = NULL WHERE project_id = 30');
    $before = $this->snapshot();
    $report = $this->service->reconcile(true, 10, 30);
    self::assertSame(['blocked' => 1], $report['summary']);
    self::assertSame('unattached-target-storage', $report['links'][0]['reason']);
    self::assertSame($before, $this->snapshot());
  }

  /** @return void */
  public function testMultipleMandatesAreLinkedWithoutFilteringRevokedOnes(): void
  {
    $this->connection->executeStatement('DELETE FROM DatabaseStorages WHERE id = 2');
    $this->connection->executeStatement('UPDATE ProjectParticipants SET database_documents_id = NULL WHERE project_id = 30');
    $this->connection->executeStatement("INSERT INTO Files VALUES (2, 'encrypted')");
    $this->connection->executeStatement('INSERT INTO EncryptedFileOwners VALUES (2, 10)');
    $this->connection->executeStatement("INSERT INTO DatabaseStorageDirEntries VALUES (103, 101, 'old.pdf', 'file', 2)");
    $this->connection->executeStatement("INSERT INTO SepaDebitMandates VALUES (2, 10, 20, 103, '2000-01-01')");
    self::assertSame(['applied' => 2], $this->service->reconcile(true, 10, 30)['summary']);
    self::assertSame(2, $this->writes);
  }

  /** @return void */
  public function testRepairAcceptsQuotedFileNames(): void
  {
    $name = "musician's mandate.pdf";
    $this->connection->update('DatabaseStorageDirEntries', ['name' => $name], ['id' => 102]);
    self::assertSame(['applied' => 1], $this->service->reconcile(true, 10, 30)['summary']);
    self::assertSame(['unchanged' => 1], $this->service->reconcile(true, 10, 30)['summary']);
    self::assertSame(2, (int)$this->connection->fetchOne(
      'SELECT COUNT(*) FROM DatabaseStorageDirEntries WHERE name = ? AND file_id = 1',
      [$name],
    ));
  }

  /** @return void */
  public function testMusicianLockUsesSelectForUpdateOnMysql(): void
  {
    $connection = $this->createMock(Connection::class);
    $connection->method('isTransactionActive')->willReturn(true);
    $connection->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
    $connection->method('createQueryBuilder')->willReturnCallback(static fn(): QueryBuilder => new QueryBuilder($connection));
    $result = $this->createStub(Result::class);
    $result->method('fetchOne')->willReturn(10);
    $connection->expects(self::once())->method('executeQuery')->willReturnCallback(
      static function(string $sql, array $parameters) use ($result): Result {
        self::assertStringEndsWith(' FOR UPDATE', $sql);
        self::assertSame(['musicianId' => 10], $parameters);
        return $result;
      },
    );
    ClubMemberMandateService::lockMusician($connection, 10);
  }

  /** @return void */
  public function testRepairRejectsAPlatformWithoutForUpdate(): void
  {
    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    $connection->executeStatement(
      'CREATE TABLE SepaDebitMandates (musician_id INTEGER, project_id INTEGER, written_mandate_id INTEGER)',
    );
    $service = new ClubMemberMandateReconciler($connection, 20, 'DebitMandates', $this->createLink(...));
    try {
      $service->reconcile(true);
      self::fail('A repair must not run without the requested locks.');
    } catch (NotSupported $exception) {
      self::assertStringContainsString('FOR UPDATE', $exception->getMessage());
    }
    self::assertFalse($connection->isTransactionActive());
  }

  /** @return void */
  public function testMusicianLockRejectsAPlatformWithoutForUpdate(): void
  {
    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    $connection->beginTransaction();
    try {
      $this->expectException(NotSupported::class);
      ClubMemberMandateService::lockMusician($connection, 10);
    } finally {
      $connection->rollBack();
    }
  }

  /** @return iterable */
  public static function unsafeLinks(): iterable
  {
    yield 'missing source' => ['DELETE FROM DatabaseStorageDirEntries WHERE id = 102', 'invalid-mandate-source'];
    yield 'wrong source file type' => ["UPDATE Files SET type = 'plain'", 'invalid-mandate-source'];
    yield 'missing owner' => ['DELETE FROM EncryptedFileOwners', 'missing-file-ownership'];
    yield 'orphan source' => ['UPDATE DatabaseStorageDirEntries SET parent_id = NULL WHERE id = 102', 'broken-source-tree'];
    yield 'source cycle' => ['UPDATE DatabaseStorageDirEntries SET parent_id = 101 WHERE id = 101', 'broken-source-tree'];
    yield 'shared root' => ['UPDATE DatabaseStorages SET root_id = 100 WHERE id = 2', 'invalid-source-root'];
    yield 'broken target root' => ['DELETE FROM DatabaseStorageDirEntries WHERE id = 200', 'invalid-target-root'];
    yield 'file blocks folder' => [
      "INSERT INTO DatabaseStorageDirEntries VALUES (201, 200, 'DebitMandates', 'file', 1)",
      'destination-name-conflict',
    ];
    yield 'different destination file' => [
      "INSERT INTO DatabaseStorageDirEntries VALUES (201, 200, 'DebitMandates', 'folder', NULL),
       (202, 201, 'mandate.pdf', 'file', 99)",
      'destination-name-conflict',
    ];
    yield 'unsafe source filename' => ["UPDATE DatabaseStorageDirEntries SET name = '../mandate.pdf' WHERE id = 102", 'invalid-mandate-source'];
  }

  /**
   * @param string $sql
   * @param string $reason
   *
   * @return void
   */
  #[Attributes\DataProvider('unsafeLinks')]
  public function testUnsafeLinksAreReportedWithoutChanges(string $sql, string $reason): void
  {
    $this->connection->executeStatement($sql);
    $before = $this->snapshot();
    $report = $this->service->reconcile(true, 10, 30);
    self::assertSame(['blocked' => 1], $report['summary']);
    self::assertSame($reason, $report['links'][0]['reason']);
    self::assertSame($before, $this->snapshot());
    self::assertSame(0, $this->writes);
  }

  /** @return void */
  public function testAmbiguousDestinationsAreBlockedBeforeEitherFileIsLinked(): void
  {
    $this->connection->executeStatement("INSERT INTO Files VALUES (2, 'encrypted')");
    $this->connection->executeStatement('INSERT INTO EncryptedFileOwners VALUES (2, 10)');
    $this->connection->executeStatement("INSERT INTO DatabaseStorageDirEntries VALUES (103, 100, 'mandate.pdf', 'file', 2)");
    $this->connection->executeStatement('INSERT INTO SepaDebitMandates VALUES (2, 10, 20, 103, NULL)');
    self::assertSame(['blocked' => 2], $this->service->reconcile(true, 10, 30)['summary']);
    self::assertSame(0, $this->writes);
  }

  /** @return iterable */
  public static function excludedMandates(): iterable
  {
    yield 'no hardcopy' => ['UPDATE SepaDebitMandates SET written_mandate_id = NULL'];
    yield 'project-specific mandate' => ['UPDATE SepaDebitMandates SET project_id = 30'];
    yield 'deleted target project' => ["UPDATE Projects SET deleted = '2000-01-01' WHERE id = 30"];
    yield 'deleted musician' => ["UPDATE Musicians SET deleted = '2000-01-01'"];
    yield 'deleted club project' => ["UPDATE Projects SET deleted = '2000-01-01' WHERE id = 20"];
  }

  /**
   * @param string $sql
   *
   * @return void
   */
  #[Attributes\DataProvider('excludedMandates')]
  public function testIneligibleMandatesAndParticipantsAreExcluded(string $sql): void
  {
    $this->connection->executeStatement($sql);
    self::assertSame([], $this->service->reconcile(true, 10, 30)['links']);
    self::assertSame(0, $this->writes);
  }

  /** @return void */
  public function testWriterFailureRollsBackAllLinks(): void
  {
    $service = new ClubMemberMandateReconciler($this->connection, 20, 'DebitMandates', function(array $candidate): int {
      $this->createLink($candidate);
      throw new RuntimeException('simulated ORM failure');
    });
    $before = $this->snapshot();
    try {
      $service->reconcile(true);
      self::fail('The failed writer must propagate its error.');
    } catch (RuntimeException $exception) {
      self::assertSame('simulated ORM failure', $exception->getMessage());
    }
    self::assertSame($before, $this->snapshot());
  }

  /**
   * Use SQL only in this isolated fixture; production writers must use the ORM.
   *
   * @param array $candidate
   *
   * @return int
   */
  private function createLink(array $candidate): int
  {
    ++$this->writes;
    $rootId = $candidate['root_id'];
    if ($rootId === null) {
      $this->connection->insert('DatabaseStorageDirEntries', ['name' => '', 'type' => 'folder']);
      $rootId = (int)$this->connection->lastInsertId();
      $this->connection->insert('DatabaseStorages', ['root_id' => $rootId]);
      $this->connection->update('ProjectParticipants', ['database_documents_id' => (int)$this->connection->lastInsertId()], [
        'musician_id' => $candidate['musician_id'], 'project_id' => $candidate['project_id'],
      ]);
    }
    $folderId = $this->connection->fetchOne(
      'SELECT id FROM DatabaseStorageDirEntries WHERE parent_id = ? AND name = ?',
      [$rootId, 'DebitMandates'],
    );
    if (!$folderId) {
      $this->connection->insert('DatabaseStorageDirEntries', ['parent_id' => $rootId, 'name' => 'DebitMandates', 'type' => 'folder']);
      $folderId = (int)$this->connection->lastInsertId();
    }
    $existing = $this->connection->fetchOne(
      'SELECT id FROM DatabaseStorageDirEntries WHERE parent_id = ? AND name = ? AND file_id = ?',
      [$folderId, $candidate['name'], $candidate['file_id']],
    );
    if ($existing) {
      return (int)$existing;
    }
    $this->connection->insert('DatabaseStorageDirEntries', [
      'parent_id' => $folderId, 'name' => $candidate['name'], 'file_id' => $candidate['file_id'], 'type' => 'file',
    ]);
    return (int)$this->connection->lastInsertId();
  }

  /** @return array */
  private function snapshot(): array
  {
    $result = [];
    foreach (['DatabaseStorageDirEntries', 'DatabaseStorages', 'ProjectParticipants', 'SepaDebitMandates', 'EncryptedFileOwners'] as $table) {
      $result[$table] = $this->connection->fetchAllAssociative('SELECT * FROM ' . $table . ' ORDER BY 1');
    }
    return $result;
  }
}
