<?php
/**
 * Orchestra member, musician and project management application.
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @copyright 2026 Claus-Justus Heine
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Integration;

use DateTimeImmutable;
use Exception;
use OCA\CAFEVDB\AppInfo\Application;
use OCA\CAFEVDB\Common\Transliterator;
use OCA\CAFEVDB\Common\UndoableBusinessContactMigration;
use OCA\CAFEVDB\Common\UndoableRunQueue;
use OCA\CAFEVDB\Command\ParticipantFieldContextAudit;
use OCA\CAFEVDB\Crypto\AsymmetricKeyService;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipationContext;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipationStatus;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipantFieldDataType;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipantFieldMultiplicity;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities;
use OCA\CAFEVDB\Database\EntityManager;
use OCA\CAFEVDB\Events\EntityManagerBoundEvent;
use OCA\CAFEVDB\Listener\ContactsCardEventListener;
use OCA\CAFEVDB\Listener\GroupListener;
use OCA\CAFEVDB\Listener\GroupMembershipListener;
use OCA\CAFEVDB\Service\AuthorizationService;
use OCA\CAFEVDB\Service\MountAuthenticationService;
use OCA\CAFEVDB\Service\MusicianService;
use OCA\CAFEVDB\Service\ParticipantFileAuditService;
use OCA\CAFEVDB\Service\ProjectParticipantFieldsService;
use OCA\CAFEVDB\Service\ProjectService;
use OCA\CAFEVDB\Service\WopiCredentialStore;
use OCA\CAFEVDB\Service\WopiRequestService;
use OCA\CAFEVDB\Settings\ConfigConstants;
use OCA\CAFEVDB\Storage\Database\Factory;
use OCA\CAFEVDB\Storage\Database\LostAndFoundStorage;
use OCA\CAFEVDB\Storage\Database\MountProvider;
use OCA\CAFEVDB\Storage\Database\ProjectParticipantsStorage;
use OCA\CAFEVDB\Storage\UserStorage;
use OCA\CAFEVDB\Exceptions\UndoableRunQueueException;
use OCA\CAFEVDB\Tests\MockProvider;
use OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Service\GroupFoldersService;
use OCA\GroupFolders\Folder\FolderManager;
use OCA\GroupFolders\Mount\FolderStorageManager;
use OC\Files\Filesystem;
use OC\Files\Mount\MountPoint;
use OC\Files\View;
use OC\Lock\DBLockingProvider;
use OC\Lock\MemcacheLockingProvider;
use OC\EventDispatcher\EventDispatcher;
use OC\EventDispatcher\ServiceEventListener;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Authentication\LoginCredentials\IStore as ICredentialsStore;
use OCP\Config\IUserConfig;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\Config\IMountProviderCollection;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Mount\IMountManager;
use OCP\Files\NotPermittedException;
use OCP\IDBConnection;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Console\IInput;
use OCP\Console\IOutput;
use OCP\L10N\IFactory as IL10NFactory;
use OCP\Lock\LockedException;
use OCP\Lock\ILockingProvider;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;
use RuntimeException;
use Symfony\Component\EventDispatcher\EventDispatcherInterface as SymfonyEventDispatcher;
use Symfony\Component\Console\Application as ConsoleApplication;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

/** @SuppressWarnings(PHPMD.CouplingBetweenObjects) */
#[CoversNothing]
class AuthenticatedDebitMandateMountTest extends TestCase
{
  use \OCA\CAFEVDB\Tests\Unit\Database\Doctrine\EnableDeprecationsTrait;
  use \OCA\CAFEVDB\Tests\Unit\Database\Doctrine\ORM\Entities\EntityGeneratorTrait;
  use \OCA\CAFEVDB\Tests\Unit\Maintenance\Migrations\SetupMigrationTrait;
  use \OCA\CAFEVDB\Tests\Unit\Service\SetupCalendarBackendTrait;

  /** @return void */
  #[RunInSeparateProcess]
  #[PreserveGlobalState(false)]
  public function testAuthenticatedFinanceAndDualRoleMountsThroughFilesystem(): void
  {
    self::enableDeprecations();
    Server::get(IAppManager::class)->loadApp('groupfolders');
    $users = Server::get(IUserManager::class);
    $groups = Server::get(IGroupManager::class);
    $session = Server::get(IUserSession::class);
    $credentials = Server::get(ICredentialsStore::class);
    $userConfig = Server::get(IUserConfig::class);
    $request = Server::get(IRequest::class);
    $root = Server::get(IRootFolder::class);
    $mounts = Server::get(IMountManager::class);
    $providers = Server::get(IMountProviderCollection::class);
    $mountCache = $providers->getMountCache();
    $connection = Server::get(IDBConnection::class);
    $logger = Server::get(LoggerInterface::class);
    $folderManager = Server::get(FolderManager::class);
    $folderStorageManager = Server::get(FolderStorageManager::class);
    $l10n = Server::get(IL10NFactory::class)->get(Application::getAppName());
    $groupFolders = new GroupFoldersService($logger, $root, $folderManager, $folderStorageManager, $l10n);

    $uid = 'cafevdb-mount-' . bin2hex(random_bytes(6));
    $password = 'integration-test-password';
    $folderName = 'CAFEVDBIntegration-' . $uid;
    $groupBase = $uid . '-group';
    $groupId = $groupBase . AuthorizationService::FINANCE_GROUP_SUFFIX;
    self::assertNull($groups->get($groupId));
    $dispatcher = Server::get(IEventDispatcher::class);
    $suspendedListeners = $this->suspendFixtureListeners($dispatcher);
    $group = null;
    $user = null;
    $folderId = null;
    $mockProvider = null;
    $migrationsApplied = false;
    $providerRegistry = null;
    $previousProvider = null;
    try {
      $group = $groups->createGroup($groupId);
      self::assertInstanceOf(IGroup::class, $group);
      $user = $users->createUser($uid, $password);
      self::assertInstanceOf(IUser::class, $user);
      $group->addUser($user);
      self::assertTrue($session->login($uid, $password));
      self::assertTrue($session->isLoggedIn());
      self::assertSame($uid, $session->getUser()->getUID());
      self::assertSame($uid, $credentials->getLoginCredentials()->getUID());

      $folderId = $folderManager->createFolder($folderName);
      $folderManager->addApplicableGroup($folderId, $groupId);
      $folderInfo = $groupFolders->getFolderForUser($folderName, $user);
      self::assertNotNull($folderInfo);
      self::assertNotSame(0, $folderInfo->permissions & \OCP\Constants::PERMISSION_READ);
      Filesystem::tearDown();
      Filesystem::initMountPoints($user);
      self::assertSame(
        '/' . $uid . '/files/' . $folderName . '/',
        $mounts->find('/' . $uid . '/files/' . $folderName . '/')->getMountPoint(),
      );
      $userFolder = $root->getUserFolder($uid);
      $shared = $userFolder->get($folderName);
      self::assertInstanceOf(Folder::class, $shared);
      $shared->newFolder('Finance');
      $shared->newFolder('Projects');
      Filesystem::tearDown();

      $this->mockProvider = $mockProvider = AuthenticatedMountMockProvider::create($this);
      $mockProvider->useGroupBase($groupBase);
      $this->mockProvider->registerClassInstance(IUserSession::class, $session, global: true);
      $this->mockProvider->registerClassInstance(ICredentialsStore::class, $credentials, global: true);
      $this->mockProvider->registerClassInstance(GroupFoldersService::class, $groupFolders);
      $authorization = new AuthorizationService(
        $uid,
        $groups,
        $groups->getSubAdmin(),
        $users,
        Application::getAppName(),
        $this->mockProvider->getCloudConfig(),
        $this->mockProvider->getLoggerInterface(),
      );
      $this->mockProvider->registerClassInstance(AuthorizationService::class, $authorization);
      self::assertTrue($authorization->authorized($uid, AuthorizationService::PERMISSION_FINANCE));
      $appContainer = $this->mockProvider->getAppContainer();
      $keyService = $appContainer->get(AsymmetricKeyService::class);
      $mockProvider->useKeyService($keyService);
      $this->generateCalendarBackend();
      $this->applyMigrations('latest');
      $migrationsApplied = true;
      $this->generateProjectParticipant(persist: true, now: new DateTimeImmutable('2099-01-01'), delete: false);
      $this->generateInstruments(persist: true);
      $this->participant->setParticipationStatus(EnumParticipationStatus::ASSOCIATED);
      $this->generateYesNoField(persist: true);
      $entityManager = $this->getEntityManager();
      self::assertSame($uid, $entityManager->getUserId());
      self::assertTrue($this->participant->hasParticipationContext(EnumParticipationContext::PARTICIPANTS));
      self::assertTrue($this->participant->hasParticipationContext(EnumParticipationContext::ASSOCIATES));

      $config = $this->mockProvider->getConfigService();
      foreach ([
        ConfigConstants::SHARED_FOLDER => $folderName,
        ConfigConstants::PROJECTS_FOLDER => 'Projects',
        ConfigConstants::PROJECT_PARTICIPANTS_FOLDER => 'participants',
        ConfigConstants::PROJECT_BUSINESS_CONTACTS_FOLDER => 'BusinessContacts',
        ConfigConstants::FINANCE_FOLDER => 'Finance',
        ConfigConstants::TRANSACTIONS_FOLDER => 'Transactions',
        ConfigConstants::BALANCES_FOLDER => 'Balances',
      ] as $key => $value) {
        self::assertTrue($config->setConfigValue($key, $value));
      }

      $participantStorage = new ProjectParticipantsStorage([
        'configService' => $config,
        'participant' => $this->participant,
      ]);
      $mandate = new Entities\SepaDebitMandate()
        ->setMusician($this->musician)
        ->setProject($this->project)
        ->setSepaBankAccount($this->musician->getSepaBankAccounts()->first())
        ->setMandateReference('MOUNT-1')
        ->setSequence(1)
        ->setNonRecurring(false)
        ->setMandateDate('2099-01-01');
      $file = new Entities\EncryptedFile('mandate', 'signed mandate', 'application/octet-stream', $this->musician);
      $entityManager->beginTransaction();
      $entityManager->persist($file);
      $entityManager->persist($mandate);
      $link = $participantStorage->addDebitMandate($mandate, $file, flush: false);
      $mandate->setWrittenMandate($link);
      $entityManager->flush();
      $entityManager->commit();
      $linkId = $link->getId();
      $documentFolder = $link->getParent()->getName();
      $documentName = $link->getName();
      $projectService = $appContainer->get(ProjectService::class);
      $projectPath = $folderName . '/Projects/' . $projectService->getProjectPathPrefix($this->project);
      $participantPaths = [
        $projectPath . '/participants/' . $this->musician->getUserIdSlug(),
        $projectPath . '/BusinessContacts/_NoOrganization/' . $this->musician->getUserIdSlug(),
      ];
      foreach ($participantPaths as $relativePath) {
        $parent = $shared;
        foreach (explode('/', substr($relativePath, strlen($folderName) + 1)) as $component) {
          $parent = $parent->nodeExists($component) ? $parent->get($component) : $parent->newFolder($component);
          self::assertInstanceOf(Folder::class, $parent);
        }
      }
      $userStorage = new UserStorage($session, $appContainer, $root, $logger, $mockProvider->getL10N());
      $this->assertCloudFieldPathLocks($userFolder, $participantPaths[0], $entityManager, $userStorage);
      $entityManager->clear();
      $logEntries = $entityManager->getRepository(Entities\LogEntry::class);
      self::assertInstanceOf(\DateTimeInterface::class, $logEntries->modificationTime());
      self::assertNull($logEntries->modificationTime('nonexistent-entity'));
      $clubProjectId = (int)$config->getConfigValue(ConfigConstants::CLUB_MEMBER_PROJECT_ID_KEY, 0);
      $audit = (new ParticipantFileAuditService($entityManager->getConnection(), $clubProjectId))->audit();
      self::assertGreaterThanOrEqual(1, $audit['summary']['document_references']);
      self::assertSame([], array_values(array_filter(
        $audit['findings'],
        static fn(array $finding) => ($finding['file_id'] ?? null) === $file->getId(),
      )));

      $authentication = new MountAuthenticationService(
        $session,
        $request,
        $this->mockProvider->getEncryptionService(),
        $appContainer->get(WopiCredentialStore::class),
        $appContainer,
        $logger,
        new WopiRequestService($request, $appContainer),
      );
      self::assertTrue($authentication->authenticate($user));
      $provider = new MountProvider(
        $config,
        $authorization,
        new Factory($config),
        $mountCache,
        $connection,
        $session,
        $authentication,
      );
      $providerRegistry = new ReflectionProperty($providers, 'providers');
      $previousProvider = $providerRegistry->getValue($providers)[MountProvider::class] ?? null;
      $providers->registerProvider($provider);
      Filesystem::initMountPoints($user);

      $mountName = $config->getAppL10n()->t('debit-mandates');
      $mountPath = '/' . $uid . '/files/' . $folderName . '/Finance/' . $mountName . '/';
      $mount = $mounts->find($mountPath);
      self::assertInstanceOf(MountPoint::class, $mount);
      self::assertSame($mountPath, $mount->getMountPoint());
      self::assertSame(MountProvider::class, $mount->getMountProvider());
      self::assertSame(MountProvider::MOUNT_TYPE, $mount->getMountType());
      self::assertTrue($mount->getOption('readonly', false));
      self::assertTrue($mount->getOption('authenticated', false));
      self::assertFalse($mount->getOption('enable_sharing', true));

      $path = $folderName . '/Finance/' . $mountName . '/'
        . $this->musician->getUserIdSlug() . '/' . $this->project->getName() . '/MOUNT-1';
      self::assertFalse($root->getUserFolder($uid)->nodeExists($path));
      $appContainer->get(Factory::class)->getDebitMandatesStorage()->synchronize();
      $mountedFile = $root->getUserFolder($uid)->get($path);
      self::assertInstanceOf(File::class, $mountedFile);
      self::assertSame('signed mandate', $mountedFile->getContent());
      try {
        $mountedFile->putContent('changed');
        self::fail('The finance mount must reject writes.');
      } catch (NotPermittedException $exception) {
        self::assertSame('signed mandate', $mountedFile->getContent());
      }

      $documents = $config->getAppL10n()->t('Documents');
      $participantMountPaths = array_map(
        static fn(string $path): string => '/' . $uid . '/files/' . $path . '/' . $documents . '/',
        $participantPaths,
      );
      $ids = [];
      foreach ($participantMountPaths as $participantMountPath) {
        $participantMount = $mounts->find($participantMountPath);
        self::assertSame($participantMountPath, $participantMount->getMountPoint());
        self::assertTrue($participantMount->getOption('readonly', false));
        $participantFile = $root->getUserFolder($uid)->get(
          substr($participantMountPath, strlen('/' . $uid . '/files/')) . $documentFolder . '/' . $documentName,
        );
        self::assertInstanceOf(File::class, $participantFile);
        self::assertSame('signed mandate', $participantFile->getContent());
        try {
          $participantFile->putContent('changed');
          self::fail('The participant document mount must reject writes.');
        } catch (NotPermittedException $exception) {
          self::assertSame('signed mandate', $participantFile->getContent());
        }
        $ids[] = $participantFile->getId();
      }
      self::assertGreaterThan(0, $ids[0]);
      self::assertSame($ids[0], $ids[1]);

      $entityManager->beginTransaction();
      $entry = $entityManager->find(Entities\DatabaseStorageFile::class, $linkId);
      self::assertNotNull($entry);
      $entry->setName('renamed-mandate');
      $entityManager->flush();
      $entityManager->commit();
      $mountedParticipantStorage = $appContainer->get(Factory::class)
        ->getProjectParticipantsStorage($this->participant);
      $appContainer->get(\OCA\CAFEVDB\Storage\Database\CacheNotifier::class)
        ->notifyStorageIds([$mountedParticipantStorage->getShortId()]);
      Filesystem::tearDown();
      Filesystem::initMountPoints($user);
      foreach ($participantPaths as $path) {
        $folder = $root->getUserFolder($uid)->get($path . '/' . $documents . '/' . $documentFolder);
        self::assertInstanceOf(Folder::class, $folder);
        self::assertFalse($folder->nodeExists($documentName));
        $participantFile = $folder->get('renamed-mandate');
        self::assertInstanceOf(File::class, $participantFile);
        self::assertSame('signed mandate', $participantFile->getContent());
        self::assertSame($ids[0], $participantFile->getId());
      }
      $resolved = $root->getUserFolder($uid)->getById($ids[0]);
      self::assertNotEmpty($resolved);
      foreach ($resolved as $node) {
        self::assertInstanceOf(File::class, $node);
        self::assertSame('renamed-mandate', $node->getName());
        self::assertSame('signed mandate', $node->getContent());
      }
      $this->assertOrganizationChanges($user, $projectPath, $documentFolder, $ids[0]);
      $this->assertBusinessContactMigrationMoves(
        $user,
        $participantPaths,
        $documents,
        $documentFolder,
        'renamed-mandate',
        $ids[0],
      );
    } finally {
      try {
        try {
          if ($migrationsApplied && $this->entityManager->isTransactionActive()) {
            $this->entityManager->rollback();
          }
        } finally {
          Filesystem::tearDown();
          if ($mockProvider !== null) {
            $mockProvider->registerClassInstance(IUserConfig::class, $userConfig, global: true);
          }
          if ($folderId !== null) {
            $folderManager->removeFolder($folderId);
          }
          if ($user instanceof IUser) {
            $user->delete();
          }
          if ($group instanceof IGroup) {
            $group->delete();
          }
          $session->logout();
          Entities\DatabaseStorageFile::clearOrphans();
        }
      } finally {
        try {
          if ($providerRegistry !== null) {
            $registeredProviders = $providerRegistry->getValue($providers);
            if ($previousProvider === null) {
              unset($registeredProviders[MountProvider::class]);
            } else {
              $registeredProviders[MountProvider::class] = $previousProvider;
            }
            $providerRegistry->setValue($providers, $registeredProviders);
          }
        } finally {
          try {
            if ($migrationsApplied) {
              $this->unapplyMigrations();
            }
          } finally {
            foreach ($suspendedListeners as [$event, $listener, $priority]) {
              $dispatcher->addListener($event, $listener, $priority);
            }
          }
        }
      }
    }
  }

  /**
   * @param Folder $root
   * @param string $participantPath
   * @param EntityManager $entityManager
   * @param UserStorage $storage
   *
   * @return void
   */
  private function assertCloudFieldPathLocks(
    Folder $root,
    string $participantPath,
    EntityManager $entityManager,
    UserStorage $storage,
  ): void {
    self::assertSame($root->getPath(), $storage->get('')?->getPath(), 'The lock and competing view must use the same user root.');
    $participant = $root->get($participantPath);
    self::assertInstanceOf(Folder::class, $participant);
    $folder = $participant->newFolder('LockRegression');
    $source = $participant->newFile('source-lock-test.txt', 'source');
    $sourcePath = $participantPath . '/source-lock-test.txt';
    $path = $participantPath . '/LockRegression';
    $competingProvider = $this->newCompetingLockProvider();
    $competingView = new View($root->getPath());
    (new ReflectionProperty(View::class, 'lockingProvider'))->setValue($competingView, $competingProvider);
    self::assertTrue($competingView->is_dir($path));
    self::assertTrue($competingView->file_exists($sourcePath));
    $entityManager->beginTransaction();
    $entityManager->beginTransaction();
    $entityManager->holdTransactionLock($path, static fn() => $storage->lockPathExclusive($path));
    $this->assertConcurrentOperationBlocked(
      $competingProvider,
      static fn() => $competingView->lockFile($path, ILockingProvider::LOCK_SHARED),
    );
    $entityManager->commit();
    $this->assertConcurrentOperationBlocked(
      $competingProvider,
      static fn() => $competingView->lockFile($path, ILockingProvider::LOCK_SHARED),
    );
    $this->assertConcurrentOperationBlocked(
      $competingProvider,
      static fn() => $competingView->file_put_contents($path . '/blocked.txt', 'blocked'),
    );
    $this->assertConcurrentOperationBlocked(
      $competingProvider,
      static fn() => $competingView->rename($sourcePath, $path . '/moved.txt'),
    );
    $this->assertConcurrentOperationBlocked(
      $competingProvider,
      static fn() => $competingView->copy($sourcePath, $path . '/copied.txt'),
    );
    self::assertTrue($participant->nodeExists('source-lock-test.txt'));
    self::assertSame([], $folder->getDirectoryListing());
    $entityManager->commit();
    $folder->newFile('after-commit.txt', 'allowed')->delete();
    $folder->delete();
    $source->delete();

    $missingPath = $participantPath . '/MissingLockRegression';
    $entityManager->beginTransaction();
    $entityManager->holdTransactionLock($missingPath, static fn() => $storage->lockPathExclusive($missingPath));
    $this->assertConcurrentOperationBlocked($competingProvider, static fn() => $competingView->mkdir($missingPath));
    self::assertFalse($participant->nodeExists('MissingLockRegression'));
    $entityManager->commit();
    $participant->newFolder('MissingLockRegression')->delete();
  }

  /**
   * @return ILockingProvider
   */
  private function newCompetingLockProvider(): ILockingProvider
  {
    $provider = Server::get(ILockingProvider::class);
    if ($provider instanceof MemcacheLockingProvider) {
      $cache = (new ReflectionProperty(MemcacheLockingProvider::class, 'memcache'))->getValue($provider);
      return new MemcacheLockingProvider($cache, Server::get(ITimeFactory::class));
    }
    if ($provider instanceof DBLockingProvider) {
      return new DBLockingProvider(
        Server::get(IDBConnection::class),
        Server::get(ITimeFactory::class),
        cacheSharedLocks: false,
      );
    }
    throw new RuntimeException('The integration test requires a shared Nextcloud locking provider.');
  }

  /**
   * @param ILockingProvider $provider
   * @param callable $operation
   *
   * @return void
   */
  private function assertConcurrentOperationBlocked(ILockingProvider $provider, callable $operation): void
  {
    try {
      $result = $operation();
      self::fail('A concurrent operation must not modify a locked field folder; result: ' . var_export($result, true));
    } catch (LockedException $exception) {
      self::assertNotSame('', $exception->getMessage());
    } finally {
      $provider->releaseAll();
    }
  }

  /**
   * @param IUser $user
   * @param array $paths
   * @param string $documents
   * @param string $documentFolder
   * @param string $documentName
   * @param int $documentId
   *
   * @return void
   */
  private function assertBusinessContactMigrationMoves(
    IUser $user,
    array $paths,
    string $documents,
    string $documentFolder,
    string $documentName,
    int $documentId,
  ): void {
    [$source, $destination] = $paths;
    $appContainer = $this->mockProvider->getAppContainer();
    $root = Server::get(IRootFolder::class)->getUserFolder($user->getUID());
    $mounts = Server::get(IMountManager::class);
    $userStorage = new UserStorage(
      Server::get(IUserSession::class),
      $appContainer,
      Server::get(IRootFolder::class),
      Server::get(LoggerInterface::class),
      $this->mockProvider->getL10N(),
    );
    $this->mockProvider->registerClassInstance(UserStorage::class, $userStorage, global: true);
    [$fieldId, $fieldName] = $this->createLegacyCloudFolderField();
    [, $duplicateFieldName] = $this->createLegacyCloudFolderField(name: 'Scan Data');
    [, $duplicateNormalizedFieldName] = $this->createLegacyCloudFolderField(name: 'ScanData');
    self::assertSame($duplicateFieldName, $duplicateNormalizedFieldName);
    [, $participantFieldName] = $this->createLegacyCloudFolderField(unrestricted: false);
    $root->newFolder($source . '/' . $fieldName)->newFile('field-data.txt', 'field data');
    $root->newFolder($source . '/' . $duplicateFieldName)->newFile('shared-field-data.txt', 'shared field data');
    $root->newFolder($source . '/' . $participantFieldName)->newFile('participant-data.txt', 'participant data');
    $simpleField = (new Entities\ProjectParticipantField())
      ->setProject($this->entityManager->find(Entities\Project::class, $this->project->getId()))
      ->setName('Simple legacy migration file')
      ->setTooltip('Legacy file')
      ->setDataType(EnumParticipantFieldDataType::CLOUD_FILE)
      ->setMultiplicity(EnumParticipantFieldMultiplicity::SIMPLE)
      ->setParticipationContext(EnumParticipationContext::PARTICIPANTS);
    $this->entityManager->beginTransaction();
    $this->entityManager->persist($simpleField);
    $this->entityManager->flush();
    $this->entityManager->commit();
    $simpleFieldId = $simpleField->getId();
    $fieldMetadata = $this->entityManager->getClassMetadata(Entities\ProjectParticipantField::class);
    $this->entityManager->getConnection()->executeStatement(
      'UPDATE ' . $fieldMetadata->getTableName() . ' SET '
      . $fieldMetadata->getColumnName('participationContext') . ' = ? WHERE '
      . $fieldMetadata->getColumnName('id') . ' = ?',
      [EnumParticipationContext::UNRESTRICTED->value, $simpleFieldId],
    );
    $this->entityManager->clear();
    $simpleField = $this->entityManager->find(Entities\ProjectParticipantField::class, $simpleFieldId);
    $projectService = $appContainer->get(ProjectService::class);
    $fieldsService = $appContainer->get(ProjectParticipantFieldsService::class);
    $simpleFileName = $projectService->participantFilename(
      $fieldsService->getFileSystemFieldName($simpleField),
      $this->musician,
    ) . '.0';
    $simpleParticipant = $this->entityManager->find(Entities\ProjectParticipant::class, [
      'project' => $this->project->getId(),
      'musician' => $this->musician->getId(),
    ]);
    $simpleOption = (new Entities\ProjectParticipantFieldDataOption())
      ->setField($simpleField)
      ->setKey(\OCA\CAFEVDB\Common\Uuid::create())
      ->setLabel('Simple legacy migration file');
    $simpleDatum = (new Entities\ProjectParticipantFieldDatum())
      ->setDataOption($simpleOption)
      ->setProjectParticipant($simpleParticipant)
      ->setOptionValue($simpleFileName);
    $this->entityManager->beginTransaction();
    $this->entityManager->persist($simpleDatum);
    $this->entityManager->flush();
    $this->entityManager->commit();

    $command = new class(
      Application::getAppName(),
      $this->mockProvider->getConfigService()->getAppL10n(),
      Server::get(IUserManager::class),
      Server::get(IUserSession::class),
      $appContainer,
    ) extends ParticipantFieldContextAudit {
      /** {@inheritdoc} */
      protected function authenticate(InputInterface|IInput $input, OutputInterface|IOutput $output): int
      {
        $this->entityManager = $this->appContainer->get(EntityManager::class);
        return 0;
      }
    };
    (new ConsoleApplication)->addCommand($command);
    $tester = new CommandTester($command);

    $destinationMountPath = $root->getPath() . '/' . $destination . '/' . $documents . '/';
    $destinationMount = $mounts->find($destinationMountPath);
    self::assertSame($destinationMountPath, $destinationMount->getMountPoint());
    $mounts->removeMount($destinationMountPath);
    $root->get($destination)->delete();

    $sourceMountPath = $root->getPath() . '/' . $source . '/' . $documents . '/';
    $sourceMount = $mounts->find($sourceMountPath);
    $mounts->removeMount($sourceMountPath);
    $sourceBackup = $source . '-preflight-backup';
    $root->get($source)->move($root->getPath() . '/' . $sourceBackup);
    $destinationParent = $root->get(dirname($destination));
    self::assertInstanceOf(Folder::class, $destinationParent);
    $destinationParent->newFile(basename($destination), 'blocked destination');
    self::assertSame(1, $tester->execute(['--migrate' => true, '--json' => true]));
    $preflight = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
    self::assertContains('destination_path_is_not_a_folder', array_column($preflight['conflicts'], 'reason'));
    $root->get($destination)->delete();
    $root->get($sourceBackup)->move($root->getPath() . '/' . $source);
    $mounts->addMount($sourceMount);
    $mounts->addMount($destinationMount);

    $sourceFolder = $root->get($source);
    self::assertInstanceOf(Folder::class, $sourceFolder);
    $simpleParticipant->setParticipationStatus(EnumParticipationStatus::REGULAR);
    $this->entityManager->flush();
    $this->entityManager->clear();
    $sourceFolder->newFolder($simpleFileName);
    self::assertSame(1, $tester->execute(['--migrate' => true, '--json' => true]));
    $preflight = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
    self::assertContains('recorded_field_path_is_not_a_file', array_column($preflight['conflicts'], 'reason'));
    $root->get($source . '/' . $simpleFileName)->delete();

    self::assertSame(1, $tester->execute(['--migrate' => true, '--json' => true]));
    $preflight = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
    self::assertContains('recorded_field_file_is_missing', array_column($preflight['conflicts'], 'reason'));
    $simpleParticipant = $this->entityManager->find(Entities\ProjectParticipant::class, [
      'project' => $this->project->getId(),
      'musician' => $this->musician->getId(),
    ]);
    $simpleParticipant->setParticipationStatus(EnumParticipationStatus::ASSOCIATED);
    $this->entityManager->flush();
    $this->entityManager->clear();

    $sourceFolder->newFolder($simpleFileName);
    self::assertSame(1, $tester->execute(['--migrate' => true, '--json' => true]));
    $preflight = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
    self::assertContains('recorded_field_path_is_not_a_file', array_column($preflight['conflicts'], 'reason'));
    $root->get($source . '/' . $simpleFileName)->delete();

    $sourceFolder->newFile($simpleFileName, 'regular participant file');
    $sourceFolder->newFile('legacy.pdf', 'legacy file');
    $sourceFolder->newFolder('legacy-cloud')->newFile('note.txt', 'legacy folder');
    $sourceFolder->newFile('business.txt', 'business data');
    $sourceFolder->newFile('occupied-parent', 'keep this file');
    $conflictingMove = new UndoableBusinessContactMigration($source . '/business.txt', $source . '/occupied-parent/target');
    $conflictingMove->initialize($appContainer);
    try {
      $conflictingMove->do();
      self::fail('A file must not be replaced by a migration directory.');
    } catch (RuntimeException $exception) {
      self::assertStringContainsString('parent is not a folder', $exception->getMessage());
    }
    self::assertSame('keep this file', $root->get($source . '/occupied-parent')->getContent());
    self::assertSame('business data', $root->get($source . '/business.txt')->getContent());
    $root->get($source . '/occupied-parent')->delete();
    $this->assertMigrationPreflightRejectsMissingSlug(
      $tester,
      $source,
      $destination,
      $root,
    );
    $this->assertMigrationPreflightRejectsInvalidOrganization($tester, $source, $root);
    $this->assertMigrationPreflightRejectsSharedSimpleFile($tester, $root, $source, $destination, $simpleFieldId);

    $queue = clone $appContainer->get(UndoableRunQueue::class);
    $queue->register(new UndoableBusinessContactMigration($source, $destination, true));
    $queue->register(new UndoableBusinessContactMigration(null, $source));
    $queue->register(new UndoableBusinessContactMigration($destination . '/legacy.pdf', $source . '/legacy.pdf'));
    $queue->register(new UndoableBusinessContactMigration($destination . '/legacy-cloud', $source . '/legacy-cloud'));
    $queue->executeActions();
    self::assertSame('business data', $root->get($destination . '/business.txt')->getContent());
    self::assertSame('legacy file', $root->get($source . '/legacy.pdf')->getContent());
    self::assertSame('legacy folder', $root->get($source . '/legacy-cloud/note.txt')->getContent());
    foreach ($paths as $path) {
      self::assertSame($documentId, $root->get($path . '/' . $documents . '/' . $documentFolder . '/' . $documentName)->getId());
    }

    $queue->executeUndo();
    self::assertSame([], $queue->getUndoExceptions());
    self::assertSame('business data', $root->get($source . '/business.txt')->getContent());
    self::assertSame('legacy file', $root->get($source . '/legacy.pdf')->getContent());
    self::assertSame('legacy folder', $root->get($source . '/legacy-cloud/note.txt')->getContent());
    self::assertFalse($root->nodeExists($destination . '/business.txt'));

    $queue = clone $appContainer->get(UndoableRunQueue::class);
    $queue->register(new UndoableBusinessContactMigration($source, $destination, true));
    $queue->register(static function(): void {
      throw new RuntimeException('Injected migration failure');
    });
    try {
      $queue->executeActions();
      self::fail('A failed migration action must not succeed.');
    } catch (UndoableRunQueueException $exception) {
      self::assertStringContainsString('Injected migration failure', $exception->getMessage());
    }
    $queue->executeUndo();
    self::assertSame([], $queue->getUndoExceptions());
    self::assertSame('business data', $root->get($source . '/business.txt')->getContent());
    self::assertSame('legacy file', $root->get($source . '/legacy.pdf')->getContent());
    self::assertSame('legacy folder', $root->get($source . '/legacy-cloud/note.txt')->getContent());
    self::assertSame('field data', $root->get($source . '/' . $fieldName . '/field-data.txt')->getContent());
    self::assertSame(
      'shared field data',
      $root->get($source . '/' . $duplicateFieldName . '/shared-field-data.txt')->getContent(),
    );
    self::assertSame('participant data', $root->get($source . '/' . $participantFieldName . '/participant-data.txt')->getContent());
    self::assertFalse($root->nodeExists($destination . '/business.txt'));
    self::assertSame($documentId, $root->get($source . '/' . $documents . '/' . $documentFolder . '/' . $documentName)->getId());
    self::assertSame($destinationMountPath, $mounts->find($destinationMountPath)->getMountPoint());

    $this->assertMigrationCommandRollback($tester);
    self::assertSame(
      EnumParticipationContext::UNRESTRICTED,
      $this->entityManager->find(Entities\ProjectParticipantField::class, $fieldId)->getParticipationContext(),
    );
    self::assertSame('business data', $root->get($source . '/business.txt')->getContent());
    self::assertSame('legacy file', $root->get($source . '/legacy.pdf')->getContent());
    self::assertSame('legacy folder', $root->get($source . '/legacy-cloud/note.txt')->getContent());
    self::assertFalse($root->nodeExists($destination . '/business.txt'));
    self::assertSame($documentId, $root->get($source . '/' . $documents . '/' . $documentFolder . '/' . $documentName)->getId());

    $associateField = (new Entities\ProjectParticipantField())
      ->setProject($this->entityManager->find(Entities\Project::class, $this->project->getId()))
      ->setName('ScanData')
      ->setTooltip('Associate documents')
      ->setDataType(EnumParticipantFieldDataType::CLOUD_FILE)
      ->setMultiplicity(EnumParticipantFieldMultiplicity::MULTIPLE)
      ->setParticipationContext(EnumParticipationContext::ASSOCIATES);
    $this->entityManager->beginTransaction();
    $this->entityManager->persist($associateField);
    $this->entityManager->flush();
    $this->entityManager->commit();
    $associateFieldId = $associateField->getId();
    $this->entityManager->clear();

    self::assertSame(1, $tester->execute(['--migrate' => true, '--json' => true]));
    $preflight = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
    self::assertContains(
      'participant_and_associate_fields_share_cloud_path',
      array_column($preflight['conflicts'], 'reason'),
      json_encode($preflight['conflicts'], JSON_PRETTY_PRINT),
    );
    self::assertSame(
      'shared field data',
      $root->get($source . '/' . $duplicateFieldName . '/shared-field-data.txt')->getContent(),
    );

    $this->entityManager->beginTransaction();
    $associateField = $this->entityManager->find(Entities\ProjectParticipantField::class, $associateFieldId);
    self::assertInstanceOf(Entities\ProjectParticipantField::class, $associateField);
    $associateField->setDataType(EnumParticipantFieldDataType::TEXT);
    $this->entityManager->flush();
    $this->entityManager->commit();
    $this->entityManager->clear();

    self::assertSame(0, $tester->execute(['--migrate' => true, '--json' => true]), $tester->getDisplay());
    $migrationReport = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
    self::assertTrue($migrationReport['migration_requested']);
    self::assertSame([], $migrationReport['conflicts']);
    self::assertSame('regular participant file', $root->get($source . '/' . $simpleFileName)->getContent());
    self::assertSame('business data', $root->get($destination . '/business.txt')->getContent());
    self::assertSame('field data', $root->get($source . '/' . $fieldName . '/field-data.txt')->getContent());
    self::assertSame(
      'shared field data',
      $root->get($source . '/' . $duplicateFieldName . '/shared-field-data.txt')->getContent(),
    );
    self::assertSame('participant data', $root->get($source . '/' . $participantFieldName . '/participant-data.txt')->getContent());
    self::assertSame(
      EnumParticipationContext::PARTICIPANTS,
      $this->entityManager->find(Entities\ProjectParticipantField::class, $fieldId)->getParticipationContext(),
    );
    foreach ($paths as $path) {
      self::assertSame($documentId, $root->get($path . '/' . $documents . '/' . $documentFolder . '/' . $documentName)->getId());
    }
    $sourceMountPath = $root->getPath() . '/' . $source . '/' . $documents . '/';
    $sourceMount = $mounts->find($sourceMountPath);
    $root->get($source . '/' . $fieldName)->move($root->getPath() . '/' . $destination . '/' . $fieldName);
    $root->get($source . '/' . $participantFieldName)->move($root->getPath() . '/' . $destination . '/' . $participantFieldName);
    $mounts->removeMount($sourceMountPath);
    $root->get($source)->delete();
    $mounts->addMount($sourceMount);
    self::assertSame(1, $tester->execute(['--migrate' => true, '--json' => true]));
    self::assertStringContainsString('participant_field_data_at_business_destination', $tester->getDisplay());
    $restore = new UndoableBusinessContactMigration($destination, $source, true);
    $restore->initialize($appContainer);
    $restore->do();

    $root->get($source . '/legacy.pdf')->delete();
    $root->get($source . '/legacy-cloud')->delete();
    $root->get($source . '/business.txt')->delete();
    $root->newFolder($destination);
    self::assertSame($documentId, $root->get($destination . '/' . $documents . '/' . $documentFolder . '/' . $documentName)->getId());
  }

  /**
   * @param bool $unrestricted
   * @param ?string $name
   *
   * @return array{int, string}
   */
  private function createLegacyCloudFolderField(bool $unrestricted = true, ?string $name = null): array
  {
    $project = $this->entityManager->find(Entities\Project::class, $this->project->getId());
    $field = (new Entities\ProjectParticipantField())
      ->setProject($project)
      ->setName($name ?? ($unrestricted ? 'Legacy migration documents' : 'Participant migration documents'))
      ->setTooltip('Legacy documents')
      ->setDataType(EnumParticipantFieldDataType::CLOUD_FILE)
      ->setMultiplicity(EnumParticipantFieldMultiplicity::MULTIPLE)
      ->setParticipationContext(EnumParticipationContext::PARTICIPANTS);
    $this->entityManager->beginTransaction();
    $this->entityManager->persist($field);
    $this->entityManager->flush();
    $this->entityManager->commit();
    $fieldId = $field->getId();
    $fieldName = $this->mockProvider->getAppContainer()->get(ProjectParticipantFieldsService::class)->getFileSystemFieldName($field);
    if ($unrestricted) {
      $metadata = $this->entityManager->getClassMetadata(Entities\ProjectParticipantField::class);
      $this->entityManager->getConnection()->executeStatement(
        'UPDATE ' . $metadata->getTableName() . ' SET ' . $metadata->getColumnName('participationContext')
        . ' = ? WHERE ' . $metadata->getColumnName('id') . ' = ?',
        [EnumParticipationContext::UNRESTRICTED->value, $fieldId],
      );
    }
    $this->entityManager->clear();
    return [$fieldId, $fieldName];
  }

  /**
   * @param CommandTester $tester
   * @param string $source
   * @param string $destination
   * @param Folder $root
   *
   * @return void
   */
  private function assertMigrationPreflightRejectsMissingSlug(
    CommandTester $tester,
    string $source,
    string $destination,
    Folder $root,
  ): void {
    $metadata = $this->entityManager->getClassMetadata(Entities\Musician::class);
    $connection = $this->entityManager->getConnection();
    $table = $metadata->getTableName();
    $slugColumn = $metadata->getColumnName('userIdSlug');
    $idColumn = $metadata->getColumnName('id');
    $musicianId = $this->musician->getId();
    $userIdSlug = $this->musician->getUserIdSlug();
    $connection->executeStatement(
      'UPDATE ' . $table . ' SET ' . $slugColumn . ' = NULL WHERE ' . $idColumn . ' = ?',
      [$musicianId],
    );
    $this->entityManager->clear();
    try {
      self::assertSame(1, $tester->execute(['--migrate' => true, '--json' => true]));
      self::assertStringContainsString('missing_user_id_slug', $tester->getDisplay());
      self::assertSame('business data', $root->get($source . '/business.txt')->getContent());
      self::assertSame('legacy file', $root->get($source . '/legacy.pdf')->getContent());
      self::assertFalse($root->nodeExists($destination . '/business.txt'));
    } finally {
      $connection->executeStatement(
        'UPDATE ' . $table . ' SET ' . $slugColumn . ' = ? WHERE ' . $idColumn . ' = ?',
        [$userIdSlug, $musicianId],
      );
      $this->entityManager->clear();
    }
  }

  /**
   * @param CommandTester $tester
   * @param string $source
   * @param Folder $root
   *
   * @return void
   */
  private function assertMigrationPreflightRejectsInvalidOrganization(CommandTester $tester, string $source, Folder $root): void
  {
    $metadata = $this->entityManager->getClassMetadata(Entities\Musician::class);
    $connection = $this->entityManager->getConnection();
    $table = $metadata->getTableName();
    $organizationColumn = $metadata->getColumnName('organization');
    $idColumn = $metadata->getColumnName('id');
    $musicianId = $this->musician->getId();
    $organization = $this->musician->getOrganization();
    $connection->executeStatement(
      'UPDATE ' . $table . ' SET ' . $organizationColumn . ' = ? WHERE ' . $idColumn . ' = ?',
      ['!!!', $musicianId],
    );
    $this->entityManager->clear();
    try {
      self::assertSame(1, $tester->execute(['--migrate' => true, '--json' => true]));
      $result = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
      self::assertStringContainsString('organization name cannot be converted', json_encode($result, JSON_THROW_ON_ERROR));
      self::assertSame('business data', $root->get($source . '/business.txt')->getContent());
    } finally {
      $connection->executeStatement(
        'UPDATE ' . $table . ' SET ' . $organizationColumn . ' = ? WHERE ' . $idColumn . ' = ?',
        [$organization, $musicianId],
      );
      $this->entityManager->clear();
    }
  }

  /**
   * @param CommandTester $tester
   * @param Folder $root
   * @param string $source
   * @param string $destination
   * @param int $simpleFieldId
   *
   * @return void
   */
  private function assertMigrationPreflightRejectsSharedSimpleFile(
    CommandTester $tester,
    Folder $root,
    string $source,
    string $destination,
    int $simpleFieldId,
  ): void {
    $simpleField = $this->entityManager->find(Entities\ProjectParticipantField::class, $simpleFieldId);
    $simpleDatum = $simpleField->getFieldData()->first();
    self::assertInstanceOf(Entities\ProjectParticipantFieldDatum::class, $simpleDatum);
    $fileName = $simpleDatum->getOptionValue();
    $associateField = (new Entities\ProjectParticipantField())
      ->setProject($simpleField->getProject())
      ->setName('Associate simple migration file')
      ->setTooltip('Associate file with a shared legacy basename')
      ->setDataType(EnumParticipantFieldDataType::CLOUD_FILE)
      ->setMultiplicity(EnumParticipantFieldMultiplicity::SIMPLE)
      ->setParticipationContext(EnumParticipationContext::ASSOCIATES);
    $associateOption = (new Entities\ProjectParticipantFieldDataOption())
      ->setField($associateField)
      ->setKey(\OCA\CAFEVDB\Common\Uuid::create())
      ->setLabel('Associate simple migration file');
    $associateDatum = (new Entities\ProjectParticipantFieldDatum())
      ->setDataOption($associateOption)
      ->setProjectParticipant($simpleDatum->getProjectParticipant())
      ->setOptionValue($fileName);
    $this->entityManager->beginTransaction();
    $this->entityManager->persist($associateField);
    $this->entityManager->persist($associateOption);
    $this->entityManager->persist($associateDatum);
    $this->entityManager->flush();
    $this->entityManager->commit();
    $associateFieldId = $associateField->getId();
    $this->entityManager->clear();

    foreach ([false, true] as $migrate) {
      self::assertSame(1, $tester->execute(['--migrate' => $migrate, '--json' => true]));
      $preflight = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
      self::assertContains([
        'path' => '/' . trim($source, '/') . '/' . $fileName,
        'reason' => 'participant_and_associate_fields_share_cloud_path',
      ], $preflight['conflicts']);
      self::assertSame('regular participant file', $root->get($source . '/' . $fileName)->getContent());
      self::assertSame('business data', $root->get($source . '/business.txt')->getContent());
      self::assertFalse($root->nodeExists($destination . '/business.txt'));
      self::assertSame(
        EnumParticipationContext::UNRESTRICTED,
        $this->entityManager->find(Entities\ProjectParticipantField::class, $simpleFieldId)->getParticipationContext(),
      );
    }

    $associateField = $this->entityManager->find(Entities\ProjectParticipantField::class, $associateFieldId);
    $associateDatum = $associateField->getFieldData()->first();
    self::assertInstanceOf(Entities\ProjectParticipantFieldDatum::class, $associateDatum);
    $associateDatum->setOptionValue('business.txt');
    $this->entityManager->beginTransaction();
    $this->entityManager->flush();
    $this->entityManager->commit();
    $this->entityManager->clear();
    self::assertSame(0, $tester->execute(['--json' => true]), $tester->getDisplay());
    $preflight = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
    self::assertSame([], $preflight['conflicts']);
  }

  /**
   * @param CommandTester $tester
   *
   * @return void
   */
  private function assertMigrationCommandRollback(CommandTester $tester): void
  {
    $this->entityManager->reopen();
    $appContainer = $this->mockProvider->getAppContainer();
    $storage = $appContainer->get(UserStorage::class);
    $failingStorage = $this->createStub(UserStorage::class);
    $failureInjected = false;
    $renameCount = 0;
    $failingStorage->method('get')->willReturnCallback(
      static function(?string $path, ?string $type = null, bool $useCache = false, bool $throw = false) use ($storage) {
        return $storage->get($path, $type, $useCache, $throw);
      },
    );
    $failingStorage->method('getFolder')->willReturnCallback(
      static fn(string $path, bool $useCache = false) => $storage->getFolder($path, $useCache),
    );
    $failingStorage->method('rename')->willReturnCallback(
      static function(string $old, string $new) use ($storage, &$failureInjected, &$renameCount): void {
        ++$renameCount;
        $storage->rename($old, $new);
        if (!$failureInjected) {
          $failureInjected = true;
          throw new RuntimeException('Injected post-rename listener failure');
        }
      },
    );
    $this->mockProvider->registerClassInstance(UserStorage::class, $failingStorage, global: true);
    self::assertSame($failingStorage, $appContainer->get(UserStorage::class));
    try {
      try {
        $tester->execute(['--migrate' => true]);
        self::fail(sprintf(
          'Migration must fail after the injected filesystem error (rename calls: %d; output: %s).',
          $renameCount,
          $tester->getDisplay(),
        ));
      } catch (UndoableRunQueueException $exception) {
        self::assertStringContainsString('Injected post-rename listener failure', $exception->getMessage());
      }
    } finally {
      $this->mockProvider->registerClassInstance(UserStorage::class, $storage, global: true);
    }
    self::assertFalse($this->entityManager->isTransactionActive());
  }

        /**
         * @param IUser $user
         * @param string $projectPath
         * @param string $documentFolder
         * @param int $documentId
         *
         * @return void
         */
  private function assertOrganizationChanges(IUser $user, string $projectPath, string $documentFolder, int $documentId): void
  {
    $appContainer = $this->mockProvider->getAppContainer();
    $root = Server::get(IRootFolder::class);
    $userFolder = $root->getUserFolder($user->getUID());
    $userStorage = new UserStorage(
      Server::get(IUserSession::class),
      $appContainer,
      $root,
      Server::get(LoggerInterface::class),
      $this->mockProvider->getL10N(),
    );
    $this->mockProvider->registerClassInstance(UserStorage::class, $userStorage, global: true);
    $projectService = new ProjectService(
      eventDispatcher: $this->mockProvider->getEventDispatcher(),
      musicianService: $appContainer->get(MusicianService::class),
      participantFieldsService: $appContainer->get(ProjectParticipantFieldsService::class),
      transliterator: $appContainer->get(Transliterator::class),
      userStorage: $userStorage,
      configService: $this->mockProvider->getConfigService(),
      entityManager: $this->entityManager,
    );
    $this->mockProvider->registerClassInstance(ProjectService::class, $projectService, global: true);

    $this->assertCloudFieldContextMove($userFolder, $projectPath, $documentFolder);

    $projectFolder = Server::get(IRootFolder::class)->getUserFolder($user->getUID())->get($projectPath);
    self::assertInstanceOf(Folder::class, $projectFolder);
    $occupiedRoot = $projectFolder->newFile('occupied-business-root', 'do not delete');
    $config = $this->mockProvider->getConfigService();
    $businessRoot = $config->getProjectBusinessContactsFolder();
    $config->setConfigValue(ConfigConstants::PROJECT_BUSINESS_CONTACTS_FOLDER, 'occupied-business-root');
    try {
      try {
        $projectService->ensureProjectFolders($this->project, only: ProjectService::FOLDER_TYPE_BUSINESS_CONTACTS);
        self::fail('A file must not be replaced by a business-contact root.');
      } catch (Exception $exception) {
        self::assertStringContainsString('path component is not a folder', $exception->getPrevious()->getMessage());
      }
      self::assertSame('do not delete', $occupiedRoot->getContent());
    } finally {
      $config->setConfigValue(ConfigConstants::PROJECT_BUSINESS_CONTACTS_FOLDER, $businessRoot);
      $occupiedRoot->delete();
    }

    $musician = $this->entityManager->find(Entities\Musician::class, $this->musician->getId());
    self::assertNotNull($musician);
    $participantsRoot = $projectFolder->get('participants');
    self::assertInstanceOf(Folder::class, $participantsRoot);
    $occupiedSlug = $participantsRoot->newFile('occupied-first-slug', 'keep slug file');
    try {
      try {
        $projectService->renameParticipantFoldersForIdentity($musician, '', 'occupied-first-slug', null, null);
        self::fail('A first slug must not replace an existing file.');
      } catch (RuntimeException $exception) {
        self::assertStringContainsString('destination already exists', $exception->getMessage());
      }
      self::assertSame('keep slug file', $occupiedSlug->getContent());
    } finally {
      $occupiedSlug->delete();
    }
    $secondProject = (new Entities\Project())->setName('OrganizationChange2099')->setYear(2099);
    $secondParticipant = (new Entities\ProjectParticipant())
      ->setProject($secondProject)
      ->setMusician($musician)
      ->setParticipationStatus(EnumParticipationStatus::ASSOCIATED);
    $colleague = (new Entities\Musician())
      ->setFirstName('Other')
      ->setSurName('Contact')
      ->setEmail('other.contact@example.invalid')
      ->setOrganization('Acme Gmh');
    $colleagueParticipant = (new Entities\ProjectParticipant())
      ->setProject($musician->getProjectParticipantOf($this->project->getId())->getProject())
      ->setMusician($colleague)
      ->setParticipationStatus(EnumParticipationStatus::ASSOCIATED);
    $this->entityManager->beginTransaction();
    $this->entityManager->persist($secondProject);
    $this->entityManager->persist($secondParticipant);
    $this->entityManager->persist($colleague);
    $this->entityManager->persist($colleagueParticipant);
    $this->entityManager->flush();
    $this->entityManager->commit();
    $colleagueSlug = $colleague->getUserIdSlug();
    $secondProjectPath = $this->mockProvider->getConfigService()->getConfigValue(ConfigConstants::SHARED_FOLDER)
      . '/Projects/' . $projectService->getProjectPathPrefix($secondProject);
    $this->entityManager->clear();
    $musician = $this->entityManager->find(Entities\Musician::class, $this->musician->getId());
    self::assertNotNull($musician);
    $slug = $musician->getUserIdSlug();
    $participantPath = $projectPath . '/participants/' . $slug;
    $businessRoot = $projectPath . '/BusinessContacts';
    $secondBusinessRoot = $secondProjectPath . '/BusinessContacts';
    $secondFolder = $userStorage->ensureFolderChain(explode('/', $secondBusinessRoot . '/_NoOrganization/' . $slug));
    $secondFolder->newFile('second.txt', 'second project');
    $colleagueFolder = $userStorage->ensureFolderChain(explode('/', $businessRoot . '/acme-gmh/' . $colleagueSlug));
    $colleagueFolder->newFile('other.txt', 'other contact');
    $oldPath = $businessRoot . '/_NoOrganization/' . $slug;
    $oldSecondPath = $secondBusinessRoot . '/_NoOrganization/' . $slug;
    $participantFolder = $userFolder->get($participantPath);
    $businessFolder = $userFolder->get($oldPath);
    self::assertInstanceOf(Folder::class, $participantFolder);
    self::assertInstanceOf(Folder::class, $businessFolder);
    $participantFolder->newFile('regular.txt', 'regular file');
    $businessFolder->newFile('contact.txt', 'contact file');

    $documents = $this->mockProvider->getConfigService()->getAppL10n()->t('Documents');
    foreach ([
      ['Acme Gmh', 'acme-gmh'],
      ['Acme GmbH', 'acme-gmbh'],
      ['Acme Gmbh', 'acme-gmbh'],
      ['NoOrganization', 'noorganization'],
      ['0', '0'],
      [null, '_NoOrganization'],
      ['', '_NoOrganization'],
    ] as [$organization, $organizationFolder]) {
      $musician->setOrganization($organization);
      $this->entityManager->flush();
      $newPath = $businessRoot . '/' . $organizationFolder . '/' . $slug;
      $newSecondPath = $secondBusinessRoot . '/' . $organizationFolder . '/' . $slug;
      self::assertSame('/' . $newPath, $projectService->getParticipantFolder($this->project, $musician, EnumParticipationContext::ASSOCIATES));
      self::assertSame('/' . $newPath, $projectService->ensureParticipantFolder($this->project, $musician, dry: true, context: EnumParticipationContext::ASSOCIATES));
      $mounts = Server::get(IMountManager::class);
      $newMountPath = '/' . $user->getUID() . '/files/' . $newPath . '/' . $documents . '/';
      self::assertSame($newMountPath, $mounts->find($newMountPath)->getMountPoint());
      if ($oldPath !== $newPath) {
        $oldMountPath = '/' . $user->getUID() . '/files/' . $oldPath . '/' . $documents . '/';
        self::assertNotSame($oldMountPath, $mounts->find($oldMountPath)->getMountPoint());
      }
      Filesystem::tearDown();
      Filesystem::initMountPoints($user);
      $userFolder = $root->getUserFolder($user->getUID());
      if ($oldPath !== $newPath) {
        self::assertFalse($userFolder->nodeExists($oldPath));
        self::assertFalse($userFolder->nodeExists($oldSecondPath));
      }
      self::assertSame('contact file', $userFolder->get($newPath . '/contact.txt')->getContent());
      self::assertSame('second project', $userFolder->get($newSecondPath . '/second.txt')->getContent());
      self::assertSame('regular file', $userFolder->get($participantPath . '/regular.txt')->getContent());
      foreach ([$participantPath, $newPath] as $path) {
        $file = $userFolder->get($path . '/' . $documents . '/' . $documentFolder . '/renamed-mandate');
        self::assertInstanceOf(File::class, $file);
        self::assertSame('signed mandate', $file->getContent());
        self::assertSame($documentId, $file->getId());
      }
      if ($organization === 'Acme Gmh') {
        $project = $musician->getProjectParticipantOf($this->project->getId())->getProject();
        try {
          $projectService->assertBusinessContactOrganizationNoCollision($project, $musician, 'ACME GMH');
          self::fail('Different organization names with the same folder slug must be rejected.');
        } catch (RuntimeException $exception) {
          self::assertStringContainsString('Different organizations map to the same folder', $exception->getMessage());
        }
      } elseif ($organization === 'Acme GmbH') {
        self::assertSame(
          'other contact',
          $userFolder->get($businessRoot . '/acme-gmh/' . $colleagueSlug . '/other.txt')->getContent(),
        );
      }
      $oldPath = $newPath;
      $oldSecondPath = $newSecondPath;
    }

    $this->entityManager->beginTransaction();
    try {
      $musician->setOrganization('Temporary');
      $this->entityManager->flush();
      $temporaryPath = $businessRoot . '/temporary/' . $slug;
      self::assertSame('contact file', $userFolder->get($temporaryPath . '/contact.txt')->getContent());
      self::assertSame(
        'signed mandate',
        $userFolder->get($temporaryPath . '/' . $documents . '/' . $documentFolder . '/renamed-mandate')->getContent(),
      );
    } finally {
      $this->entityManager->rollback();
    }
    $this->entityManager->clear();
    $musician = $this->entityManager->find(Entities\Musician::class, $this->musician->getId());
    self::assertNotNull($musician);
    self::assertSame('', $musician->getOrganization());
    self::assertSame('contact file', $userFolder->get($oldPath . '/contact.txt')->getContent());
    self::assertSame(
      $documentId,
      $userFolder->get($oldPath . '/' . $documents . '/' . $documentFolder . '/renamed-mandate')->getId(),
    );
    self::assertFalse($userFolder->nodeExists($temporaryPath));

    $secondBusinessFolder = $userFolder->get($secondBusinessRoot);
    self::assertInstanceOf(Folder::class, $secondBusinessFolder);
    $secondBusinessFolder->newFile('blocked', 'do not delete');
    $musician->setOrganization('Blocked');
    try {
      $this->entityManager->flush();
      self::fail('An organization path occupied by a file must be rejected.');
    } catch (RuntimeException $exception) {
      self::assertStringContainsString('destination parent is not a folder', $exception->getMessage());
    }
    self::assertSame('do not delete', $userFolder->get($secondBusinessRoot . '/blocked')->getContent());
    self::assertSame('contact file', $userFolder->get($oldPath . '/contact.txt')->getContent());
    self::assertSame('second project', $userFolder->get($oldSecondPath . '/second.txt')->getContent());
    $this->entityManager->clear();
    $saved = $this->entityManager->find(Entities\Musician::class, $musician->getId());
    self::assertNotNull($saved);
    self::assertSame('', $saved->getOrganization());
  }

  /**
   * @param Folder $userFolder
   * @param string $projectPath
   * @param string $documentFolder
   *
   * @return void
   */
  private function assertCloudFieldContextMove(Folder $userFolder, string $projectPath, string $documentFolder): void
  {
    $project = $this->entityManager->find(Entities\Project::class, $this->project->getId());
    $musician = $this->entityManager->find(Entities\Musician::class, $this->musician->getId());
    $field = (new Entities\ProjectParticipantField())
      ->setProject($project)
      ->setName('Context move documents')
      ->setDataType(EnumParticipantFieldDataType::CLOUD_FOLDER)
      ->setMultiplicity(EnumParticipantFieldMultiplicity::SIMPLE)
      ->setParticipationContext(EnumParticipationContext::PARTICIPANTS);
    $this->entityManager->beginTransaction();
    $this->entityManager->persist($field);
    $this->entityManager->flush();
    $this->entityManager->commit();
    $fieldId = $field->getId();
    $fieldName = $this->mockProvider->getAppContainer()->get(ProjectParticipantFieldsService::class)->getFileSystemFieldName($field);
    $slug = $musician->getUserIdSlug();
    $source = $projectPath . '/participants/' . $slug . '/' . $fieldName;
    $destination = $projectPath . '/BusinessContacts/_NoOrganization/' . $slug . '/' . $fieldName;
    $documents = $this->mockProvider->getConfigService()->getAppL10n()->t('Documents');
    $documentPath = $projectPath . '/participants/' . $slug . '/' . $documents . '/' . $documentFolder . '/renamed-mandate';
    self::assertSame('signed mandate', $userFolder->get($documentPath)->getContent());
    $storage = $this->mockProvider->getAppContainer()->get(Factory::class)
      ->getProjectParticipantsStorage($musician->getProjectParticipantOf($project->getId()));
    $entryPath = $documentFolder . '/renamed-mandate';
    $oldEntry = $storage->fileFromFileName($entryPath);
    self::assertInstanceOf(Entities\DatabaseStorageFile::class, $oldEntry);
    $factory = $this->mockProvider->getAppContainer()->get(Factory::class);
    $mandateStorage = $factory->getDebitMandatesStorage();
    $mandatePath = $slug . '/' . $project->getName() . '/MOUNT-1';
    $oldMandateEntry = $mandateStorage->fileFromFileName($mandatePath);
    self::assertInstanceOf(Entities\DatabaseStorageFile::class, $oldMandateEntry);
    $lostStorage = $factory->getLostAndFoundStorage();
    $this->entityManager->beginTransaction();
    $lostRoot = $lostStorage->getCollectionRoot();
    $lostFolder = $lostRoot->addSubFolder('rollback-regression');
    $this->entityManager->persist($lostFolder);
    $this->entityManager->flush();
    $this->entityManager->commit();
    $oldLostEntry = $lostStorage->fileFromFileName('rollback-regression');
    self::assertInstanceOf(Entities\DatabaseStorageFolder::class, $oldLostEntry);
    $absentId = 'lost+found-test/' . bin2hex(random_bytes(6)) . '/';
    $emptyStorage = new class (['configService' => $this->mockProvider->getConfigService(), 'testId' => $absentId]) extends LostAndFoundStorage {
      private string $testId;

      /** {@inheritdoc} */
      public function __construct(array $params)
      {
        $this->testId = $params['testId'];
        parent::__construct($params);
      }

      /** {@inheritdoc} */
      public function getShortId(): string
      {
        return $this->testId;
      }

      /** @return ?Entities\DatabaseStorageFolder */
      public function root(): ?Entities\DatabaseStorageFolder
      {
        return $this->rootFolder;
      }
    };
    self::assertNull($emptyStorage->root());
    self::assertNull($this->entityManager->getRepository(Entities\DatabaseStorage::class)->findOneBy(['storageId' => $absentId]));
    $oldManager = $this->entityManager->getWrappedObject();
    $folder = $userFolder->get($source);
    self::assertInstanceOf(Folder::class, $folder);
    $folder->newFile('context.txt', 'preserve context data');

    $this->entityManager->beginTransaction();
    $field->setParticipationContext(EnumParticipationContext::ASSOCIATES);
    $this->entityManager->flush();
    $this->entityManager->executePreCommitActions();
    self::assertSame('preserve context data', $userFolder->get($destination . '/context.txt')->getContent());
    self::assertFalse($userFolder->nodeExists($source));
    $rebound = false;
    $onRebind = static function(EntityManagerBoundEvent $event) use (&$rebound): void {
      $rebound = true;
    };
    $dispatcher = $this->mockProvider->getEventDispatcher();
    $dispatcher->addListener(EntityManagerBoundEvent::class, $onRebind);
    try {
      $this->entityManager->rollback();
    } finally {
      $dispatcher->removeListener(EntityManagerBoundEvent::class, $onRebind);
    }
    self::assertTrue($rebound);
    self::assertNotSame($oldManager, $this->entityManager->getWrappedObject());
    $newEntry = $storage->fileFromFileName($entryPath);
    self::assertNotSame($oldEntry, $newEntry);
    self::assertInstanceOf(Entities\DatabaseStorageFile::class, $newEntry);
    self::assertTrue($this->entityManager->contains($newEntry));
    self::assertSame('signed mandate', $userFolder->get($documentPath)->getContent());
    $newMandateEntry = $mandateStorage->fileFromFileName($mandatePath);
    self::assertInstanceOf(Entities\DatabaseStorageFile::class, $newMandateEntry);
    self::assertNotSame($oldMandateEntry, $newMandateEntry);
    self::assertTrue($this->entityManager->contains($newMandateEntry));
    $financePath = explode('/Projects/', $projectPath, 2)[0] . '/Finance/'
      . $this->mockProvider->getConfigService()->getAppL10n()->t('debit-mandates') . '/' . $mandatePath;
    self::assertSame('signed mandate', $userFolder->get($financePath)->getContent());
    $newLostEntry = $lostStorage->fileFromFileName('rollback-regression');
    self::assertInstanceOf(Entities\DatabaseStorageFolder::class, $newLostEntry);
    self::assertNotSame($oldLostEntry, $newLostEntry);
    self::assertTrue($this->entityManager->contains($newLostEntry));
    self::assertNull($emptyStorage->root());
    self::assertNull($this->entityManager->getRepository(Entities\DatabaseStorage::class)->findOneBy(['storageId' => $absentId]));
    self::assertSame('preserve context data', $userFolder->get($source . '/context.txt')->getContent());
    self::assertFalse($userFolder->nodeExists($destination));

    $field = $this->entityManager->find(Entities\ProjectParticipantField::class, $fieldId);
    $this->entityManager->beginTransaction();
    $field->setParticipationContext(EnumParticipationContext::ASSOCIATES);
    $this->entityManager->flush();
    $this->entityManager->commit();
    self::assertSame('preserve context data', $userFolder->get($destination . '/context.txt')->getContent());

    $this->entityManager->beginTransaction();
    $field->setParticipationContext(EnumParticipationContext::PARTICIPANTS);
    $this->entityManager->flush();
    $this->entityManager->commit();
    self::assertSame('preserve context data', $userFolder->get($source . '/context.txt')->getContent());
    self::assertFalse($userFolder->nodeExists($destination));
  }

  /**
   * Keep fixture lifecycle events in core and DAV without invoking ambient app services.
   *
   * @param IEventDispatcher $dispatcher
   *
   * @return array
   */
  private function suspendFixtureListeners(IEventDispatcher $dispatcher): array
  {
    self::assertInstanceOf(EventDispatcher::class, $dispatcher);
    $symfony = new ReflectionProperty(EventDispatcher::class, 'dispatcher')->getValue($dispatcher);
    self::assertInstanceOf(SymfonyEventDispatcher::class, $symfony);
    $listenerClass = new ReflectionProperty(ServiceEventListener::class, 'class');
    $suspended = [];
    foreach ([ContactsCardEventListener::class, GroupListener::class, GroupMembershipListener::class] as $class) {
      $count = 0;
      foreach ($class::EVENT as $event) {
        foreach ($symfony->getListeners($event) as $listener) {
          if ($listener instanceof ServiceEventListener && $listenerClass->getValue($listener) === $class) {
            $suspended[] = [$event, $listener, $symfony->getListenerPriority($event, $listener)];
            ++$count;
          }
        }
      }
      self::assertSame(count($class::EVENT), $count, 'Expected fixture event listeners to be registered for ' . $class);
    }
    foreach ($suspended as [$event, $listener]) {
      $dispatcher->removeListener($event, $listener);
    }
    return $suspended;
  }
}
