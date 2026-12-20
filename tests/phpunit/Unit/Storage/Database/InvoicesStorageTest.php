<?php
/**
 * Orchestra member, musician and project management application.
 *
 * CAFEVDB -- Camerata Academica Freiburg e.V. DataBase.
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @copyright 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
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

namespace OCA\CAFEVDB\Tests\Unit\Storage\Database;

use DateTimeImmutable;
use ReflectionMethod;
use RuntimeException;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\MockObject\MockObject;

use OCA\CAFEVDB\Common\TimeFactory;
use OCA\CAFEVDB\Controller\DocumentStorageUploadController;
use OCA\CAFEVDB\Controller\EnumAddDocumentConflictAction;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities;
use OCA\CAFEVDB\Exceptions\DatabaseEntityExistsException;
use OCA\CAFEVDB\Storage\Database as DatabaseStorage;
use OCA\CAFEVDB\Tests\MockProvider;

/** Test aspects of the invoices storage. */
#[Attributes\CoversClass(DatabaseStorage\DebitMandatesStorage::class)]
#[Attributes\CoversClass(DatabaseStorage\DonationReceiptsStorage::class)]
#[Attributes\CoversClass(DatabaseStorage\InvoicesStorage::class)]
#[Attributes\CoversMethod(DatabaseStorage\ProjectParticipantsStorage::class, 'synchronizeFinancialDocument')]
#[Attributes\CoversMethod(DocumentStorageUploadController::class, 'addDocument')]
#[Attributes\UsesClass(DocumentStorageUploadController::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\AbstractUndoable::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\ConsoleLogger::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\GenericUndoable::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\PHPMailer::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\TimeFactory::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\Transliterator::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\UndoableRunQueue::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\Util::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\Uuid::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Crypto\HaliteCryptoFactory::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Crypto\HaliteSymmetricStreamCryptor::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Crypto\SealCryptor::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Crypto\SealService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Connection::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\DBAL\Logging\CloudLogger::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\DeprecationLogger::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\Migrations\AbstractMigration::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\Migrations\AbstractTransactionalMigration::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\Migrations\DependencyFactory::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\CompositePayment::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\DatabaseStorage::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\DatabaseStorageCacheChange::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\DatabaseStorageDirEntry::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\DatabaseStorageFile::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\DatabaseStorageFolder::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\DonationReceipt::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\EncryptedFile::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\EncryptedFileData::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\File::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\FileData::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\Instrument::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\InstrumentFamily::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\Invoice::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\LogEntry::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\Musician::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\MusicianEmailAddress::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\Project::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\ProjectParticipant::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\SepaBankAccount::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\SepaDebitMandate::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Listeners\DatabaseStorageTimestampListener::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Listeners\DoctrineMigrationsListener::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Listeners\GedmoLoggableListener::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Listeners\GedmoSluggableListener::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Listeners\GedmoTranslatableListener::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Listeners\Sluggable\AssociationSlugHandler::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Listeners\Sluggable\HashHandler::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Listeners\Sluggable\InvoiceNumberHandler::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Listeners\Sluggable\LoginNameSlugHandler::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Listeners\StorageChangeCollector::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Listeners\Transformable\Encryption::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Mapping\ClassMetadataDecorator::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Mapping\ReservedWordQuoteStrategy::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Repositories\EntityRepository::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Repositories\ProjectsRepository::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Repositories\RepositoryFactory::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\Util::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\EntityManager::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Events\EncryptionServiceBound::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Events\EntityManagerBoundEvent::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Events\EntityManagerClosedEvent::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Events\MusicianEmailEvent::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Exceptions\DatabaseEntityExistsException::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Listener\ContactsCardEventListener::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Listener\DatabaseStorageFileEntityListener::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Listener\MusicianEmailAddressEntityListener::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Listener\MusicianEntityListener::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Listener\ProjectEntityListener::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\ClubMemberMandateService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\ClubMemberMandateReconciler::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Storage\Database\Factory::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Listener\ProjectParticipantEntityListener::class)]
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
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\CalDavService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\CalendarObjectFactory::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\ConfigService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\ContactsService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\DTO\CalendarEventData::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\DoctrineMigrationsService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\EmailAddressService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\EmailTemplateDefaultsService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\EncryptionService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\EventsService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\InstrumentationService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\L10N\AppL10N::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\L10N\BiDirectionalL10N::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\L10N\L10NFactory::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\MailingListsService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\MusicianService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\ProjectParticipantFieldsService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\ProjectService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\Registration::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\ToolTipsDataService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\ToolTipsService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\VCalendarService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\WopiCredentialsViewService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Storage\Database\AbstractReadMeFactory::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Storage\Database\CacheNotifier::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Storage\Database\ProjectParticipantsStorage::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Storage\Database\ReadMeFactory::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Storage\Database\Registration::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Storage\StorageUtil::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Storage\UserStorage::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\AppInfo\AbstractApplication::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Common\RationalNumber::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Doctrine\DBAL\Types\AbstractDecimalRationalType::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Doctrine\DBAL\Types\ArrayType::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Doctrine\DBAL\Types\DecimalRationalMonetaryType::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Doctrine\DBAL\Types\UuidType::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Doctrine\ORM\AbstractEntityManager::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Doctrine\ORM\EnumOrderByOptions::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Exceptions\DatabaseEntityException::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Database\Doctrine\ORM\Traits\ArrayTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Database\Doctrine\ORM\Traits\CreatedAt::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Database\Doctrine\ORM\Traits\DateTimeTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Database\Doctrine\ORM\Traits\EncryptionContextTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Database\Doctrine\ORM\Traits\FactoryTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Database\Doctrine\ORM\Traits\SoftDeleteableEntity::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Database\Doctrine\ORM\Traits\TranslatableTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Database\Doctrine\ORM\Traits\UnusedTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Database\Doctrine\ORM\Traits\UpdatedAt::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Database\Doctrine\ORM\Traits\UuidTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Storage\Database\DatabaseStorageNodeNameTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Traits\AppConfigTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Traits\UserPreferencesTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Doctrine\ORM\FindLikeTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Traits\BackedEnumTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Traits\CamelCaseToDashesTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Traits\TranslatableEnumTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Traits\UserRootFolderTrait::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Database\Doctrine\ORM\Entities\DoctrineMigrationsVersion::class)]
class InvoicesStorageTest extends TestCase
{
  use \OCA\CAFEVDB\Tests\Unit\Database\Doctrine\EnableDeprecationsTrait;
  use \OCA\CAFEVDB\Tests\Unit\Database\Doctrine\ORM\Entities\EntityGeneratorTrait;
  use \OCA\CAFEVDB\Tests\Unit\Maintenance\Migrations\SetupMigrationTrait;
  use \OCA\CAFEVDB\Tests\Unit\Service\SetupCalendarBackendTrait;
  use \OCA\CAFEVDB\Tests\Unit\Storage\RootFolderStubTrait;

  private DatabaseStorage\InvoicesStorage $testedStorage;

  private static bool $migrationsApplied = false;

  private static int $projectId;

  private static int $musicianId;

  private DateTimeImmutable $now;

  /** @return object Accessor for the folder names defined by the node-name trait. */
  private function nodeNames(): object
  {
    return new class {
      use DatabaseStorage\DatabaseStorageNodeNameTrait;

      /** @return string */
      public function invoices(): string
      {
        return $this->getInvoicesFolderName();
      }

      /** @return string */
      public function donationReceipts(): string
      {
        return $this->getDonationReceiptsFolderName();
      }

      /** @return string */
      public function invalidatedDebitMandates(): string
      {
        return $this->getInvalidatedDebitMandatesFolderName();
      }
    };
  }

  /** {@inheritdoc} */
  public function setup(): void
  {
    self::enableDeprecations();

    $this->generateCalendarBackend();

    $this->mockProvider = $this->mockProvider ?? MockProvider::create($this);

    $this->now = DateTimeImmutable::createFromFormat('Y-m-d h:i:s', '2099-01-01 12:00:00');
    /** @var TimeFactory $timeFactory */
    $timeFactory = $this->getMockBuilder(TimeFactory::class)->getMock();
    $timeFactory->method('now')->willReturnCallback(fn() => $this->now);
    $timeFactory->expects($this->never())->method('withTimeZone');
    $this->mockProvider->registerClassInstance(TimeFactory::class, $timeFactory, global: true);

    if (!self::$migrationsApplied) {
      $this->applyMigrations('latest');
      $this->generateProjectParticipant(persist: true, now: $this->now, delete: false);
      self::$projectId = $this->project->getId();
      self::$musicianId = $this->musician->getId();

      self::$migrationsApplied = true;
    }

    $this->mockProvider->registerClassInstance(UserStorage::class, $this->getUserStorage(), global: true);

    $this->testedStorage = new DatabaseStorage\InvoicesStorage([
      'configService' => $this->mockProvider->getConfigService(),
    ]);
  }

  /**
   * This is quas a setupBeforeClass() but we need some mocked / stubbed
   * classes for the entity-manager.
   *
   * @return void
   */
  public function testApplyMigrations(): void
  {
  }

  /**
   * @param bool $invoice
   *
   * @return void
   */
  #[Attributes\Depends('testApplyMigrations')]
  #[Attributes\DataProvider('financialDocumentTypes')]
  public function testParticipantFinancialDocumentLinks(bool $invoice): void
  {
    $entityManager = $this->getEntityManager();
    $participant = $entityManager->find(Entities\ProjectParticipant::class, [
      'project' => self::$projectId,
      'musician' => self::$musicianId,
    ]);
    $storage = new DatabaseStorage\ProjectParticipantsStorage([
      'configService' => $this->mockProvider->getConfigService(),
      'participant' => $participant,
    ]);
    $entity = $invoice ? new Entities\Invoice() : new Entities\DonationReceipt();
    $first = new Entities\EncryptedFile('first.pdf', 'first', 'application/pdf', $participant->getMusician());
    $second = new Entities\EncryptedFile('second.pdf', 'second', 'application/pdf', $participant->getMusician());
    $document = new Entities\DatabaseStorageFile()->setName('first.pdf')->setFile($first);

    $entityManager->beginTransaction();
    try {
      $entityManager->persist($first);
      $entityManager->persist($second);
      $storage->synchronizeFinancialDocument($entity, $document);
      $entityManager->flush();

      $root = $participant->getDatabaseDocuments()->getRoot();
      $folderName = $invoice ? $this->nodeNames()->invoices() : $this->nodeNames()->donationReceipts();
      $folder = $root->getFolderByName($folderName);
      self::assertNotNull($folder);
      $participantLink = $folder->getFileByName('first.pdf');
      self::assertNotNull($participantLink);
      $entityManager->refresh($participantLink);
      $entityManager->refresh($first->getFileData());
      self::assertSame($first, $participantLink->getFile());
      self::assertNotSame($document, $participantLink);
      self::assertTrue($first->getOwners()->contains($participant->getMusician()));
      self::assertSame('first', $first->getFileData()->getData());

      $document->setFile($second);
      $storage->synchronizeFinancialDocument($entity, $document, $first, 'first.pdf');
      $entityManager->flush();
      self::assertSame($second, $folder->getFileByName('first.pdf')->getFile());

      $document->setName('second.pdf');
      $storage->synchronizeFinancialDocument($entity, $document, $second, 'first.pdf');
      $entityManager->flush();
      self::assertNull($folder->getFileByName('first.pdf'));
      self::assertSame($second, $folder->getFileByName('second.pdf')->getFile());

      $other = new Entities\EncryptedFile('other.pdf', 'other', 'application/pdf', $participant->getMusician());
      $entityManager->persist($other);
      $conflict = new Entities\DatabaseStorageFile()->setName('second.pdf')->setFile($other);
      try {
        $storage->synchronizeFinancialDocument($entity, $conflict);
        self::fail('A conflicting participant document must not be overwritten.');
      } catch (\UnexpectedValueException) {
        self::assertSame($second, $folder->getFileByName('second.pdf')->getFile());
      }

      $storage->synchronizeFinancialDocument($entity, null, $second, 'second.pdf');
      $entityManager->flush();
      self::assertNull($folder->getFileByName('second.pdf'));
      self::assertSame($second, $document->getFile());

      $unowned = new Entities\EncryptedFile('unowned.pdf', 'unowned', 'application/pdf');
      $entityManager->persist($unowned);
      $document->setName('unowned.pdf')->setFile($unowned);
      $storage->synchronizeFinancialDocument($entity, $document);
      $entityManager->flush();
      $unownedLink = $folder->getFileByName('unowned.pdf');
      self::assertNotNull($unownedLink);
      $entityManager->refresh($unownedLink);
      self::assertSame($unowned, $unownedLink->getFile());
      self::assertFalse($unowned->getOwners()->contains($participant->getMusician()));
    } finally {
      $entityManager->rollBack();
      $entityManager->clear();
      Entities\DatabaseStorageFile::clearOrphans();
    }
  }

  /** @return iterable<string, array{bool}> */
  public static function financialDocumentTypes(): iterable
  {
    yield 'invoice' => [true];
    yield 'donation receipt' => [false];
  }

  /**
   * @param bool $invoice
   *
   * @return void
   */
  #[Attributes\Depends('testApplyMigrations')]
  #[Attributes\DataProvider('financialDocumentTypes')]
  public function testDedicatedAndParticipantLinks(bool $invoice): void
  {
    $entityManager = $this->getEntityManager();
    $participant = $entityManager->find(Entities\ProjectParticipant::class, [
      'project' => self::$projectId,
      'musician' => self::$musicianId,
    ]);
    $participantStorage = new DatabaseStorage\ProjectParticipantsStorage([
      'configService' => $this->mockProvider->getConfigService(),
      'participant' => $participant,
    ]);
    if ($invoice) {
      $entity = new Entities\Invoice()
        ->setDebitor($participant->getMusician())
        ->setProject($participant->getProject())
        ->setProjectParticipant($participant)
        ->setInvoiceNumber('2099-001')
        ->setInvoiceDate('2099-01-01');
      $participant->getProject()->getInvoices()->removeElement($entity);
      $financeStorage = $this->testedStorage;
    } else {
      $donation = new Entities\CompositePayment()
        ->setProjectParticipant($participant)
        ->setDateOfReceipt('2099-01-01');
      $participant->getProject()->getCompositePayments()->removeElement($donation);
      $participant->getMusician()->getPayments()->removeElement($donation);
      $entity = new Entities\DonationReceipt()->setId(123)->setDonation($donation);
      $financeStorage = new DatabaseStorage\DonationReceiptsStorage([
        'configService' => $this->mockProvider->getConfigService(),
      ]);
    }

    $first = new Entities\EncryptedFile('first.pdf', 'first', 'application/pdf', $participant->getMusician());
    $second = new Entities\EncryptedFile(
      $invoice ? 'second.txt' : 'second.pdf',
      'second',
      $invoice ? 'text/plain' : 'application/pdf',
      $participant->getMusician(),
    );
    $entityManager->beginTransaction();
    try {
      $entityManager->persist($first);
      $entityManager->persist($second);
      $document = $financeStorage->addDocument($entity, $first, flush: false);
      $participantStorage->synchronizeFinancialDocument($entity, $document);
      $entityManager->flush();

      $folderName = $invoice ? $this->nodeNames()->invoices() : $this->nodeNames()->donationReceipts();
      $folder = $participant->getDatabaseDocuments()->getRoot()->getFolderByName($folderName);
      $name = $document->getName();
      $participantLink = $folder->getFileByName($name);
      self::assertNotNull($participantLink);
      self::assertNotSame($document, $participantLink);
      $entityManager->refresh($document);
      $entityManager->refresh($participantLink);
      self::assertSame($first, $document->getFile());
      self::assertSame($first, $participantLink->getFile());

      if ($invoice) {
        $controller = new DocumentStorageUploadController(
          appName: $this->mockProvider->appName,
          request: $this->createStub(\OCP\IRequest::class),
          storageFactory: $this->createStub(DatabaseStorage\Factory::class),
          configService: $this->mockProvider->getConfigService(),
          entityManager: $entityManager,
        );
        $oldFolder = $document->getParent();
        $document = new ReflectionMethod($controller, 'addDocument')->invoke(
          $controller,
          $document,
          $second,
          $entity,
          $financeStorage,
          EnumAddDocumentConflictAction::REPLACE,
        );
        self::assertNull($oldFolder->getFileByName($name));
      } else {
        $document->setFile($second);
      }
      $participantStorage->synchronizeFinancialDocument($entity, $document, $first, $name);
      $entityManager->flush();
      $entityManager->refresh($document);
      $participantLink = $folder->getFileByName($document->getName());
      self::assertNotNull($participantLink);
      $entityManager->refresh($participantLink);
      self::assertSame($second, $document->getFile());
      self::assertSame($second, $participantLink->getFile());
      self::assertTrue($second->getOwners()->contains($participant->getMusician()));

      $participantStorage->synchronizeFinancialDocument($entity, null, $second, $document->getName());
      $entityManager->flush();
      self::assertNull($folder->getFileByName($document->getName()));
      $entityManager->refresh($document);
      self::assertSame($second, $document->getFile());
    } finally {
      $entityManager->rollBack();
      $entityManager->clear();
      Entities\DatabaseStorageFile::clearOrphans();
    }
  }

  /** @return void */
  #[Attributes\Depends('testApplyMigrations')]
  public function testDebitMandateRootInitializationFromLockedStorageRow(): void
  {
    $entityManager = $this->getEntityManager();
    $storage = new DatabaseStorage\DebitMandatesStorage([
      'configService' => $this->mockProvider->getConfigService(),
    ]);
    $entityManager->beginTransaction();
    try {
      $connection = $entityManager->getConnection();
      $connection->executeStatement(
        'INSERT INTO DatabaseStorages (storage_id, root_id) VALUES (?, NULL)',
        [$storage->getShortId()],
      );
      $storage->synchronize();
      $row = $connection->fetchAssociative(
        'SELECT id, root_id FROM DatabaseStorages WHERE storage_id = ?',
        [$storage->getShortId()],
      );
      self::assertNotFalse($row);
      self::assertNotNull($row['root_id']);
      $storage->synchronize();
      self::assertSame(
        (int)$row['root_id'],
        (int)$connection->fetchOne('SELECT root_id FROM DatabaseStorages WHERE id = ?', [$row['id']]),
      );
    } finally {
      $entityManager->rollBack();
      $entityManager->clear();
      Entities\DatabaseStorageFile::clearOrphans();
    }
    self::assertFalse(
      $entityManager->getConnection()->fetchOne(
        'SELECT id FROM DatabaseStorages WHERE storage_id = ?',
        [$storage->getShortId()],
      ),
    );
  }

  /** @return void */
  #[Attributes\Depends('testApplyMigrations')]
  public function testDebitMandateFirstAccessWaitsForConcurrentRootCreation(): void
  {
    $entityManager = $this->getEntityManager();
    $storage = new DatabaseStorage\DebitMandatesStorage([
      'configService' => $this->mockProvider->getConfigService(),
    ]);
    $connection = $entityManager->getConnection();
    self::assertFalse($connection->fetchOne(
      'SELECT id FROM DatabaseStorages WHERE storage_id = ?',
      [$storage->getShortId()],
    ));

    $worker = <<<'PHP'
      $params = json_decode(fgets(STDIN), true, 512, JSON_THROW_ON_ERROR);
      $dsn = 'mysql:dbname=' . $params['dbname'];
      if (!empty($params['unix_socket'])) {
        $dsn .= ';unix_socket=' . $params['unix_socket'];
      } else {
        $dsn .= ';host=' . $params['host'];
        if (!empty($params['port'])) {
          $dsn .= ';port=' . $params['port'];
        }
      }
      $db = new PDO($dsn, $params['user'], $params['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
      $db->beginTransaction();
      $db->exec("INSERT INTO DatabaseStorageDirEntries (name, type) VALUES ('', 'folder')");
      $root = $db->lastInsertId();
      $statement = $db->prepare('INSERT INTO DatabaseStorages (storage_id, root_id) VALUES (?, ?)');
      $statement->execute([$params['storage_id'], $root]);
      fwrite(STDOUT, $root . "\n");
      fflush(STDOUT);
      if (trim(fgets(STDIN)) !== 'commit') {
        throw new RuntimeException('Unexpected worker command.');
      }
      usleep(1500000);
      $db->commit();
      PHP;
    $process = proc_open([PHP_BINARY, '-d', 'xdebug.mode=off', '-r', $worker], [
      0 => ['pipe', 'r'],
      1 => ['pipe', 'w'],
      2 => ['pipe', 'w'],
    ], $pipes);
    self::assertIsResource($process);
    $rootId = null;
    $transactionStarted = false;
    try {
      $params = array_intersect_key($connection->getParams(), array_flip(['dbname', 'host', 'port', 'unix_socket', 'user', 'password']));
      $params['storage_id'] = $storage->getShortId();
      fwrite($pipes[0], json_encode($params, JSON_THROW_ON_ERROR) . "\n");
      stream_set_timeout($pipes[1], 15);
      $root = fgets($pipes[1]);
      if ($root === false || !ctype_digit(trim($root))) {
        throw new RuntimeException('Unable to prepare concurrent storage root.');
      }
      $rootId = (int)trim($root);
      $entityManager->beginTransaction();
      $transactionStarted = true;
      fwrite($pipes[0], "commit\n");
      $started = microtime(true);
      $storage->synchronize();
      self::assertGreaterThan(0.5, microtime(true) - $started);
      self::assertSame($rootId, (int)$connection->fetchOne(
        'SELECT root_id FROM DatabaseStorages WHERE storage_id = ?',
        [$storage->getShortId()],
      ));
    } finally {
      if ($transactionStarted && $entityManager->isTransactionActive()) {
        $entityManager->rollBack();
      }
      $entityManager->clear();
      fclose($pipes[0]);
      fclose($pipes[1]);
      $errors = stream_get_contents($pipes[2]);
      fclose($pipes[2]);
      $status = proc_close($process);
      if ($rootId !== null) {
        $connection = $entityManager->getConnection();
        $connection->executeStatement(
          'DELETE FROM DatabaseStorages WHERE storage_id = ? AND root_id = ?',
          [$storage->getShortId(), $rootId],
        );
        $connection->executeStatement('DELETE FROM DatabaseStorageDirEntries WHERE id = ?', [$rootId]);
      }
      self::assertSame(0, $status, $errors);
    }
  }

  /** @return void */
  #[Attributes\Depends('testApplyMigrations')]
  public function testDebitMandateFinanceStorage(): void
  {
    $entityManager = $this->getEntityManager();
    $participant = $entityManager->find(Entities\ProjectParticipant::class, [
      'project' => self::$projectId,
      'musician' => self::$musicianId,
    ]);
    $musician = $participant->getMusician();
    $project = $participant->getProject();
    $participantStorage = new DatabaseStorage\ProjectParticipantsStorage([
      'configService' => $this->mockProvider->getConfigService(),
      'participant' => $participant,
    ]);
    $financeStorage = new DatabaseStorage\DebitMandatesStorage([
      'configService' => $this->mockProvider->getConfigService(),
    ]);
    $mandate = new Entities\SepaDebitMandate()
      ->setMusician($musician)
      ->setProject($project)
      ->setSepaBankAccount($musician->getSepaBankAccounts()->first())
      ->setMandateReference('MANDATE-1')
      ->setSequence(1)
      ->setNonRecurring(false)
      ->setMandateDate('2099-01-01');
    $file = new Entities\EncryptedFile('mandate', 'signed', 'application/octet-stream', $musician);

    $entityManager->beginTransaction();
    try {
      $entityManager->persist($file);
      $entityManager->persist($mandate);
      $participantLink = $participantStorage->addDebitMandate($mandate, $file, flush: false);
      $mandate->setWrittenMandate($participantLink);
      $entityManager->flush();
      self::assertSame('MANDATE-1', $participantLink->getName());

      $financeStorage->synchronize();
      $root = $entityManager->getRepository(Entities\DatabaseStorage::class)
        ->findOneBy(['storageId' => $financeStorage->getShortId()])->getRoot();
      $musicianFolder = $root->getFolderByName($musician->getUserIdSlug());
      $projectFolder = $musicianFolder->getFolderByName($project->getName());
      self::assertSame($file, $projectFolder->getFileByName('MANDATE-1')->getFile());
      self::assertSame($file, $participantLink->getFile());
      $filePath = $musician->getUserIdSlug() . '/' . $project->getName() . '/MANDATE-1';
      $stream = $financeStorage->readStream($filePath);
      self::assertIsResource($stream);
      self::assertSame('signed', stream_get_contents($stream));
      fclose($stream);
      self::assertFalse($financeStorage->isUpdatable($filePath));
      self::assertFalse($financeStorage->fopen($filePath, 'w'));
      self::assertFalse($financeStorage->unlink($filePath));
      self::assertFalse($financeStorage->mkdir($musician->getUserIdSlug() . '/new-folder'));
      self::assertSame($file, $participantLink->getFile());

      $mandate->setDeleted(new DateTimeImmutable('+1 day'));
      $entityManager->flush();
      $financeStorage->synchronize();
      self::assertNotNull($projectFolder->getFileByName('MANDATE-1'));

      $mandate->setDeleted(new DateTimeImmutable('-1 minute'));
      $entityManager->flush();
      $revokedName = $this->nodeNames()->invalidatedDebitMandates();
      $blocker = $projectFolder->addDocument($file, $revokedName);
      $entityManager->persist($blocker);
      $entityManager->flush();
      try {
        $financeStorage->synchronize();
        self::fail('A file occupying the revoked folder must prevent reconciliation.');
      } catch (DatabaseEntityExistsException $exception) {
        self::assertStringContainsString('not a directory', $exception->getMessage());
        self::assertSame($blocker, $exception->existingEntity);
      }
      self::assertSame($file, $projectFolder->getFileByName('MANDATE-1')->getFile());
      self::assertSame($file, $participantLink->getFile());
      self::assertSame(
        $file->getId(),
        (int)$entityManager->getConnection()->fetchOne(
          'SELECT file_id FROM DatabaseStorageDirEntries WHERE id = ?',
          [$participantLink->getId()],
        ),
      );
      $blocker->setFile(null)->setParent(null);
      $entityManager->remove($blocker);
      $entityManager->flush();
      $financeStorage->synchronize();
      self::assertNull($projectFolder->getFileByName('MANDATE-1'));
      self::assertSame($file, $projectFolder->getFolderByName($revokedName)->getFileByName('MANDATE-1')->getFile());
      self::assertSame($file, $participantLink->getFile());

      $mandate->setDeleted(null);
      $entityManager->flush();
      $financeStorage->synchronize();
      self::assertSame($file, $projectFolder->getFileByName('MANDATE-1')->getFile());
      self::assertNull($projectFolder->getFolderByName($revokedName));
      $financeStorage->synchronize();
      self::assertSame($file, $projectFolder->getFileByName('MANDATE-1')->getFile());

      $replacement = new Entities\EncryptedFile('replacement', 'new', 'application/octet-stream', $musician);
      $entityManager->persist($replacement);
      $participantLink->setFile($replacement);
      $entityManager->flush();
      $financeStorage->synchronize();
      self::assertSame($replacement, $projectFolder->getFileByName('MANDATE-1')->getFile());

      $mandate->setWrittenMandate(null);
      $entityManager->flush();
      $financeStorage->synchronize();
      self::assertNull($root->getFolderByName($musician->getUserIdSlug()));
    } finally {
      $entityManager->rollBack();
      $entityManager->clear();
      Entities\DatabaseStorageFile::clearOrphans();
    }
  }

  /** @return void */
  #[Attributes\Depends('testApplyMigrations')]
  public function testDebitMandateReusesPersistedFile(): void
  {
    $expectedName = 'PERSISTED-1.pdf';
    $entityManager = $this->getEntityManager();
    $participant = $entityManager->find(Entities\ProjectParticipant::class, [
      'project' => self::$projectId,
      'musician' => self::$musicianId,
    ]);
    $musician = $participant->getMusician();
    $participantStorage = new DatabaseStorage\ProjectParticipantsStorage([
      'configService' => $this->mockProvider->getConfigService(),
      'participant' => $participant,
    ]);
    $storage = new DatabaseStorage\DebitMandatesStorage([
      'configService' => $this->mockProvider->getConfigService(),
    ]);
    $mandate = new Entities\SepaDebitMandate()
      ->setMusician($musician)
      ->setProject($participant->getProject())
      ->setSepaBankAccount($musician->getSepaBankAccounts()->first())
      ->setMandateReference('PERSISTED-1')
      ->setSequence(1)
      ->setNonRecurring(false)
      ->setMandateDate('2099-01-01');
    self::assertSame($expectedName, new ReflectionMethod($storage, 'getDebitMandateFileName')->invoke($storage, $mandate, 'PdF'));
    $file = new Entities\EncryptedFile('mandate.PDF', 'signed', 'application/pdf', $musician);

    $entityManager->beginTransaction();
    try {
      $entityManager->persist($file);
      $entityManager->persist($mandate);
      $participantLink = $participantStorage->addDebitMandate($mandate, $file, flush: false);
      self::assertSame($expectedName, $participantLink->getName());
      $mandate->setWrittenMandate($participantLink);
      $entityManager->flush();
      $storage->synchronize();
      $root = $entityManager->getRepository(Entities\DatabaseStorage::class)
        ->findOneBy(['storageId' => $storage->getShortId()])->getRoot();
      $folder = $root->getFolderByName($musician->getUserIdSlug())
        ->getFolderByName($participant->getProject()->getName());
      $entry = $folder->getFileByName($expectedName);
      $entryId = $entry->getId();
      $connection = $entityManager->getConnection();
      $connection->executeStatement(
        'UPDATE DatabaseStorageDirEntries SET name = ? WHERE id = ?',
        ['PERSISTED-1.PDF', $participantLink->getId()],
      );
      $entityManager->refresh($participantLink);

      $storage->synchronize();
      $storage->synchronize();

      self::assertSame($entry, $folder->getFileByName($expectedName));
      self::assertSame($entryId, (int)$connection->fetchOne(
        'SELECT id FROM DatabaseStorageDirEntries WHERE parent_id = ? AND name = ?',
        [$folder->getId(), $expectedName],
      ));
      self::assertSame($file, $entry->getFile());
      self::assertSame($file, $participantLink->getFile());
      self::assertNotSame($participantLink, $entry);
      self::assertSame($participantLink, $mandate->getWrittenMandate());
      self::assertSame('PERSISTED-1.PDF', $participantLink->getName());
      self::assertCount(1, $folder->getDocuments());

      $connection->executeStatement(
        'UPDATE DatabaseStorageDirEntries SET name = ? WHERE id = ?',
        ['PERSISTED-1.PDF', $entryId],
      );
      $entityManager->refresh($entry);
      $storage->synchronize();
      $storage->synchronize();
      $replacement = $folder->getFileByName($expectedName);
      self::assertNotNull($replacement);
      self::assertNotSame($entryId, $replacement->getId());
      self::assertSame($file, $replacement->getFile());
      self::assertSame($participantLink, $mandate->getWrittenMandate());
      self::assertSame($file, $participantLink->getFile());
      self::assertSame(
        $participantLink->getId(),
        (int)$connection->fetchOne(
          'SELECT written_mandate_id FROM SepaDebitMandates WHERE musician_id = ? AND sequence = ?',
          [$musician->getId(), $mandate->getSequence()],
        ),
      );
      self::assertCount(1, $folder->getDocuments());
    } finally {
      $entityManager->rollBack();
      $entityManager->clear();
      Entities\DatabaseStorageFile::clearOrphans();
    }
  }

  /** @return void */
  #[Attributes\Depends('testApplyMigrations')]
  public function testDebitMandateOutermostRollbackAndRetry(): void
  {
    $entityManager = $this->getEntityManager();
    $participant = $entityManager->find(Entities\ProjectParticipant::class, [
      'project' => self::$projectId,
      'musician' => self::$musicianId,
    ]);
    $musician = $participant->getMusician();
    $project = $participant->getProject();
    $participantStorage = new DatabaseStorage\ProjectParticipantsStorage([
      'configService' => $this->mockProvider->getConfigService(),
      'participant' => $participant,
    ]);
    $mandate = new Entities\SepaDebitMandate()
      ->setMusician($musician)
      ->setProject($project)
      ->setSepaBankAccount($musician->getSepaBankAccounts()->first())
      ->setMandateReference('ROLLBACK-1')
      ->setSequence(1)
      ->setNonRecurring(false)
      ->setMandateDate('2099-01-01');
    $file = new Entities\EncryptedFile('mandate', 'signed', 'application/octet-stream', $musician);
    $entityManager->beginTransaction();
    try {
      $entityManager->persist($file);
      $entityManager->persist($mandate);
      $link = $participantStorage->addDebitMandate($mandate, $file, flush: false);
      $mandate->setWrittenMandate($link);
      $mandate->setMandateReference('invalid/path');
      $entityManager->flush();
      $entityManager->commit();
    } catch (\Throwable $exception) {
      if ($entityManager->isTransactionActive()) {
        $entityManager->rollBack();
      }
      throw $exception;
    }

    $linkId = $link->getId();
    $fileId = $file->getId();
    $path = $musician->getUserIdSlug() . '/' . $project->getName() . '/ROLLBACK-1';
    $storage = new DatabaseStorage\DebitMandatesStorage([
      'configService' => $this->mockProvider->getConfigService(),
    ]);
    $connection = $entityManager->getConnection();
    self::assertFalse($entityManager->isTransactionActive());
    self::assertFalse($connection->fetchOne(
      'SELECT id FROM DatabaseStorages WHERE storage_id = ?',
      [$storage->getShortId()],
    ));
    $rootCount = (int)$connection->fetchOne(
      "SELECT COUNT(*) FROM DatabaseStorageDirEntries WHERE name = '' AND type = 'folder'",
    );
    try {
      $storage->synchronize();
      self::fail('An invalid mandate path must prevent reconciliation.');
    } catch (\UnexpectedValueException $exception) {
      self::assertStringContainsString('invalid storage path component', $exception->getMessage());
    }
    self::assertFalse($entityManager->isTransactionActive());
    $connection = $entityManager->getConnection();
    self::assertFalse($connection->fetchOne(
      'SELECT id FROM DatabaseStorages WHERE storage_id = ?',
      [$storage->getShortId()],
    ));
    self::assertSame($rootCount, (int)$connection->fetchOne(
      "SELECT COUNT(*) FROM DatabaseStorageDirEntries WHERE name = '' AND type = 'folder'",
    ));
    self::assertSame($fileId, (int)$connection->fetchOne(
      'SELECT file_id FROM DatabaseStorageDirEntries WHERE id = ?',
      [$linkId],
    ));

    $entityManager->clear();
    $mandate = $entityManager->find(Entities\SepaDebitMandate::class, [
      'musician' => self::$musicianId,
      'sequence' => 1,
    ]);
    $mandate->setMandateReference('ROLLBACK-1');
    $entityManager->flush();
    $storage = new DatabaseStorage\DebitMandatesStorage([
      'configService' => $this->mockProvider->getConfigService(),
    ]);
    $storage->synchronize();
    $stream = $storage->readStream($path);
    self::assertIsResource($stream);
    self::assertSame('signed', stream_get_contents($stream));
    fclose($stream);
    self::assertSame($fileId, (int)$connection->fetchOne(
      'SELECT file_id FROM DatabaseStorageDirEntries WHERE id = ?',
      [$linkId],
    ));
  }

  /** @return void */
  #[Attributes\Depends('testDebitMandateOutermostRollbackAndRetry')]
  public function testConcurrentDebitMandateReconciliations(): void
  {
    $entityManager = $this->getEntityManager();
    $entityManager->clear();
    $mandate = $entityManager->find(Entities\SepaDebitMandate::class, [
      'musician' => self::$musicianId,
      'sequence' => 1,
    ]);
    $musician = $mandate->getMusician();
    $project = $mandate->getProject();
    $fileId = $mandate->getWrittenMandate()->getFile()->getId();
    $oldPath = $musician->getUserIdSlug() . '/' . $project->getName() . '/ROLLBACK-1';
    $newPath = $musician->getUserIdSlug() . '/' . $project->getName() . '/UPDATED-1';
    $storage = new DatabaseStorage\DebitMandatesStorage([
      'configService' => $this->mockProvider->getConfigService(),
    ]);
    $databaseProvider = \OCP\Server::get(\OCA\RotDrop\Tests\DatabaseProvider::class);
    $database = $databaseProvider->getDatabaseConfig();
    $process = proc_open([PHP_BINARY, '-d', 'xdebug.mode=off', __DIR__ . '/../../../Fixtures/DebitMandatesSynchronizationWorker.php'], [
      0 => ['pipe', 'r'],
      1 => ['pipe', 'w'],
      2 => ['pipe', 'w'],
    ], $pipes);
    self::assertIsResource($process);
    $transactionStarted = false;
    try {
      fwrite($pipes[0], json_encode([
        'databaseName' => $database->databaseName,
        'databaseServer' => $database->databaseServer,
        'databaseUser' => $database->databaseUser,
        'databasePassword' => $database->databasePassword,
      ], JSON_THROW_ON_ERROR) . "\n");
      stream_set_timeout($pipes[1], 60);
      self::assertSame("READY\n", fgets($pipes[1]));
      $entityManager->beginTransaction();
      $transactionStarted = true;
      $mandate->setMandateReference('UPDATED-1');
      $entityManager->flush();
      $storage->synchronize();
      fwrite($pipes[0], "synchronize\n");
      self::assertSame("SYNCHRONIZING\n", fgets($pipes[1]));
      usleep(1500000);
      self::assertTrue(proc_get_status($process)['running'], 'The second reconciliation must wait for the first.');
      $entityManager->commit();
      $transactionStarted = false;
      $completion = fgets($pipes[1]);
      self::assertIsString($completion);
      self::assertStringStartsWith('DONE ', $completion);
      self::assertGreaterThan(0.5, (float)substr($completion, 5));
      $entityManager->clear();
      $storage = new DatabaseStorage\DebitMandatesStorage([
        'configService' => $this->mockProvider->getConfigService(),
      ]);
      self::assertFalse($storage->file_exists($oldPath));
      $stream = $storage->readStream($newPath);
      self::assertIsResource($stream);
      self::assertSame('signed', stream_get_contents($stream));
      fclose($stream);
      $mandate = $entityManager->find(Entities\SepaDebitMandate::class, [
        'musician' => self::$musicianId,
        'sequence' => 1,
      ]);
      self::assertSame($fileId, $mandate->getWrittenMandate()->getFile()->getId());
    } finally {
      if ($transactionStarted && $entityManager->isTransactionActive()) {
        $entityManager->rollBack();
      }
      fclose($pipes[0]);
      fclose($pipes[1]);
      $errors = stream_get_contents($pipes[2]);
      fclose($pipes[2]);
      $status = proc_close($process);
      self::assertSame(0, $status, $errors);
    }
  }

  /**
   * This is quas a tearDownAfterClass() but we need some mocked / stubbed
   * classes for the entity-manager.
   *
   * @return void
   */
  #[Attributes\Depends('testApplyMigrations')]
  #[Attributes\Depends('testParticipantFinancialDocumentLinks')]
  #[Attributes\Depends('testDedicatedAndParticipantLinks')]
  #[Attributes\Depends('testDebitMandateRootInitializationFromLockedStorageRow')]
  #[Attributes\Depends('testDebitMandateFirstAccessWaitsForConcurrentRootCreation')]
  #[Attributes\Depends('testDebitMandateFinanceStorage')]
  #[Attributes\Depends('testDebitMandateReusesPersistedFile')]
  #[Attributes\Depends('testDebitMandateOutermostRollbackAndRetry')]
  #[Attributes\Depends('testConcurrentDebitMandateReconciliations')]
  public function testUnapplyMigrations(): void
  {
    $this->unapplyMigrations();
    self::$migrationsApplied = false;
  }
}
