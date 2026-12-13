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

use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipantFieldDataType as FieldDataType;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipationContext as ParticipationContext;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipationStatus as ParticipationStatus;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities;
use OCA\CAFEVDB\Service\ParticipantFieldContextAudit;
use OCA\CAFEVDB\Wrapped\Doctrine\Common\Collections\Collection;

/** Test the read-only cloud-field context assessment. */
#[Attributes\CoversClass(ParticipantFieldContextAudit::class)]
class ParticipantFieldContextAuditTest extends TestCase
{
  /** @return void */
  public function testReportsAssociateOnlyAndMissingParticipant(): void
  {
    $associate = $this->createStub(Entities\ProjectParticipant::class);
    $associate->method('getParticipationStatus')->willReturn(ParticipationStatus::ASSOCIATED);
    $participant = $this->createStub(Entities\ProjectParticipant::class);
    $participant->method('getParticipationStatus')->willReturn(ParticipationStatus::REGULAR);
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
    $associate->method('getParticipationStatus')->willReturn(ParticipationStatus::ASSOCIATED);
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
    $noRoles = $this->createStub(Collection::class);
    $noRoles->method('isEmpty')->willReturn(true);
    $hasRole = $this->createStub(Collection::class);
    $hasRole->method('isEmpty')->willReturn(false);
    $data = [];
    foreach ([$noRoles, $hasRole] as $roles) {
      $participant = $this->createStub(Entities\ProjectParticipant::class);
      $participant->method('getParticipationStatus')->willReturn(ParticipationStatus::REGULAR);
      $participant->method('getNonInstruments')->willReturn($roles);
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
