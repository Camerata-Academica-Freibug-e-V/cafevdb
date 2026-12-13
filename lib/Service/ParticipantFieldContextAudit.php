<?php
/**
 * CAFEVDB -- Orchestra Management App.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Service;

use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipantFieldDataType as FieldDataType;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipationContext as ParticipationContext;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipationStatus as ParticipationStatus;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities\ProjectParticipantField;

/** Read-only assessment of participant-field context changes. */
class ParticipantFieldContextAudit
{
  /**
   * @param iterable $fields Project participant fields.
   *
   * @return array<int, array{project_id: ?int, field_id: ?int, musician_id: ?int, reason: string}>
   */
  public function findConflicts(iterable $fields): array
  {
    $conflicts = [];
    foreach ($fields as $field) {
      if ($field->getParticipationContext() !== ParticipationContext::UNRESTRICTED
          || !in_array($field->getDataType(), [FieldDataType::CLOUD_FILE, FieldDataType::CLOUD_FOLDER], true)) {
        continue;
      }

      array_push($conflicts, ...$this->incompatibleData($field, ParticipationContext::PARTICIPANTS, $field->getFieldData()));
    }

    return $conflicts;
  }

  /**
   * @param ProjectParticipantField $field
   * @param ParticipationContext $context Proposed context.
   * @param iterable $data Field data, including any retained soft-deleted data.
   *
   * @return array<int, array{project_id: ?int, field_id: ?int, musician_id: ?int, reason: string}>
   */
  public function incompatibleData(ProjectParticipantField $field, ParticipationContext $context, iterable $data): array
  {
    if ($context === ParticipationContext::UNRESTRICTED) {
      return [];
    }

    $conflicts = [];
    foreach ($data as $datum) {
      $participant = $datum->getProjectParticipant();
      $reason = null;
      if ($participant === null) {
        $reason = 'missing_participant';
      } elseif ($context === ParticipationContext::PARTICIPANTS
          && $participant->getParticipationStatus() === ParticipationStatus::ASSOCIATED) {
        $reason = 'associate_only';
      } elseif ($context === ParticipationContext::ASSOCIATES
          && $participant->getParticipationStatus() !== ParticipationStatus::ASSOCIATED
          && $participant->getNonInstruments()->isEmpty()) {
        $reason = 'participant_only';
      }
      if ($reason !== null) {
        $conflicts[] = [
          'project_id' => $field->getProject()->getId(),
          'field_id' => $field->getId(),
          'musician_id' => $datum->getMusician()?->getId(),
          'reason' => $reason,
        ];
      }
    }
    return $conflicts;
  }
}
