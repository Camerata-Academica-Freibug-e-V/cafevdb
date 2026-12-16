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

use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCP\Files\Folder;
use OCP\Files\AlreadyExistsException;
use OCP\IL10N;
use InvalidArgumentException;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

use OCA\CAFEVDB\Common\GenericUndoable;
use OCA\CAFEVDB\Common\Transliterator;
use OCA\CAFEVDB\Common\UndoableFolderRename;
use OCA\CAFEVDB\Common\UndoableFolderRemove;
use OCA\CAFEVDB\Common\UndoableFileSystemNodeRemove;
use OCA\CAFEVDB\Common\UndoableParticipantFolderRename;
use OCA\CAFEVDB\Common\UndoableRunQueue;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipantFieldDataType;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipationContext;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipationStatus;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumProjectTemporalType as ProjectType;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities;
use OCA\CAFEVDB\Database\Doctrine\ORM\Repositories\ProjectsRepository;
use OCA\CAFEVDB\Database\EntityManager;
use OCA\CAFEVDB\Exceptions\EnduserNotificationException;
use OCA\CAFEVDB\Service\ConfigService;
use OCA\CAFEVDB\Service\MusicianService;
use OCA\CAFEVDB\Service\ProjectService;
use OCA\CAFEVDB\Settings\ConfigConstants;
use OCA\CAFEVDB\Storage\UserStorage;
use OCA\CAFEVDB\Wrapped\Doctrine\Common\Collections\ArrayCollection;

/** Test aspects of the config-service .*/
#[Attributes\CoversClass(ProjectService::class)]
#[Attributes\UsesClass(GenericUndoable::class)]
#[Attributes\UsesClass(UndoableFolderRename::class)]
#[Attributes\UsesClass(UndoableFolderRemove::class)]
#[Attributes\UsesClass(UndoableFileSystemNodeRemove::class)]
#[Attributes\UsesClass(UndoableParticipantFolderRename::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Crypto\HaliteSymmetricStreamCryptor::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\EncryptionService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\L10N\AppL10N::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\L10N\L10NFactory::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\Registration::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\AppInfo\AbstractApplication::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Exceptions\EnduserNotificationException::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Traits\AppConfigTrait::class)]
class ProjectServiceTest extends TestCase
{
  /** @return void */
  public function setup(): void
  {
  }

  private const TEXT_WITH_PROJECT_NAMES = 'Anmeldezeitraum für das Projekt "Test2026".'
    . ' Interessierte können sich während dieser Zeit über den öffentlichen Link'
    . ' https://dev3.home.claus-justus-heine.de/apps/cafevdbmembers/registration/Test2026 online bewerben.';

  private const NEW_NAME = 'HutzliPutzli2099';

  /** @return void */
  public function testReplaceProjectNames(): void
  {
    $text = ProjectService::replaceProjectNames(self::NEW_NAME, self::TEXT_WITH_PROJECT_NAMES);
    $this->assertStringNotContainsString('Test2026', $text);
    $this->assertStringContainsString(self::NEW_NAME, $text);
  }

  /**
   * @param string $name
   * @param ProjectType $type
   * @param bool $reserved
   *
   * @return void
   */
  #[Attributes\DataProvider('projectNameCases')]
  public function testReservedPermanentProjectNames(string $name, ProjectType $type, bool $reserved): void
  {
    $l10n = $this->createStub(IL10N::class);
    $l10n->method('t')->willReturnCallback(static fn($text, $parameters = []): string => match ($text) {
      'template' => 'Vorlage',
      'templates' => 'Vorlagen',
      default => vsprintf($text, $parameters),
    });
    $config = $this->createStub(ConfigService::class);
    $config->method('getAppL10n')->willReturn($l10n);
    $service = (new ReflectionClass(ProjectService::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(ProjectService::class, 'configService'))->setValue($service, $config);
    (new ReflectionProperty(ProjectService::class, 'l'))->setValue($service, $l10n);

    if ($reserved) {
      $this->expectException(EnduserNotificationException::class);
      $this->expectExceptionMessage('reserved for templates');
    }
    $service->assertAllowedProjectName($name, $type);
    self::assertFalse($reserved);
  }

  /** @return array */
  public static function projectNameCases(): array
  {
    return [
      'singular' => ['template', ProjectType::PERMANENT, true],
      'uppercase plural' => ['TEMPLATES', ProjectType::PERMANENT, true],
      'normalized plural' => [' templates ', ProjectType::PERMANENT, true],
      'localized singular' => ['vorlage', ProjectType::PERMANENT, true],
      'localized plural' => ['VORLAGEN', ProjectType::PERMANENT, true],
      'ordinary permanent project' => ['TemplatesOffice', ProjectType::PERMANENT, false],
      'temporary project' => ['Template', ProjectType::TEMPORARY, false],
      'template project' => ['Templates', ProjectType::TEMPLATE, false],
    ];
  }

  /** @return void */
  public function testReservedNameUsesOrchestraLocale(): void
  {
    $userL10n = $this->createStub(IL10N::class);
    $userL10n->method('t')->willReturnCallback(static fn($text, $parameters = []): string => vsprintf($text, $parameters));
    $appL10n = $this->createStub(IL10N::class);
    $appL10n->method('t')->willReturnCallback(static fn($text): string => match ($text) {
      'template' => 'Vorlage',
      'templates' => 'Vorlagen',
      default => $text,
    });
    $config = $this->createStub(ConfigService::class);
    $config->method('getAppL10n')->willReturn($appL10n);
    $service = (new ReflectionClass(ProjectService::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(ProjectService::class, 'configService'))->setValue($service, $config);
    (new ReflectionProperty(ProjectService::class, 'l'))->setValue($service, $userL10n);

    $this->expectException(EnduserNotificationException::class);
    $service->assertAllowedProjectName('Vorlagen', ProjectType::PERMANENT);
  }

  /** @return void */
  public function testTemplateProjectPathUsesOrchestraLocale(): void
  {
    $userL10n = $this->createStub(IL10N::class);
    $userL10n->method('t')->willReturn('templates');
    $appL10n = $this->createMock(IL10N::class);
    $appL10n->expects($this->once())->method('t')->with('templates')->willReturn('Vorlagen');
    $config = $this->createStub(ConfigService::class);
    $config->method('getAppL10n')->willReturn($appL10n);
    $service = (new ReflectionClass(ProjectService::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(ProjectService::class, 'configService'))->setValue($service, $config);
    (new ReflectionProperty(ProjectService::class, 'l'))->setValue($service, $userL10n);

    self::assertSame(
      ['Vorlagen', 'Sample'],
      $service->getProjectPathComponents(['type' => ProjectType::TEMPLATE, 'name' => 'Sample']),
    );
  }

  /**
   * @param string $oldSlug
   * @param string $newSlug
   * @param null|string $oldOrganization
   * @param null|string $newOrganization
   * @param bool $retainedFolder
   * @param array $expectedMoves
   * @param bool $associate
   * @param null|class-string<\Throwable> $expectedException
   * @param array $peerOrganizations
   *
   * @return void
   */
  #[Attributes\DataProvider('participantOnlyIdentityChanges')]
  public function testParticipantOnlyIdentityChanges(
    string $oldSlug,
    string $newSlug,
    ?string $oldOrganization,
    ?string $newOrganization,
    bool $retainedFolder,
    array $expectedMoves,
    bool $associate = false,
    ?string $expectedException = null,
    array $peerOrganizations = [],
  ): void {
    $peers = [];
    foreach ($peerOrganizations as $organization) {
      $peer = $this->createStub(Entities\Musician::class);
      $peer->method('getOrganization')->willReturn($organization);
      $peerParticipant = $this->createStub(Entities\ProjectParticipant::class);
      $peerParticipant->method('getMusician')->willReturn($peer);
      $peerParticipant->method('hasParticipationContext')->willReturn(true);
      $peers[] = $peerParticipant;
    }
    $project = $this->createStub(Entities\Project::class);
    $project->method('getParticipants')->willReturn(new ArrayCollection($peers));
    $participant = $this->createStub(Entities\ProjectParticipant::class);
    $participant->method('getProject')->willReturn($project);
    $participant->method('hasParticipationContext')
      ->willReturnCallback(static fn(EnumParticipationContext $context): bool => $associate || $context === EnumParticipationContext::PARTICIPANTS);
    $participant->method('getParticipantFieldsData')->willReturn(new ArrayCollection());
    $musician = $this->createStub(Entities\Musician::class);
    $musician->method('getProjectParticipation')->willReturn(new ArrayCollection([$participant]));

    $config = $this->createStub(ConfigService::class);
    $config->method('getConfigValue')->willReturnCallback(static fn(string $key, mixed $default = null): mixed => match ($key) {
      ConfigConstants::SHARED_FOLDER => 'Shared',
      ConfigConstants::PROJECTS_FOLDER => 'Projects',
      ConfigConstants::PROJECT_PARTICIPANTS_FOLDER => 'Participants',
      ConfigConstants::PROJECT_BUSINESS_CONTACTS_FOLDER => 'BusinessContacts',
      default => $default,
    });
    $config->method('getProjectBusinessContactsFolder')->willReturn('BusinessContacts');
    $config->method('transliterate')->willReturnCallback(static fn(string $value): string => $value);
    $storage = $this->createStub(UserStorage::class);
    $folder = $this->createStub(Folder::class);
    $storage->method('get')->willReturnCallback(
      static fn(?string $path): ?Folder => match ($path) {
        '/Shared/Projects/Project/Participants/' . $oldSlug => $folder,
        '/Shared/Projects/Project/BusinessContacts/acme/' . $oldSlug => $retainedFolder ? $folder : null,
        default => null,
      },
    );
    $moves = [];
    $entityManager = $this->createStub(EntityManager::class);
    $entityManager->method('setFilterEnabled')->willReturn(false);
    $entityManager->method('registerPreFlushAction')->willReturnCallback(
      function($action) use (&$moves): UndoableRunQueue {
        if ($action instanceof UndoableParticipantFolderRename) {
          $moves[] = [
            (new ReflectionProperty(UndoableFolderRename::class, 'oldName'))->getValue($action),
            (new ReflectionProperty(UndoableFolderRename::class, 'newName'))->getValue($action),
          ];
        }
        return $this->createStub(UndoableRunQueue::class);
      },
    );
    $service = $this->getMockBuilder(ProjectService::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getProjectPathPrefix', 'getDocumentsFolderName'])
      ->getMock();
    $service->expects($this->atLeastOnce())->method('getProjectPathPrefix')->willReturn('Project');
    $service->method('getDocumentsFolderName')->willReturn('Documents');
    (new ReflectionProperty(ProjectService::class, 'configService'))->setValue($service, $config);
    (new ReflectionProperty(ProjectService::class, 'userStorage'))->setValue($service, $storage);
    (new ReflectionProperty(ProjectService::class, 'entityManager'))->setValue($service, $entityManager);

    if ($expectedException !== null) {
      $this->expectException($expectedException);
    }
    $service->renameParticipantFoldersForIdentity($musician, $oldSlug, $newSlug, $oldOrganization, $newOrganization);
    self::assertSame($expectedMoves, $moves);
  }

  /** @return array */
  public static function participantOnlyIdentityChanges(): array
  {
    return [
      'invalid old organization on slug change' => [
        'old', 'new', '!!!', '!!!', false,
        [['/Shared/Projects/Project/Participants/old', '/Shared/Projects/Project/Participants/new']],
      ],
      'correct invalid old organization' => ['old', 'old', '!!!', 'Acme', false, []],
      'invalid new organization without retained folder' => ['old', 'old', 'Acme', '!!!', false, []],
      'move retained associate folder' => [
        'old', 'old', 'Acme', 'Other', true,
        [['/Shared/Projects/Project/BusinessContacts/acme/old', '/Shared/Projects/Project/BusinessContacts/other/old']],
      ],
      'invalid new organization with retained folder' => ['old', 'old', 'Acme', '!!!', true, [], false, InvalidArgumentException::class],
      'correct invalid old organization for associate' => ['old', 'old', '!!!', 'Acme', false, [], true],
      'clear invalid old organization for associate' => ['old', 'old', '!!!', null, false, [], true],
      'invalid replacement for associate' => ['old', 'old', '!!!', '???', false, [], true, InvalidArgumentException::class],
      'colliding replacement for associate' => ['old', 'old', '!!!', 'Acme', false, [], true, RuntimeException::class, ['ACME']],
      'move regular folder while correcting invalid old organization' => [
        'old', 'new', '!!!', 'Acme', false,
        [['/Shared/Projects/Project/Participants/old', '/Shared/Projects/Project/Participants/new']],
        true,
      ],
      'move active associate folder' => [
        'old', 'old', 'Acme', 'Other', true,
        [['/Shared/Projects/Project/BusinessContacts/acme/old', '/Shared/Projects/Project/BusinessContacts/other/old']],
        true,
      ],
    ];
  }

  /** @return void */
  public function testBusinessContactProjectFolderUsesUnsetFallback(): void
  {
    $project = $this->createStub(Entities\Project::class);
    $repository = $this->createStub(ProjectsRepository::class);
    $repository->method('ensureProject')->willReturn($project);
    $config = $this->createStub(ConfigService::class);
    $config->method('getConfigValue')->willReturnCallback(
      static fn(string $key, mixed $default = null): mixed => match ($key) {
        ConfigConstants::SHARED_FOLDER => 'Shared',
        ConfigConstants::PROJECTS_FOLDER => 'Projects',
        ConfigConstants::PROJECT_PARTICIPANTS_FOLDER => 'BusinessContacts',
        default => $default,
      },
    );
    $config->method('getProjectBusinessContactsFolder')->willReturn('BusinessPartners');
    $service = $this->getMockBuilder(ProjectService::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getProjectPathPrefix'])
      ->getMock();
    $service->expects(self::once())->method('getProjectPathPrefix')->willReturn('Project');
    (new ReflectionProperty(ProjectService::class, 'configService'))->setValue($service, $config);
    (new ReflectionProperty(ProjectService::class, 'repository'))->setValue($service, $repository);

    self::assertSame(
      '/Shared/Projects/Project/BusinessPartners',
      $service->getProjectFolder($project, ConfigConstants::PROJECT_BUSINESS_CONTACTS_FOLDER),
    );
  }

  /** @return void */
  public function testBusinessContactRootCreationPreservesNewConflicts(): void
  {
    $project = $this->createStub(Entities\Project::class);
    $repository = $this->createStub(ProjectsRepository::class);
    $repository->method('ensureProject')->willReturn($project);
    $l10n = $this->createStub(IL10N::class);
    $l10n->method('t')->willReturnArgument(0);
    $config = $this->createStub(ConfigService::class);
    $config->method('getConfigValue')->willReturnCallback(static fn(string $key, mixed $default = null): mixed => match ($key) {
      ConfigConstants::SHARED_FOLDER => 'Shared',
      ConfigConstants::PROJECTS_FOLDER => 'Projects',
      default => $default,
    });
    $config->method('getProjectBusinessContactsFolder')->willReturn('BusinessContacts');
    $config->method('getAppL10n')->willReturn($l10n);
    $storage = $this->createMock(UserStorage::class);
    $storage->method('get')->willReturn(null);
    $storage->expects(self::once())->method('ensureFolderChain')
      ->with(['Shared', 'Projects', 'Project', 'BusinessContacts'], true)
      ->willThrowException(new AlreadyExistsException('A file appeared after preflight.'));
    $service = $this->getMockBuilder(ProjectService::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getProjectPathPrefix', 'getProjectSkeletonPaths', 'getSupportingDocumentsFolderName'])
      ->getMock();
    $service->expects(self::once())->method('getProjectPathPrefix')->willReturn('Project');
    $service->method('getProjectSkeletonPaths')->willReturn([]);
    $service->method('getSupportingDocumentsFolderName')->willReturn('Documents');
    (new ReflectionProperty(ProjectService::class, 'configService'))->setValue($service, $config);
    (new ReflectionProperty(ProjectService::class, 'repository'))->setValue($service, $repository);
    (new ReflectionProperty(ProjectService::class, 'userStorage'))->setValue($service, $storage);
    (new ReflectionProperty(ProjectService::class, 'l'))->setValue($service, $l10n);

    try {
      $service->ensureProjectFolders($project, only: ProjectService::FOLDER_TYPE_BUSINESS_CONTACTS);
      self::fail('A conflicting file must prevent folder creation.');
    } catch (\Exception $exception) {
      self::assertInstanceOf(AlreadyExistsException::class, $exception->getPrevious());
    }
  }

  /** @return void */
  public function testBusinessContactFolderCreationPreservesNewConflicts(): void
  {
    $project = $this->createStub(Entities\Project::class);
    $musician = $this->createStub(Entities\Musician::class);
    $musician->method('getOrganization')->willReturn(null);
    $musicians = $this->createStub(MusicianService::class);
    $musicians->method('ensureUserIdSlug')->willReturn('person');
    $storage = $this->createMock(UserStorage::class);
    $storage->method('get')->willReturn(null);
    $storage->expects(self::once())->method('ensureFolder')
      ->with('/Project/BusinessContacts/_NoOrganization/person', true)
      ->willThrowException(new AlreadyExistsException('A file appeared after preflight.'));
    $service = $this->getMockBuilder(ProjectService::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['ensureProjectFolders', 'assertBusinessContactOrganizationNoCollision'])
      ->getMock();
    $service->expects(self::once())->method('ensureProjectFolders')->willReturn([
      ProjectService::FOLDER_TYPE_BUSINESS_CONTACTS => '/Project/BusinessContacts',
    ]);
    (new ReflectionProperty(ProjectService::class, 'musicianService'))->setValue($service, $musicians);
    (new ReflectionProperty(ProjectService::class, 'userStorage'))->setValue($service, $storage);

    $this->expectException(AlreadyExistsException::class);
    $service->ensureParticipantFolder($project, $musician, context: EnumParticipationContext::ASSOCIATES);
  }

  /** @return void */
  public function testInvalidLegacyAssociateOrganizationUsesNoOrganizationFolder(): void
  {
    $project = $this->createStub(Entities\Project::class);
    $musician = $this->createStub(Entities\Musician::class);
    $musician->method('getOrganization')->willReturn('!!!');
    $musicians = $this->createStub(MusicianService::class);
    $musicians->method('ensureUserIdSlug')->willReturn('person');
    $storage = $this->createMock(UserStorage::class);
    $storage->expects(self::once())->method('ensureFolder')
      ->with('/Project/BusinessContacts/_NoOrganization/person', true);
    $transliterator = $this->createStub(Transliterator::class);
    $transliterator->method('transliterate')->willReturn('!!!');
    $config = $this->createStub(ConfigService::class);
    $config->method('getProjectBusinessContactsFolder')->willReturn('BusinessContacts');
    $service = $this->getMockBuilder(ProjectService::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['ensureProjectFolders', 'assertBusinessContactOrganizationNoCollision'])
      ->getMock();
    $service->expects(self::once())->method('ensureProjectFolders')->willReturn([
      ProjectService::FOLDER_TYPE_BUSINESS_CONTACTS => '/Project/BusinessContacts',
    ]);
    (new ReflectionProperty(ProjectService::class, 'musicianService'))->setValue($service, $musicians);
    (new ReflectionProperty(ProjectService::class, 'userStorage'))->setValue($service, $storage);
    (new ReflectionProperty(ProjectService::class, 'transliterator'))->setValue($service, $transliterator);
    (new ReflectionProperty(ProjectService::class, 'configService'))->setValue($service, $config);
    (new ReflectionProperty(ProjectService::class, 'skeletonPaths'))->setValue($service, [
      ProjectService::FOLDER_TYPE_PARTICIPANTS_TEMPLATE => '/Templates/Participants',
    ]);
    $storage->method('copyTree');

    $folder = $service->ensureParticipantFolder(
      $project,
      $musician,
      context: EnumParticipationContext::ASSOCIATES,
    );
    self::assertSame('/Project/BusinessContacts/_NoOrganization/person', $folder);
  }

  /**
   * @param EnumParticipantFieldDataType $type
   * @param EnumParticipationContext $fieldContext
   * @param bool $participantRole
   * @param EnumParticipationContext $expected
   *
   * @return void
   */
  #[Attributes\DataProvider('fieldFolderContextCases')]
  public function testFieldFolderContext(
    EnumParticipantFieldDataType $type,
    EnumParticipationContext $fieldContext,
    bool $participantRole,
    EnumParticipationContext $expected,
  ): void {
    $field = $this->createStub(Entities\ProjectParticipantField::class);
    $field->method('getDataType')->willReturn($type);
    $field->method('getParticipationContext')->willReturn($fieldContext);
    $participant = $this->createStub(Entities\ProjectParticipant::class);
    $participant->method('hasParticipationContext')->willReturn($participantRole);
    $musician = $this->createStub(Entities\Musician::class);
    $musician->method('getId')->willReturn(22);
    $project = $this->createStub(Entities\Project::class);
    $project->method('getId')->willReturn(11);
    $looksUpParticipant = $fieldContext === EnumParticipationContext::UNRESTRICTED
      && in_array($type, [
        EnumParticipantFieldDataType::DB_FILE,
        EnumParticipantFieldDataType::RECEIVABLES,
        EnumParticipantFieldDataType::LIABILITIES,
      ], true);
    $entityManager = $this->createMock(EntityManager::class);
    $entityManager->expects($looksUpParticipant ? self::once() : self::never())
      ->method('find')
      ->with(Entities\ProjectParticipant::class, ['project' => 11, 'musician' => 22])
      ->willReturn($participant);
    $service = (new ReflectionClass(ProjectService::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(ProjectService::class, 'entityManager'))->setValue($service, $entityManager);

    self::assertSame($expected, $service->fieldFolderContext($field, $project, $musician));
  }

  /** @return array */
  public static function fieldFolderContextCases(): array
  {
    return [
      'associate unrestricted DB file' => [EnumParticipantFieldDataType::DB_FILE, EnumParticipationContext::UNRESTRICTED, false, EnumParticipationContext::ASSOCIATES],
      'participant unrestricted DB file' => [EnumParticipantFieldDataType::DB_FILE, EnumParticipationContext::UNRESTRICTED, true, EnumParticipationContext::PARTICIPANTS],
      'associate unrestricted receivable' => [EnumParticipantFieldDataType::RECEIVABLES, EnumParticipationContext::UNRESTRICTED, false, EnumParticipationContext::ASSOCIATES],
      'associate unrestricted liability' => [EnumParticipantFieldDataType::LIABILITIES, EnumParticipationContext::UNRESTRICTED, false, EnumParticipationContext::ASSOCIATES],
      'retained unrestricted cloud file' => [EnumParticipantFieldDataType::CLOUD_FILE, EnumParticipationContext::UNRESTRICTED, false, EnumParticipationContext::PARTICIPANTS],
      'retained unrestricted cloud folder' => [EnumParticipantFieldDataType::CLOUD_FOLDER, EnumParticipationContext::UNRESTRICTED, false, EnumParticipationContext::PARTICIPANTS],
      'restricted participant field' => [EnumParticipantFieldDataType::DB_FILE, EnumParticipationContext::PARTICIPANTS, false, EnumParticipationContext::PARTICIPANTS],
      'restricted associate field' => [EnumParticipantFieldDataType::DB_FILE, EnumParticipationContext::ASSOCIATES, true, EnumParticipationContext::ASSOCIATES],
    ];
  }

  /** @return void */
  public function testUnrestrictedDatabaseFieldRequiresProjectParticipation(): void
  {
    $field = $this->createStub(Entities\ProjectParticipantField::class);
    $field->method('getDataType')->willReturn(EnumParticipantFieldDataType::DB_FILE);
    $field->method('getParticipationContext')->willReturn(EnumParticipationContext::UNRESTRICTED);
    $entityManager = $this->createStub(EntityManager::class);
    $entityManager->method('find')->willReturn(null);
    $service = (new ReflectionClass(ProjectService::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(ProjectService::class, 'entityManager'))->setValue($service, $entityManager);

    $this->expectException(RuntimeException::class);
    $service->fieldFolderContext(
      $field,
      $this->createStub(Entities\Project::class),
      $this->createStub(Entities\Musician::class),
    );
  }

  /** @return void */
  public function testFolderContextsRemovedByParticipantDeletion(): void
  {
    $method = new ReflectionMethod(ProjectService::class, 'folderContextsToRemove');
    $cases = [
      'hard-delete dual role' => [
        EnumParticipationContext::UNRESTRICTED,
        true,
        true,
        false,
        false,
        true,
        [EnumParticipationContext::PARTICIPANTS, EnumParticipationContext::ASSOCIATES],
      ],
      'hard-delete after associate role was previously removed' => [
        EnumParticipationContext::PARTICIPANTS,
        true,
        false,
        false,
        false,
        true,
        [EnumParticipationContext::PARTICIPANTS, EnumParticipationContext::ASSOCIATES],
      ],
      'remove associate but retain participant' => [
        EnumParticipationContext::ASSOCIATES,
        true,
        true,
        true,
        false,
        false,
        [EnumParticipationContext::ASSOCIATES],
      ],
      'remove participant but retain associate' => [
        EnumParticipationContext::PARTICIPANTS,
        true,
        true,
        false,
        true,
        false,
        [EnumParticipationContext::PARTICIPANTS],
      ],
      'remove inactive associate context' => [
        EnumParticipationContext::ASSOCIATES,
        true,
        false,
        true,
        false,
        false,
        [],
      ],
    ];
    foreach ($cases as $name => [
      $removed,
      $oldParticipant,
      $oldAssociate,
      $remainingParticipant,
      $remainingAssociate,
      $hardDelete,
      $expected,
    ]) {
      self::assertEquals(
        $expected,
        $method->invoke(
          null,
          $removed,
          $oldParticipant,
          $oldAssociate,
          $remainingParticipant,
          $remainingAssociate,
          $hardDelete,
        ),
        $name,
      );
    }
  }

  /** @return void */
  public function testRemovingParticipantRolePreservesRetainedFolder(): void
  {
    $datum = $this->createStub(Entities\ProjectParticipantFieldDatum::class);
    $data = new ArrayCollection([$datum]);
    [$service, $participant] = $this->participantDeletionFixture(
      hasAssociateRole: true,
      hardDelete: false,
      data: $data,
    );

    $service->deleteProjectParticipant($participant, EnumParticipationContext::PARTICIPANTS);

    self::assertSame(EnumParticipationContext::ASSOCIATES, $participant->getParticipationContext());
    self::assertSame([$datum], $participant->getParticipantFieldsData()->toArray());
  }

  /** @return void */
  public function testParticipantFolderCleanupAccountsForHardDelete(): void
  {
    [$service, $participant] = $this->participantDeletionFixture(
      hasAssociateRole: false,
      hardDelete: true,
    );

    $service->deleteProjectParticipant($participant, EnumParticipationContext::PARTICIPANTS);
  }

  /**
   * @param bool $hasAssociateRole
   * @param bool $hardDelete
   * @param null|ArrayCollection $data
   *
   * @return array{ProjectService, Entities\ProjectParticipant}
   */
  private function participantDeletionFixture(bool $hasAssociateRole, bool $hardDelete, ?ArrayCollection $data = null): array
  {
    $status = EnumParticipationStatus::REGULAR;
    $hasParticipantRole = true;
    $project = $this->createStub(Entities\Project::class);
    $musician = $this->createStub(Entities\Musician::class);
    $participant = $this->createMock(Entities\ProjectParticipant::class);
    $instrument = $this->createStub(Entities\Instrument::class);
    $instrument->method('getName')->willReturn('Violin');
    $projectInstrument = $this->createStub(Entities\ProjectInstrument::class);
    $projectInstrument->method('getInstrument')->willReturn($instrument);
    $participant->method('getPublicName')->willReturn('Test Musician');
    $participant->method('getProject')->willReturn($project);
    $participant->method('getMusician')->willReturn($musician);
    $participant->method('getRealInstruments')->willReturn(new ArrayCollection([$projectInstrument]));
    $participant->method('getNonInstruments')->willReturn(new ArrayCollection());
    $participant->method('getParticipantFieldsData')->willReturn($data ?? new ArrayCollection());
    $participant->method('isDeleted')->willReturn(false);
    $participant->expects(self::once())->method('removeProjectInstrument')->willReturnCallback(
      static function () use (&$hasParticipantRole, $participant): Entities\ProjectParticipant {
        $hasParticipantRole = false;
        return $participant;
      },
    );
    $participant->expects($hasAssociateRole ? self::once() : self::never())
      ->method('setParticipationStatus')->willReturnCallback(
      static function (EnumParticipationStatus $newStatus) use (&$status, $participant): Entities\ProjectParticipant {
        $status = $newStatus;
        return $participant;
      },
    );
    $participant->method('hasParticipationContext')->willReturnCallback(
      static function (EnumParticipationContext $context) use (&$status, &$hasParticipantRole, &$hasAssociateRole): bool {
        return match ($context) {
          EnumParticipationContext::PARTICIPANTS => $status !== EnumParticipationStatus::ASSOCIATED || $hasParticipantRole,
          EnumParticipationContext::ASSOCIATES => $status === EnumParticipationStatus::ASSOCIATED || $hasAssociateRole,
          default => true,
        };
      },
    );
    $participant->method('getParticipationContext')->willReturnCallback(
      static function () use (&$status, &$hasParticipantRole, &$hasAssociateRole): EnumParticipationContext {
        $hasParticipant = $status !== EnumParticipationStatus::ASSOCIATED || $hasParticipantRole;
        $hasAssociate = $status === EnumParticipationStatus::ASSOCIATED || $hasAssociateRole;
        if ($hasParticipant && $hasAssociate) {
          return EnumParticipationContext::UNRESTRICTED;
        }
        return $hasParticipant
          ? EnumParticipationContext::PARTICIPANTS
          : EnumParticipationContext::ASSOCIATES;
      },
    );
    $participant->expects(self::once())->method('unused')->willReturn($hardDelete);
    $entityManager = $this->createMock(EntityManager::class);
    $entityManager->expects($hardDelete ? self::exactly(2) : self::never())
      ->method('registerPreCommitAction')
      ->with(self::isInstanceOf(\OCA\CAFEVDB\Common\UndoableFolderRemove::class))
      ->willReturn($this->createStub(UndoableRunQueue::class));
    $entityManager->method('registerPostCommitAction')
      ->willReturn($this->createStub(UndoableRunQueue::class));
    $service = $this->getMockBuilder(ProjectService::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getParticipantFolder', 'logInfo', 'logException'])
      ->getMock();
    $folderContexts = [
      EnumParticipationContext::PARTICIPANTS,
      EnumParticipationContext::ASSOCIATES,
    ];
    $folderContextIndex = 0;
    $service->expects($hardDelete ? self::exactly(2) : self::never())
      ->method('getParticipantFolder')
      ->with(
        $project,
        $musician,
        self::callback(static function(EnumParticipationContext $context) use (&$folderContextIndex, $folderContexts): bool {
          return $context === ($folderContexts[$folderContextIndex++] ?? null);
        }),
      )
      ->willReturnCallback(
        static fn(Entities\Project $project, Entities\Musician $musician, EnumParticipationContext $context): string
          => '/project/' . $context->value . '/test-musician',
      );
    (new ReflectionProperty(ProjectService::class, 'entityManager'))->setValue($service, $entityManager);

    return [$service, $participant];
  }

  /**
   * @param string $organization
   * @param array $peerOrganizations
   * @param null|class-string<\Throwable> $exception
   *
   * @return void
   */
  #[Attributes\DataProvider('organizationCollisionCases')]
  public function testOrganizationCollisionWithInvalidPeer(
    string $organization,
    array $peerOrganizations,
    ?string $exception,
  ): void {
    $participants = [];
    foreach ($peerOrganizations as $peerOrganization) {
      $peer = $this->createStub(Entities\Musician::class);
      $peer->method('getOrganization')->willReturn($peerOrganization);
      $participant = $this->createStub(Entities\ProjectParticipant::class);
      $participant->method('getMusician')->willReturn($peer);
      $participant->method('hasParticipationContext')->willReturn(true);
      $participants[] = $participant;
    }
    $project = $this->createStub(Entities\Project::class);
    $project->method('getParticipants')->willReturn(new ArrayCollection($participants));
    $musician = $this->createStub(Entities\Musician::class);
    $config = $this->createStub(ConfigService::class);
    $config->method('transliterate')->willReturnCallback(static fn(string $value): string => $value);
    $service = (new ReflectionClass(ProjectService::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(ProjectService::class, 'configService'))->setValue($service, $config);

    if ($exception !== null) {
      $this->expectException($exception);
    }
    $service->assertBusinessContactOrganizationNoCollision($project, $musician, $organization);
    self::assertNull($exception);
  }

  /** @return array */
  public static function organizationCollisionCases(): array
  {
    return [
      'unrepresentable peer' => ['Acme', ['!!!'], null],
      'collision after unrepresentable peer' => ['Acme GmbH', ['!!!', 'ACME GMBH'], RuntimeException::class],
      'invalid requested organization' => ['!!!', ['Acme'], InvalidArgumentException::class],
    ];
  }

  /** @return void */
  public function testOrganizationCollisionIncludesRetainedBusinessContactFolders(): void
  {
    $project = $this->createStub(Entities\Project::class);
    $project->method('getYear')->willReturn(2099);
    $project->method('getName')->willReturn('CollisionProject');
    $project->method('getType')->willReturn(ProjectType::TEMPORARY);
    $project->method('offsetGet')->willReturnCallback(
      static fn(string $offset): mixed => match ($offset) {
        'type' => ProjectType::TEMPORARY,
        'year' => 2099,
        'name' => 'CollisionProject',
        default => null,
      },
    );
    $musician = $this->createStub(Entities\Musician::class);
    $musician->method('getUserIdSlug')->willReturn('person');
    $peerMusician = $this->createStub(Entities\Musician::class);
    $peerMusician->method('getUserIdSlug')->willReturn('other-person');
    $peerParticipant = $this->createStub(Entities\ProjectParticipant::class);
    $peerParticipant->method('getMusician')->willReturn($peerMusician);
    $peerParticipant->method('hasParticipationContext')->willReturn(false);
    $project->method('getParticipants')->willReturn(new ArrayCollection([$peerParticipant]));

    $peer = $this->createStub(Folder::class);
    $peer->method('getName')->willReturn('other-person');
    $organization = $this->createStub(Folder::class);
    $organization->method('getName')->willReturn('acme-gmbh');
    $organization->method('getDirectoryListing')->willReturn([$peer]);
    $root = $this->createStub(Folder::class);
    $root->method('getDirectoryListing')->willReturn([$organization]);

    $storage = $this->createStub(UserStorage::class);
    $storage->method('getFolder')->willReturnCallback(
      static fn(string $path): ?Folder => $path === '/Shared/Projects/2099/CollisionProject/BusinessContacts'
        ? $root
        : null,
    );

    $config = $this->createStub(ConfigService::class);
    $config->method('getProjectBusinessContactsFolder')->willReturn('BusinessContacts');
    $config->method('getConfigValue')->willReturnCallback(
      static fn(string $key): mixed => match ($key) {
        ConfigConstants::SHARED_FOLDER => 'Shared',
        ConfigConstants::PROJECTS_FOLDER => 'Projects',
        default => null,
      },
    );
    $config->method('transliterate')->willReturnCallback(static fn(string $value): string => $value);

    $service = (new ReflectionClass(ProjectService::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(ProjectService::class, 'configService'))->setValue($service, $config);
    (new ReflectionProperty(ProjectService::class, 'userStorage'))->setValue($service, $storage);

    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('Different organizations map to the same retained folder');
    $service->assertBusinessContactOrganizationNoCollision($project, $musician, 'Acme GmbH');
  }
}
