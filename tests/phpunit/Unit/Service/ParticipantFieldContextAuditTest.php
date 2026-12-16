<?php
/**
 * CAFEVDB -- Orchestra Management App.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Unit\Service;

use ArrayIterator;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipantFieldDataType as FieldDataType;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipationContext as ParticipationContext;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipantFieldMultiplicity as FieldMultiplicity;
use OCA\CAFEVDB\Service\ParticipantFieldContextAudit;
use OCA\CAFEVDB\Service\ProjectParticipantFieldsService;
use OCA\CAFEVDB\Service\ProjectService;
use OCA\CAFEVDB\Storage\UserStorage;
use OCA\CAFEVDB\Wrapped\Doctrine\Common\Collections\Collection;
use OCP\Files\File;
use OCP\Files\Folder;

/** Test the read-only cloud-field context assessment. */
#[Attributes\CoversClass(ParticipantFieldContextAudit::class)]
class ParticipantFieldContextAuditTest extends TestCase
{
  /** @return void */
  public function testReportsAssociateOnlyAndMissingParticipant(): void
  {
    $associate = $this->createStub(Entities\ProjectParticipant::class);
    $associate->method('hasParticipationContext')->willReturn(false);
    $participant = $this->createStub(Entities\ProjectParticipant::class);
    $participant->method('hasParticipationContext')->willReturn(true);
    $musician = $this->createStub(Entities\Musician::class);
    $musician->method('getId')->willReturn(13);

    $data = [];
    foreach ([$associate, $participant, null] as $person) {
      $datum = $this->createStub(Entities\ProjectParticipantFieldDatum::class);
      $datum->method('getProjectParticipant')->willReturn($person);
      $datum->method('getMusician')->willReturn($musician);
      $data[] = $datum;
    }

    $result = (new ParticipantFieldContextAudit)->findConflicts([
      $this->field(FieldDataType::CLOUD_FILE, ParticipationContext::UNRESTRICTED, $data),
    ]);

    self::assertSame([
      ['project_id' => 7, 'field_id' => 11, 'musician_id' => 13, 'reason' => 'associate_only'],
      ['project_id' => 7, 'field_id' => 11, 'musician_id' => 13, 'reason' => 'missing_participant'],
    ], $result);
  }

  /** @return void */
  public function testChecksOnlyUnrestrictedCloudFields(): void
  {
    $associate = $this->createStub(Entities\ProjectParticipant::class);
    $associate->method('hasParticipationContext')->willReturn(false);
    $datum = $this->createStub(Entities\ProjectParticipantFieldDatum::class);
    $datum->method('getProjectParticipant')->willReturn($associate);
    $fields = [
      $this->field(FieldDataType::CLOUD_FOLDER, ParticipationContext::UNRESTRICTED, [$datum]),
      $this->field(FieldDataType::CLOUD_FILE, ParticipationContext::ASSOCIATES, [$datum]),
      $this->field(FieldDataType::TEXT, ParticipationContext::UNRESTRICTED, [$datum]),
    ];

    self::assertCount(1, (new ParticipantFieldContextAudit)->findConflicts($fields));
  }

  /** @return void */
  public function testChecksBothRolesWhenNarrowingToAssociates(): void
  {
    $data = [];
    foreach ([false, true] as $isAssociate) {
      $participant = $this->createStub(Entities\ProjectParticipant::class);
      $participant->method('hasParticipationContext')->willReturnCallback(
        fn(ParticipationContext $context): bool => $context !== ParticipationContext::ASSOCIATES || $isAssociate,
      );
      $datum = $this->createStub(Entities\ProjectParticipantFieldDatum::class);
      $datum->method('getProjectParticipant')->willReturn($participant);
      $data[] = $datum;
    }
    $field = $this->field(FieldDataType::TEXT, ParticipationContext::UNRESTRICTED, $data);
    $audit = new ParticipantFieldContextAudit;

    self::assertSame('participant_only', $audit->incompatibleData($field, ParticipationContext::ASSOCIATES, $data)[0]['reason']);
    self::assertCount(1, $audit->incompatibleData($field, ParticipationContext::ASSOCIATES, $data));
    self::assertSame([], $audit->incompatibleData($field, ParticipationContext::PARTICIPANTS, $data));
    self::assertSame([], $audit->incompatibleData($field, ParticipationContext::UNRESTRICTED, $data));
  }

  /** @return void */
  public function testRegularParticipantPreflightChecksRecordedFieldChildren(): void
  {
    $participant = $this->createStub(Entities\ProjectParticipant::class);
    $datum = $this->createStub(Entities\ProjectParticipantFieldDatum::class);
    $datum->method('getProjectParticipant')->willReturn($participant);
    $datum->method('getOptionValue')->willReturn('recorded.txt');
    $data = $this->createStub(Collection::class);
    $data->method('getIterator')->willReturn(new ArrayIterator([$datum]));
    $field = $this->createStub(Entities\ProjectParticipantField::class);
    $field->method('getDataType')->willReturn(FieldDataType::CLOUD_FILE);
    $field->method('getMultiplicity')->willReturn(FieldMultiplicity::MULTIPLE);
    $field->method('getParticipationContext')->willReturn(ParticipationContext::UNRESTRICTED);
    $field->method('getFieldData')->willReturn($data);

    $project = $this->createStub(Entities\Project::class);
    $project->method('getParticipantFields')->willReturn(new ArrayIterator([$field]));
    $projectService = $this->createStub(ProjectService::class);
    $projectService->method('getParticipantFolder')->willReturn('/Participants/person');
    $fieldsService = $this->createStub(ProjectParticipantFieldsService::class);
    $fieldsService->method('getFileSystemFieldName')->willReturn('Contracts');

    $folder = $this->createStub(Folder::class);
    $file = $this->createStub(File::class);
    $storage = $this->createStub(UserStorage::class);
    $storage->method('getFolder')->willReturnCallback(
      static fn(string $path): ?Folder => $path === '/Participants/person/Contracts' ? $folder : null,
    );
    $storage->method('get')->willReturnCallback(
      static function(?string $path, ?string $type = null, bool $useCache = false, bool $throw = false) use ($file): ?File {
        return $path === '/Participants/person/Contracts/recorded.txt' ? $file : null;
      },
    );

    $audit = new ParticipantFieldContextAudit;
    $lookup = new ReflectionMethod($audit, 'findMissingRegularParticipantCloudData');
    $conflicts = $lookup->invoke($audit, $project, $participant, $projectService, $fieldsService, $storage);

    self::assertSame([], $conflicts);

    $missingStorage = $this->createStub(UserStorage::class);
    $missingStorage->method('getFolder')->willReturn($folder);
    $missingStorage->method('get')->willReturn(null);
    $conflicts = $lookup->invoke(
      $audit,
      $project,
      $participant,
      $projectService,
      $fieldsService,
      $missingStorage,
    );
    self::assertSame([[
      'path' => '/Participants/person/Contracts/recorded.txt',
      'reason' => 'recorded_field_file_is_missing',
    ]], $conflicts);
  }

  /** @return void */
  public function testMigrationPreflightChecksAndPlansRecordedFieldChildren(): void
  {
    $participant = $this->createStub(Entities\ProjectParticipant::class);
    $datum = $this->createStub(Entities\ProjectParticipantFieldDatum::class);
    $datum->method('getProjectParticipant')->willReturn($participant);
    $datum->method('getOptionValue')->willReturn('recorded.txt');
    $data = $this->createStub(Collection::class);
    $data->method('getIterator')->willReturn(new ArrayIterator([$datum]));
    $field = $this->createStub(Entities\ProjectParticipantField::class);
    $field->method('getFieldData')->willReturn($data);

    $file = $this->createStub(File::class);
    $storage = $this->createStub(UserStorage::class);
    $storage->method('get')->willReturnCallback(
      static function(?string $path, ?string $type = null, bool $useCache = false, bool $throw = false) use ($file): ?File {
        return $path === '/Participants/person/Contracts/recorded.txt' ? $file : null;
      },
    );

    $audit = new ParticipantFieldContextAudit;
    $check = new ReflectionMethod($audit, 'checkRecordedCloudFileChildren');
    $result = [
      'conflicts' => [],
      'data_moves' => [],
    ];
    $plannedDataMoves = [];
    $conflictedDataMoveSources = [];
    $args = [
      &$result,
      &$plannedDataMoves,
      &$conflictedDataMoveSources,
      $participant,
      $field,
      $storage,
      '/Participants/person/Contracts',
      '/BusinessContacts/NoOrg/person/Contracts',
    ];
    $check->invokeArgs($audit, $args);

    self::assertSame([], $result['conflicts']);
    self::assertCount(1, $result['data_moves']);
    $move = $result['data_moves'][0];
    self::assertSame(
      '/Participants/person/Contracts/recorded.txt',
      (new ReflectionProperty($move, 'source'))->getValue($move),
    );
    self::assertSame(
      '/BusinessContacts/NoOrg/person/Contracts/recorded.txt',
      (new ReflectionProperty($move, 'destination'))->getValue($move),
    );
  }

  /** @return void */
  public function testMigrationPreflightDoesNotPlanChildrenCoveredByFolderMove(): void
  {
    $participant = $this->createStub(Entities\ProjectParticipant::class);
    $datum = $this->createStub(Entities\ProjectParticipantFieldDatum::class);
    $datum->method('getProjectParticipant')->willReturn($participant);
    $datum->method('getOptionValue')->willReturn('recorded.txt');
    $data = $this->createStub(Collection::class);
    $data->method('getIterator')->willReturn(new ArrayIterator([$datum]));
    $field = $this->createStub(Entities\ProjectParticipantField::class);
    $field->method('getFieldData')->willReturn($data);

    $file = $this->createStub(File::class);
    $storage = $this->createStub(UserStorage::class);
    $storage->method('get')->willReturn($file);

    $audit = new ParticipantFieldContextAudit;
    $check = new ReflectionMethod($audit, 'checkRecordedCloudFileChildren');
    $result = [
      'conflicts' => [],
      'data_moves' => [],
    ];
    $plannedDataMoves = [];
    $conflictedDataMoveSources = [];
    $args = [
      &$result,
      &$plannedDataMoves,
      &$conflictedDataMoveSources,
      $participant,
      $field,
      $storage,
      '/Participants/person/Contracts',
      '/BusinessContacts/NoOrg/person/Contracts',
      false,
    ];
    $check->invokeArgs($audit, $args);

    self::assertSame([], $result['conflicts']);
    self::assertSame([], $result['data_moves']);
  }

  /**
   * @param FieldDataType $type
   * @param ParticipationContext $context
   * @param array $data Project participant field data.
   *
   * @return Entities\ProjectParticipantField
   */
  private function field(FieldDataType $type, ParticipationContext $context, array $data): Entities\ProjectParticipantField
  {
    $project = $this->createStub(Entities\Project::class);
    $project->method('getId')->willReturn(7);
    $collection = $this->createStub(Collection::class);
    $collection->method('getIterator')->willReturn(new ArrayIterator($data));
    $field = $this->createStub(Entities\ProjectParticipantField::class);
    $field->method('getId')->willReturn(11);
    $field->method('getProject')->willReturn($project);
    $field->method('getDataType')->willReturn($type);
    $field->method('getParticipationContext')->willReturn($context);
    $field->method('getFieldData')->willReturn($collection);
    return $field;
  }
}
