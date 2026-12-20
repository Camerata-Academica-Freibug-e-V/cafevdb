<?php
/**
 * Orchestra member, musician and project management application.
 *
 * CAFEVDB -- Camerata Academica Freiburg e.V. DataBase.
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @copyright 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * @license AGPL-3.0-or-later
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

namespace OCA\CAFEVDB\Tests\Unit\Service;

use ReflectionMethod;
use OCA\CAFEVDB\Wrapped\Doctrine\Common\Collections\ArrayCollection;
use OCP\Files\File;
use OCP\Files\Folder;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\MockObject\MockObject;

use OCA\CAFEVDB\Service;
use OCA\CAFEVDB\Storage;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipantFieldDataType as FieldDataType;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipantFieldMultiplicity as FieldMultiplicity;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities;

/** Test aspects of the ProjectParticipantFieldsService class. */
#[Attributes\CoversClass(Service\ProjectParticipantFieldsService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\AppInfo\Application::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\AbstractFileSystemUndoable::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\AbstractUndoable::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\UndoableFolderRename::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\GenericUndoable::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\Project::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Listeners\Sluggable\HashHandler::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Listeners\Sluggable\InvoiceNumberHandler::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Listeners\Sluggable\LoginNameSlugHandler::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Events\EntityManagerClosedEvent::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Listener\ProjectEntityListener::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Listener\ProjectParticipantFieldEntityListener::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\ConsoleLogger::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\TimeFactory::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\Transliterator::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\UndoableRunQueue::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Exceptions\UndoableRunQueueException::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\Util::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\Uuid::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Exceptions\EnduserNotificationException::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Crypto\HaliteCryptoFactory::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Crypto\HaliteSymmetricStreamCryptor::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Crypto\SealCryptor::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Crypto\SealService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Connection::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\DBAL\Logging\CloudLogger::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\DeprecationLogger::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\Migrations\AbstractMigration::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\Migrations\DependencyFactory::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\Instrument::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\InstrumentFamily::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\LogEntry::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\ProjectParticipantField::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\ProjectParticipantFieldDataOption::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Listeners\DatabaseStorageTimestampListener::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Listeners\StorageChangeCollector::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Listeners\DoctrineMigrationsListener::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Listeners\GedmoLoggableListener::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Listeners\GedmoSluggableListener::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Listeners\GedmoTranslatableListener::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Listeners\Transformable\Encryption::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Mapping\ClassMetadataDecorator::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Mapping\ReservedWordQuoteStrategy::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Repositories\EntityRepository::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Repositories\ProjectsRepository::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Repositories\RepositoryFactory::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\EntityManager::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Events\EncryptionServiceBound::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Events\EntityManagerBoundEvent::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\CalendarObjectFactory::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\DTO\CalendarEventData::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version19700101000001::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version19700101000002::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version19700101000003::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version20260108084800::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version20260108115432::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version20260130130553::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version20260131090857::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version20260206193722::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version20260207000624::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version20260819094146::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version20260819094422::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version20260819105948::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version20261009150233::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version20261031220000::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version20261101120000::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version20261118191044::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version20261125155000::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version20261125161000::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version20261127091000::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version20261129220000::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version20261201014543::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version20261202140000::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version20261217150000::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\Migrations\Version20261219140000::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Maintenance\ParticipantFieldNameAudit::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\WopiCredentialsViewService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\CalDavService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\ConfigService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\DoctrineMigrationsService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\EncryptionService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\EmailTemplateDefaultsService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\EventsService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\L10N\BiDirectionalL10N::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\L10N\L10NFactory::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\MailingListsService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\ProjectService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\UndoableFileRename::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\MusicianService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\Registration::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\VCalendarService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Storage\UserStorage::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Traits\UserRootFolderTrait::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Doctrine\DBAL\Types\AbstractDecimalRationalType::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Doctrine\DBAL\Types\ArrayType::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Doctrine\DBAL\Types\DecimalRationalMonetaryType::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Doctrine\DBAL\Types\UuidType::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Doctrine\ORM\EnumOrderByOptions::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Database\Doctrine\ORM\Traits\ArrayTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Database\Doctrine\ORM\Traits\TranslatableTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Doctrine\ORM\FindLikeTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Traits\BackedEnumTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Traits\AppConfigTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Traits\UserPreferencesTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Traits\CamelCaseToDashesTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Traits\TranslatableEnumTrait::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\DoctrineMigrationsVersion::class)]
class ProjectParticipantFieldsServiceTest extends TestCase
{
  use \OCA\CAFEVDB\Tests\Unit\Maintenance\Migrations\SetupMigrationTrait;
  use \OCA\CAFEVDB\Tests\Unit\Service\SetupCalendarBackendTrait;
  use \OCA\CAFEVDB\Tests\Unit\Storage\RootFolderStubTrait;

  private Service\ProjectParticipantFieldsService $service;

  private static bool $migrationsApplied = false;

  /** {@inheritdoc} */
  public function setup(): void
  {
    $this->generateCalendarBackend();

    if (!self::$migrationsApplied) {
      $this->applyMigrations('latest');
      self::$migrationsApplied = true;
    }

    /** @var MockProvider $mockProvider */
    $mockProvider = $this->mockProvider = $this->mockProvider ?? MockProvider::create($this);

    /** @var ConfigService $configService */
    $configService = $mockProvider->getConfigService();

    $this->entityManager = $this->entityManager ?? $mockProvider->getEntityManager();

    // persisting a project instantiates the events service which needs a user storage
    $this->getUserStorage();
    $mockProvider->registerClassInstance(Storage\UserStorage::class, $this->userStorage, global: true);

    $this->service = new Service\ProjectParticipantFieldsService(
      configService: $configService,
      entityManager: $this->entityManager,
    );
  }

  /** @return void */
  public function testSetup(): void
  {
  }

  /** @return void */
  public function testNormalizeFileSystemName(): void
  {
    $this->assertSame('MyFieldName', $this->service->normalizeFileSystemName('my  field   name'));
    $this->assertSame('AB', $this->service->normalizeFileSystemName(' A  B '));
    $this->assertSame('Already', $this->service->normalizeFileSystemName('already'));
    $this->assertSame('FooBar', $this->service->normalizeFileSystemName("foo\rbar"));
    $this->assertSame('FooBar', $this->service->normalizeFileSystemName("foo\x0b\x0cbar"));

    $this->expectException(\OCA\CAFEVDB\Exceptions\EnduserNotificationException::class);
    $this->service->normalizeFileSystemName('   ');
  }

  /** @return void */
  public function testLegacyFileSystemName(): void
  {
    $this->assertSame('MyField', $this->service->legacyFileSystemName(' My   Field '));
    $this->assertSame('a-b_c', $this->service->legacyFileSystemName('a / b.c'));
  }

  /** @return void */
  public function testAbsenceFieldNamesAreUnique(): void
  {
    $this->entityManager->beginTransaction();
    $project = (new Entities\Project)->setName('AbsenceNames')->setYear(2099);
    $this->entityManager->persist($project);
    $this->entityManager->flush();

    $first = $this->service->createField('Absence', FieldMultiplicity::SIMPLE, FieldDataType::TEXT)
      ->setProject($project)
      ->setName('2099-01-01, 10:00');
    $this->entityManager->persist($first);
    $this->entityManager->flush();

    $uniqueName = new ReflectionMethod($this->service, 'uniqueAbsenceFieldName');
    $newField = (new Entities\ProjectParticipantField)->setName('Prototype');

    $this->assertSame('2099-01-01, 10:00 (2)', $uniqueName->invoke($this->service, $project, $newField, '2099-01-01, 10:00'));
    $this->assertSame('2099-01-02', $uniqueName->invoke($this->service, $project, $newField, '2099-01-02'));
    // the first field keeps the plain name
    $this->assertSame('2099-01-01, 10:00', $uniqueName->invoke($this->service, $project, $first, '2099-01-01, 10:00'));

    // an already assigned suffixed name is stable as long as it is free
    $newField->setName('2099-01-01, 10:00 (3)');
    $this->assertSame('2099-01-01, 10:00 (3)', $uniqueName->invoke($this->service, $project, $newField, '2099-01-01, 10:00'));
    // but not if it is taken
    $third = $this->service->createField('Absence 3', FieldMultiplicity::SIMPLE, FieldDataType::TEXT)
      ->setProject($project)
      ->setName('2099-01-01, 10:00 (3)');
    $this->entityManager->persist($third);
    $this->entityManager->flush();
    $this->assertSame('2099-01-01, 10:00 (2)', $uniqueName->invoke($this->service, $project, $newField, '2099-01-01, 10:00'));

    $this->entityManager->rollback();
  }

  /** @return void */
  #[Attributes\Depends('testSetup')]
  #[Attributes\Depends('testCreateField')]
  #[Attributes\Depends('testIsSupportedType')]
  #[Attributes\Depends('testNormalizeFileSystemName')]
  #[Attributes\Depends('testLegacyFileSystemName')]
  #[Attributes\Depends('testAbsenceFieldNamesAreUnique')]
  #[Attributes\Depends('testRenameCloudFolderFieldMovesExistingFolder')]
  #[Attributes\Depends('testRenameCloudFolderFieldMovesLegacyFolder')]
  #[Attributes\Depends('testRenameCloudFolderFieldReportsExistingTarget')]
  #[Attributes\Depends('testRenameCloudFolderFieldFixesCaseOnlyLegacyName')]
  #[Attributes\Depends('testRenameSimpleCloudFileFieldMovesExistingFile')]
  #[Attributes\Depends('testRenameSimpleCloudFileFieldIgnoresDotsInName')]
  #[Attributes\Depends('testRenameSimpleCloudFileFieldMovesLegacyFile')]
  public function testUnapplyMigrations(): void
  {
    $this->unapplyMigrations();
    self::$migrationsApplied = false;
  }

  /** @return void */
  public function testCreateField(): void
  {
    $field = $this->service->createField(
      name: 'FieldName',
      multiplicity: FieldMultiplicity::SIMPLE,
      dataType: FieldDataType::TEXT,
      tooltip: 'Das ist nun wirklich nicht hilfreich',
    );
    $this->assertInstanceOf(Entities\ProjectParticipantField::class, $field);
  }

  /**
   * @var array
   *
   * The purpose of hardcoding the expected value is to catch changes and
   * force to think twice of it. Also, this instantiates some lines of code.
   */
  private const TYPE_MULTIPLICITY_SUPPORT_MATRIX = [
    'simple' => [
      'boolean' => false,
      'cloud-file' => true,
      'cloud-folder' => true,
      'date' => true,
      'datetime' => true,
      'db-file' => true,
      'float' => true,
      'html' => true,
      'integer' => true,
      'liabilities' => true,
      'receivables' => true,
      'text' => true,
    ],
    'single' => [
      'boolean' => true,
      'cloud-file' => false,
      'cloud-folder' => false,
      'date' => true,
      'datetime' => true,
      'db-file' => false,
      'float' => true,
      'html' => true,
      'integer' => true,
      'liabilities' => true,
      'receivables' => true,
      'text' => true,
    ],
    'multiple' => [
      'boolean' => false,
      'cloud-file' => false,
      'cloud-folder' => false,
      'date' => true,
      'datetime' => true,
      'db-file' => false,
      'float' => true,
      'html' => true,
      'integer' => true,
      'liabilities' => true,
      'receivables' => true,
      'text' => true,
    ],
    'parallel' => [
      'boolean' => false,
      'cloud-file' => true,
      'cloud-folder' => false,
      'date' => true,
      'datetime' => true,
      'db-file' => true,
      'float' => true,
      'html' => true,
      'integer' => true,
      'liabilities' => true,
      'receivables' => true,
      'text' => true,
    ],
    'recurring' => [
      'boolean' => false,
      'cloud-file' => false,
      'cloud-folder' => false,
      'date' => true,
      'datetime' => true,
      'db-file' => true,
      'float' => false,
      'html' => false,
      'integer' => false,
      'liabilities' => true,
      'receivables' => true,
      'text' => true,
    ],
    'groupofpeople' => [
      'boolean' => false,
      'cloud-file' => false,
      'cloud-folder' => false,
      'date' => true,
      'datetime' => true,
      'db-file' => false,
      'float' => true,
      'html' => true,
      'integer' => true,
      'liabilities' => true,
      'receivables' => true,
      'text' => true,
    ],
    'groupsofpeople' => [
      'boolean' => false,
      'cloud-file' => false,
      'cloud-folder' => false,
      'date' => true,
      'datetime' => true,
      'db-file' => false,
      'float' => true,
      'html' => true,
      'integer' => true,
      'liabilities' => true,
      'receivables' => true,
      'text' => true,
    ],
  ];

  /**
   * Run handleRenameField() for a cloud-folder field with a single
   * participant against a storage double which only knows the given existing
   * folders.
   *
   * @param string $oldName
   *
   * @param string $newName
   *
   * @param array<int, string> $existingFolders
   *
   * @return array<int, array{0: string, 1: string}> The performed renames.
   */
  private function renameCloudFolderField(string $oldName, string $newName, array $existingFolders): array
  {
    $participantFolder = '/projects/Test2099/participants/john-doe';

    $renames = [];
    $storage = $this->createStub(Storage\UserStorage::class);
    $storage->method('getFolder')->willReturnCallback(
      fn(string $path) => in_array($path, $existingFolders, true) ? $this->createStub(Folder::class) : null,
    );
    $storage->method('rename')->willReturnCallback(
      function(string $from, string $to) use (&$renames) {
        $renames[] = [ $from, $to ];
      },
    );
    $this->mockProvider->registerClassInstance(Storage\UserStorage::class, $storage, global: true);

    $projectService = $this->createStub(Service\ProjectService::class);
    $projectService->method('ensureParticipantFolder')->willReturn($participantFolder);
    $this->mockProvider->registerClassInstance(Service\ProjectService::class, $projectService, global: true);

    $participant = $this->createStub(Entities\ProjectParticipant::class);
    $participant->method('getMusician')->willReturn($this->createStub(Entities\Musician::class));
    $project = $this->createStub(Entities\Project::class);
    $project->method('getParticipants')->willReturn(new ArrayCollection([ $participant ]));
    $field = $this->createStub(Entities\ProjectParticipantField::class);
    $field->method('getDataType')->willReturn(FieldDataType::CLOUD_FOLDER);
    $field->method('getProject')->willReturn($project);

    $this->entityManager->beginTransaction();
    try {
      $this->service->handleRenameField($field, $oldName, $newName);
      $this->entityManager->executePreCommitActions();
      // the rollback below undoes the renames, so take the snapshot now
      $performed = $renames;
    } finally {
      $this->entityManager->rollback();
    }

    return $performed;
  }

  /**
   * Run handleRenameField() for a simple cloud-file field with a single
   * participant and an uploaded PDF against a storage double which only knows
   * the given existing files.
   *
   * @param string $oldName
   *
   * @param string $newName
   *
   * @param array<int, string> $existingFiles
   *
   * @return array<int, array{0: string, 1: string}> The performed renames.
   */
  private function renameSimpleCloudFileField(string $oldName, string $newName, array $existingFiles): array
  {
    $participantFolder = '/projects/Test2099/participants/john-doe';

    $renames = [];
    $storage = $this->createStub(Storage\UserStorage::class);
    $storage->method('get')->willReturnCallback(
      fn(string $path) => in_array($path, $existingFiles, true) ? $this->createStub(File::class) : null,
    );
    $storage->method('getFolder')->willReturn($this->createStub(Folder::class));
    $storage->method('rename')->willReturnCallback(
      function(string $from, string $to) use (&$renames) {
        $renames[] = [ $from, $to ];
      },
    );
    $this->mockProvider->registerClassInstance(Storage\UserStorage::class, $storage, global: true);

    $projectService = $this->createStub(Service\ProjectService::class);
    $projectService->method('ensureParticipantFolder')->willReturn($participantFolder);
    $projectService->method('participantFilename')->willReturnCallback(
      fn(string $base, $musician, bool $ignoreExtension = false) =>
        Service\MusicianService::slugifyFileName($base, 'john-doe', $ignoreExtension),
    );
    $this->mockProvider->registerClassInstance(Service\ProjectService::class, $projectService, global: true);

    $option = $this->createStub(Entities\ProjectParticipantFieldDataOption::class);
    $datum = $this->createStub(Entities\ProjectParticipantFieldDatum::class);
    $datum->method('getOptionValue')->willReturn('upload.pdf');
    $participant = $this->createStub(Entities\ProjectParticipant::class);
    $participant->method('getMusician')->willReturn($this->createStub(Entities\Musician::class));
    $participant->method('getParticipantFieldsDatum')->willReturn($datum);
    $project = $this->createStub(Entities\Project::class);
    $project->method('getParticipants')->willReturn(new ArrayCollection([ $participant ]));
    $field = $this->createStub(Entities\ProjectParticipantField::class);
    $field->method('getDataType')->willReturn(FieldDataType::CLOUD_FILE);
    $field->method('getMultiplicity')->willReturn(FieldMultiplicity::SIMPLE);
    $field->method('getProject')->willReturn($project);
    $field->method('getSelectableOptions')->willReturn(new ArrayCollection([ $option ]));

    $this->entityManager->beginTransaction();
    try {
      $this->service->handleRenameField($field, $oldName, $newName);
      $this->entityManager->executePreCommitActions();
      $performed = $renames;
    } finally {
      $this->entityManager->rollback();
    }

    return $performed;
  }

  /** @return void */
  public function testRenameSimpleCloudFileFieldMovesExistingFile(): void
  {
    $base = '/projects/Test2099/participants/john-doe/';
    $renames = $this->renameSimpleCloudFileField(
      'Passport', 'Visa', [ $base . 'Passport-JohnDoe.pdf' ],
    );
    $this->assertSame([ [ $base . 'Passport-JohnDoe.pdf', $base . 'Visa-JohnDoe.pdf' ] ], $renames);
  }

  /**
   * Uploaded files are named with dots replaced instead of treating the
   * last part of the field-name as extension, the rename must do the same.
   *
   * @return void
   */
  public function testRenameSimpleCloudFileFieldIgnoresDotsInName(): void
  {
    $base = '/projects/Test2099/participants/john-doe/';
    $renames = $this->renameSimpleCloudFileField(
      'Passport.v2', 'Visa', [ $base . 'Passport-v2-JohnDoe.pdf' ],
    );
    $this->assertSame([ [ $base . 'Passport-v2-JohnDoe.pdf', $base . 'Visa-JohnDoe.pdf' ] ], $renames);
  }

  /**
   * @return void
   */
  public function testRenameSimpleCloudFileFieldMovesLegacyFile(): void
  {
    $base = '/projects/Test2099/participants/john-doe/';
    $renames = $this->renameSimpleCloudFileField(
      'my passport', 'Visa', [ $base . 'MyPassport-JohnDoe.pdf' ],
    );
    $this->assertSame([ [ $base . 'MyPassport-JohnDoe.pdf', $base . 'Visa-JohnDoe.pdf' ] ], $renames);
  }

  /** @return void */
  public function testRenameCloudFolderFieldMovesExistingFolder(): void
  {
    $base = '/projects/Test2099/participants/john-doe/';
    $renames = $this->renameCloudFolderField('OldName', 'NewName', [ $base . 'OldName' ]);
    $this->assertSame([ [ $base . 'OldName', $base . 'NewName' ] ], $renames);
  }

  /**
   * Folders were historically created from a sanitized version of the field
   * name, so the stored name may differ from the name of the folder on
   * disk. A rename must still move that folder.
   *
   * @return void
   */
  public function testRenameCloudFolderFieldMovesLegacyFolder(): void
  {
    $base = '/projects/Test2099/participants/john-doe/';
    $renames = $this->renameCloudFolderField('my field', 'NewName', [ $base . 'MyField' ]);
    $this->assertSame([ [ $base . 'MyField', $base . 'NewName' ] ], $renames);
  }

  /**
   * An existing target must be reported instead of silently skipping or
   * overwriting.
   *
   * @return void
   */
  public function testRenameCloudFolderFieldReportsExistingTarget(): void
  {
    $base = '/projects/Test2099/participants/john-doe/';
    try {
      $this->renameCloudFolderField('OldName', 'NewName', [ $base . 'OldName', $base . 'NewName' ]);
      $this->fail('Renaming onto an existing folder should have failed.');
    } catch (\OCA\CAFEVDB\Exceptions\UndoableRunQueueException $e) {
      $this->assertInstanceOf(
        \OCA\CAFEVDB\Exceptions\EnduserNotificationException::class,
        $e->getPrevious(),
      );
    }
  }

  /**
   * The audit-fix renames a field "files" to "Files" by changing the stored
   * name, the folder on disk is called "files" and must be moved.
   *
   * @return void
   */
  public function testRenameCloudFolderFieldFixesCaseOnlyLegacyName(): void
  {
    $base = '/projects/Test2099/participants/john-doe/';
    $renames = $this->renameCloudFolderField('files', 'Files', [ $base . 'files' ]);
    $this->assertSame([ [ $base . 'files', $base . 'Files' ] ], $renames);
  }

  /** @return void */
  public function testIsSupportedType(): void
  {
    $supported = [];
    foreach (FieldMultiplicity::cases() as $multiplicity) {
      foreach (FieldDataType::cases() as $type) {
        $supported[$multiplicity->value][$type->value] = $this->service->isSupportedType($multiplicity, $type);
      }
    }
    $this->assertEqualsCanonicalizing(self::TYPE_MULTIPLICITY_SUPPORT_MATRIX, $supported);
  }
}
