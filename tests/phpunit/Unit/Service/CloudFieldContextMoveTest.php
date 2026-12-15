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
use ReflectionProperty;
use RuntimeException;

use OCP\Files\File;
use OCP\Files\Folder;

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
    $service->method('di')->willReturn($projectService);
    (new ReflectionProperty(ProjectParticipantFieldsService::class, 'configService'))->setValue($service, $config);
    (new ReflectionProperty(ProjectParticipantFieldsService::class, 'entityManager'))->setValue($service, $manager);

    $service->handleRenameField($field, 'Old field', 'New field');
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
