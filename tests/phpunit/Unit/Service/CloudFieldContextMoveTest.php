<?php
/**
 * CAFEVDB -- Orchestra Management App.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Unit\Service;

use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;
use Closure;
use ReflectionProperty;
use RuntimeException;

use OCP\Files\File;
use OCP\Files\Folder;
use Psr\Log\LoggerInterface;

use OCA\CAFEVDB\Common\UndoableBusinessContactMigration;
use OCA\CAFEVDB\Common\GenericUndoable;
use OCA\CAFEVDB\Common\UndoableFolderRemove;
use OCA\CAFEVDB\Common\UndoableRunQueue;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipantFieldDataType as DataType;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipantFieldMultiplicity as Multiplicity;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipationContext as Context;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities;
use OCA\CAFEVDB\Database\EntityManager;
use OCA\CAFEVDB\Service\ConfigService;
use OCA\CAFEVDB\Service\ProjectParticipantFieldsService;
use OCA\CAFEVDB\Service\ProjectService;
use OCA\CAFEVDB\Storage\UserStorage;
use OCA\CAFEVDB\Wrapped\Doctrine\Common\Collections\ArrayCollection;
use OCA\CAFEVDB\Wrapped\Doctrine\ORM\EntityRepository;

/** Test planning cloud field context moves. */
#[Attributes\CoversClass(ProjectParticipantFieldsService::class)]
#[Attributes\UsesClass(GenericUndoable::class)]
#[Attributes\UsesClass(UndoableBusinessContactMigration::class)]
#[Attributes\UsesClass(UndoableFolderRemove::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\UndoableFolderRename::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\UndoableFileSystemNodeRemove::class)]
final class CloudFieldContextMoveTest extends TestCase
{
  /**
   * @param DataType $type
   * @param Multiplicity $multiplicity
   * @param Context $oldContext
   * @param Context $newContext
   * @param bool $occupied
   * @param bool $repeated
   * @param bool $hasData
   * @param bool $sourceExists
   *
   * @return void
   */
  #[Attributes\DataProvider('moveCases')]
  public function testCloudFieldContextMoves(
    DataType $type,
    Multiplicity $multiplicity,
    Context $oldContext,
    Context $newContext,
    bool $occupied,
    bool $repeated,
    bool $hasData = true,
    bool $sourceExists = true,
  ): void {
    $project = $this->createStub(Entities\Project::class);
    $musician = $this->createStub(Entities\Musician::class);
    $musician->method('getUserIdSlug')->willReturn('person');
    $musician->method('getOrganization')->willReturn(null);
    $participant = $this->createStub(Entities\ProjectParticipant::class);
    $participant->method('getMusician')->willReturn($musician);
    $participant->method('hasParticipationContext')->willReturn(true);
    $field = $this->createStub(Entities\ProjectParticipantField::class);
    $field->method('getProject')->willReturn($project);
    $field->method('getDataType')->willReturn($type);
    $field->method('getMultiplicity')->willReturn($multiplicity);
    $field->method('getParticipationContext')->willReturn($repeated ? $oldContext : $newContext);
    $isFolder = $type === DataType::CLOUD_FOLDER || $multiplicity !== Multiplicity::SIMPLE;
    $name = $isFolder ? 'Field' : 'Field-person.pdf';
    $datum = $this->createStub(Entities\ProjectParticipantFieldDatum::class);
    $datum->method('getMusician')->willReturn($musician);
    $datum->method('getProjectParticipant')->willReturn($participant);
    $datum->method('getOptionValue')->willReturn($name);
    $participants = $this->createStub(EntityRepository::class);
    $participants->method('findBy')->willReturn([$participant]);
    $data = $this->createStub(EntityRepository::class);
    $data->method('findBy')->willReturn($hasData ? [$datum] : []);
    $projectService = $this->createStub(ProjectService::class);
    $projectService->method('getParticipantFolder')->willReturnCallback(
      static fn(Entities\Project $project, Entities\Musician $musician, Context $context): string => '/' . $context->value . '/person',
    );
    $source = '/' . $oldContext->value . '/person/' . $name;
    $destination = '/' . $newContext->value . '/person/' . $name;
    $node = $this->createStub($isFolder ? Folder::class : File::class);
    $storage = $this->createStub(UserStorage::class);
    $storage->method('get')->willReturnCallback(
      static fn(?string $path) => ($sourceExists && $path === $source) || ($occupied && $path === $destination) ? $node : null,
    );
    $moves = [];
    $guards = [];
    $manager = $this->createStub(EntityManager::class);
    $manager->method('setFilterEnabled')->willReturn(false);
    $manager->method('registerPreCommitAction')->willReturnCallback(
      function($action) use (&$moves, &$guards): UndoableRunQueue {
        if ($action instanceof GenericUndoable) {
          $guards[] = $action;
        } else {
          $moves[] = $action;
        }
        return $this->createStub(UndoableRunQueue::class);
      },
    );
    $service = $this->getMockBuilder(ProjectParticipantFieldsService::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getDatabaseRepository', 'di', 'getFileSystemFieldName'])
      ->getMock();
    $service->expects($this->exactly(2))->method('getDatabaseRepository')->willReturnCallback(
      static fn(string $class) => $class === Entities\ProjectParticipant::class ? $participants : $data,
    );
    $service->method('di')->willReturnCallback(
      static fn(string $class) => $class === ProjectService::class ? $projectService : $storage,
    );
    $service->method('getFileSystemFieldName')->willReturn('Field');
    (new ReflectionProperty(ProjectParticipantFieldsService::class, 'entityManager'))->setValue($service, $manager);

    if ($occupied) {
      try {
        $service->handleChangeCloudFieldContext($field, $oldContext, $newContext);
        self::fail('An occupied destination must not be overwritten.');
      } catch (RuntimeException $exception) {
        self::assertStringContainsString('destination already exists', $exception->getMessage());
      }
      self::assertSame([], $moves);
      self::assertSame([], $guards);
      return;
    }

    if (!$sourceExists && $hasData) {
      try {
        $service->handleChangeCloudFieldContext($field, $oldContext, $newContext);
        self::fail('A missing recorded file must not be silently ignored.');
      } catch (RuntimeException $exception) {
        self::assertStringContainsString('missing cloud field data', $exception->getMessage());
      }
      self::assertSame([], $moves);
      return;
    }

    $service->handleChangeCloudFieldContext($field, $oldContext, $newContext);
    if (!$sourceExists && !$hasData) {
      self::assertSame([], $moves);
      self::assertSame([], $guards);
      return;
    }
    self::assertCount(1, $moves);
    self::assertSame($source, (new ReflectionProperty(UndoableBusinessContactMigration::class, 'source'))->getValue($moves[0]));
    self::assertSame($destination, (new ReflectionProperty(UndoableBusinessContactMigration::class, 'destination'))->getValue($moves[0]));
    self::assertCount(1, $guards);
    if ($repeated) {
      $this->expectException(RuntimeException::class);
      $this->expectExceptionMessage('more than once');
    }
    $guards[0]->do();
  }

  /**
   * @param bool $initiallyExists
   * @param bool $lateFile
   *
   * @return void
   */
  #[Attributes\DataProvider('skippedFolderCases')]
  public function testSkippedFolderIsLockedAndRechecked(bool $initiallyExists, bool $lateFile): void
  {
    $project = $this->createStub(Entities\Project::class);
    $musician = $this->createStub(Entities\Musician::class);
    $musician->method('getUserIdSlug')->willReturn('person');
    $participant = $this->createStub(Entities\ProjectParticipant::class);
    $participant->method('getMusician')->willReturn($musician);
    $participant->method('hasParticipationContext')->willReturn(false);
    $field = $this->createStub(Entities\ProjectParticipantField::class);
    $field->method('getProject')->willReturn($project);
    $field->method('getDataType')->willReturn(DataType::CLOUD_FOLDER);
    $field->method('getMultiplicity')->willReturn(Multiplicity::SIMPLE);
    $field->method('getParticipationContext')->willReturn(Context::ASSOCIATES);
    $participants = $this->createStub(EntityRepository::class);
    $participants->method('findBy')->willReturn([$participant]);
    $data = $this->createStub(EntityRepository::class);
    $data->method('findBy')->willReturn([]);
    $projectService = $this->createStub(ProjectService::class);
    $projectService->method('getParticipantFolder')->willReturn('/participants/person');
    $file = $this->createStub(File::class);
    $file->method('getName')->willReturn('report.pdf');
    $locked = false;
    $folder = $this->createStub(Folder::class);
    $folder->method('getDirectoryListing')->willReturnCallback(
      static function() use (&$locked, $lateFile, $file): array {
        return $locked && $lateFile ? [$file] : [];
      },
    );
    $storage = $this->createMock(UserStorage::class);
    $storage->method('get')->willReturnCallback(
      static function(string $path) use (&$locked, $initiallyExists, $folder): ?Folder {
        return $initiallyExists || $locked ? $folder : null;
      },
    );
    $storage->expects(self::once())->method('lockPathExclusive')
      ->with('/participants/person/Field')
      ->willReturnCallback(static function() use (&$locked): Closure {
        $locked = true;
        return static function() use (&$locked): void {
          $locked = false;
        };
      });
    $guard = null;
    $manager = $this->createStub(EntityManager::class);
    $manager->method('setFilterEnabled')->willReturn(false);
    $manager->method('registerPreCommitAction')->willReturnCallback(
      function($action) use (&$guard): UndoableRunQueue {
        $guard = $action;
        return $this->createStub(UndoableRunQueue::class);
      },
    );
    $manager->method('holdTransactionLock')->willReturnCallback(
      static function(string $path, Closure $acquire, Closure $check): void {
        $acquire();
        $check();
      },
    );
    $service = $this->getMockBuilder(ProjectParticipantFieldsService::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getDatabaseRepository', 'di', 'getFileSystemFieldName'])
      ->getMock();
    $service->expects(self::exactly(2))->method('getDatabaseRepository')->willReturnCallback(
      static fn(string $class) => $class === Entities\ProjectParticipant::class ? $participants : $data,
    );
    $service->method('di')->willReturnCallback(
      static fn(string $class) => $class === ProjectService::class ? $projectService : $storage,
    );
    $service->method('getFileSystemFieldName')->willReturn('Field');
    (new ReflectionProperty(ProjectParticipantFieldsService::class, 'entityManager'))->setValue($service, $manager);

    $service->handleChangeCloudFieldContext($field, Context::PARTICIPANTS, Context::ASSOCIATES);
    self::assertInstanceOf(GenericUndoable::class, $guard);
    if ($lateFile) {
      $this->expectException(RuntimeException::class);
      $this->expectExceptionMessage('outside the new context');
    }
    $guard->do();
    self::assertTrue($locked);
  }

  /** @return array */
  public static function skippedFolderCases(): array
  {
    return [
      'empty folder stays empty' => [true, false],
      'file added to empty folder' => [true, true],
      'folder and file created after planning' => [false, true],
    ];
  }

  /** @return void */
  public function testRemoveCloudFolderFieldSkipsUnrelatedParticipants(): void
  {
    $unrelated = $this->createMock(Entities\ProjectParticipant::class);
    $unrelated->expects($this->once())
      ->method('hasParticipationContext')
      ->with(Context::ASSOCIATES)
      ->willReturn(false);
    $unrelated->expects($this->never())->method('getMusician');

    $participant = $this->createMock(Entities\ProjectParticipant::class);
    $participant->expects($this->once())
      ->method('hasParticipationContext')
      ->with(Context::ASSOCIATES)
      ->willReturn(true);
    $participant->expects($this->once())
      ->method('getMusician')
      ->willReturn($this->createStub(Entities\Musician::class));

    $project = $this->createStub(Entities\Project::class);
    $project->method('getParticipants')->willReturn(new ArrayCollection([$unrelated, $participant]));
    $field = $this->createStub(Entities\ProjectParticipantField::class);
    $field->method('getProject')->willReturn($project);
    $field->method('getDataType')->willReturn(DataType::CLOUD_FOLDER);
    $field->method('getParticipationContext')->willReturn(Context::ASSOCIATES);

    $actions = [];
    $manager = $this->createStub(EntityManager::class);
    $manager->method('registerPreCommitAction')->willReturnCallback(
      function($action) use (&$actions): UndoableRunQueue {
        $actions[] = $action;
        return $this->createStub(UndoableRunQueue::class);
      },
    );
    $service = $this->getMockBuilder(ProjectParticipantFieldsService::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['di'])
      ->getMock();
    $service->expects($this->never())->method('di');
    (new ReflectionProperty(ProjectParticipantFieldsService::class, 'entityManager'))->setValue($service, $manager);

    $service->handleRemoveField($field);

    self::assertCount(1, $actions);
    self::assertInstanceOf(UndoableFolderRemove::class, $actions[0]);
  }

  /** @return void */
  public function testRenameSkipsUnrelatedParticipantWithUnrepresentableOrganization(): void
  {
    $musician = $this->createStub(Entities\Musician::class);
    $musician->method('getUserIdSlug')->willReturn('person');
    $musician->method('getOrganization')->willReturn('!!!');
    $participant = $this->createMock(Entities\ProjectParticipant::class);
    $participant->expects($this->once())
      ->method('hasParticipationContext')
      ->with(Context::ASSOCIATES)
      ->willReturn(false);
    $participant->method('getMusician')->willReturn($musician);
    $project = $this->createStub(Entities\Project::class);
    $project->method('getParticipants')->willReturn(new ArrayCollection([$participant]));
    $field = $this->createStub(Entities\ProjectParticipantField::class);
    $field->method('getProject')->willReturn($project);
    $field->method('getDataType')->willReturn(DataType::CLOUD_FOLDER);
    $field->method('getParticipationContext')->willReturn(Context::ASSOCIATES);
    $projectService = $this->createMock(ProjectService::class);
    $projectService->expects($this->never())->method('getParticipantFolder');
    $config = $this->createStub(ConfigService::class);
    $config->method('transliterate')->willReturnCallback(static fn(string $value): string => $value);
    $manager = $this->createStub(EntityManager::class);
    $manager->method('setFilterEnabled')->willReturn(false);
    $service = $this->getMockBuilder(ProjectParticipantFieldsService::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['di'])
      ->getMock();
    $service->expects($this->once())->method('di')->willReturn($projectService);
    (new ReflectionProperty(ProjectParticipantFieldsService::class, 'configService'))->setValue($service, $config);
    (new ReflectionProperty(ProjectParticipantFieldsService::class, 'entityManager'))->setValue($service, $manager);

    $service->handleRenameField($field, 'Old field', 'New field');
  }

  /**
   * @param DataType $type
   * @param Multiplicity $multiplicity
   * @param int $actionCount
   *
   * @return void
   */
  #[Attributes\DataProvider('renameFieldTypes')]
  public function testRenameSkipsParticipantsWithoutSlug(DataType $type, Multiplicity $multiplicity, int $actionCount): void
  {
    $participants = [];
    foreach ([null, '', 'person'] as $slug) {
      $musician = $this->createStub(Entities\Musician::class);
      $musician->method('getUserIdSlug')->willReturn($slug);
      $participant = $this->createStub(Entities\ProjectParticipant::class);
      $participant->method('getMusician')->willReturn($musician);
      $participant->method('hasParticipationContext')->willReturn(true);
      $participants[] = $participant;
    }

    $project = $this->createStub(Entities\Project::class);
    $project->method('getParticipants')->willReturn(new ArrayCollection($participants));
    $field = $this->createStub(Entities\ProjectParticipantField::class);
    $field->method('getProject')->willReturn($project);
    $field->method('getDataType')->willReturn($type);
    $field->method('getMultiplicity')->willReturn($multiplicity);
    $field->method('getParticipationContext')->willReturn(Context::PARTICIPANTS);
    if ($type === DataType::CLOUD_FILE && $multiplicity === Multiplicity::SIMPLE) {
      $field->method('getSelectableOptions')->willReturn(new ArrayCollection());
    }
    $projectService = $this->createMock(ProjectService::class);
    $projectService->expects($this->once())->method('getParticipantFolder')->willReturn('/participants/person');
    $logger = $this->createMock(LoggerInterface::class);
    $logger->expects($this->exactly(2))->method('warning')
      ->with('Skipping cloud-field rename for a participant without a user-id slug.', self::callback(
        static fn(array $context): bool => array_keys($context) === ['musicianId', 'projectId', 'fieldId'],
      ));
    $config = $this->createStub(ConfigService::class);
    $config->method('logger')->willReturn($logger);
    $manager = $this->createMock(EntityManager::class);
    $manager->method('setFilterEnabled')->willReturn(false);
    $manager->expects($this->exactly($actionCount))->method('registerPreCommitAction')
      ->willReturn($this->createStub(UndoableRunQueue::class));
    $service = $this->getMockBuilder(ProjectParticipantFieldsService::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['di'])
      ->getMock();
    $service->expects($this->once())->method('di')->willReturn($projectService);
    (new ReflectionProperty(ProjectParticipantFieldsService::class, 'configService'))->setValue($service, $config);
    (new ReflectionProperty(ProjectParticipantFieldsService::class, 'entityManager'))->setValue($service, $manager);

    $service->handleRenameField($field, 'Old field', 'New field');
  }

  /** @return array */
  public static function renameFieldTypes(): array
  {
    return [
      'cloud folder' => [DataType::CLOUD_FOLDER, Multiplicity::SIMPLE, 1],
      'multiple cloud files' => [DataType::CLOUD_FILE, Multiplicity::MULTIPLE, 1],
      'simple cloud file' => [DataType::CLOUD_FILE, Multiplicity::SIMPLE, 0],
    ];
  }

  /** @return array */
  public static function moveCases(): array
  {
    return [
      'folder to associates' => [DataType::CLOUD_FOLDER, Multiplicity::SIMPLE, Context::PARTICIPANTS, Context::ASSOCIATES, false, false],
      'multiple files to participants' => [DataType::CLOUD_FILE, Multiplicity::MULTIPLE, Context::ASSOCIATES, Context::PARTICIPANTS, false, false],
      'simple file to associates' => [DataType::CLOUD_FILE, Multiplicity::SIMPLE, Context::PARTICIPANTS, Context::ASSOCIATES, false, false],
      'occupied destination' => [DataType::CLOUD_FOLDER, Multiplicity::SIMPLE, Context::PARTICIPANTS, Context::ASSOCIATES, true, false],
      'repeated context change' => [DataType::CLOUD_FOLDER, Multiplicity::SIMPLE, Context::PARTICIPANTS, Context::ASSOCIATES, false, true],
      'missing recorded file' => [DataType::CLOUD_FILE, Multiplicity::SIMPLE, Context::PARTICIPANTS, Context::ASSOCIATES, false, false, true, false],
      'no file or data' => [DataType::CLOUD_FILE, Multiplicity::SIMPLE, Context::PARTICIPANTS, Context::ASSOCIATES, false, false, false, false],
    ];
  }
}
