<?php
/**
 * Orchestra member, musician and project management application.
 *
 * CAFEVDB -- Camerata Academica Freiburg e.V. DataBase.
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @copyright 2026 Claus-Justus Heine
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Common;

use OCA\CAFEVDB\Database\Doctrine\ORM\Entities\ProjectParticipantFieldDatum;

/** Rename a participant cloud file and update its recorded path atomically. */
class UndoableCloudFileRename extends UndoableFileRename
{
  private bool $datumUpdated = false;

  private ?string $oldOptionValue = null;

  /**
   * @param string $oldName
   * @param string $newName
   * @param ProjectParticipantFieldDatum $fieldDatum
   * @param bool $gracefully
   */
  public function __construct(
    string $oldName,
    string $newName,
    private ProjectParticipantFieldDatum $fieldDatum,
    bool $gracefully = false,
  ) {
    parent::__construct($oldName, $newName, $gracefully);
  }

  /** {@inheritdoc} */
  public function do(): void
  {
    parent::do();
    if ($this->gracefully === self::GRACEFULLY_PERFORMED) {
      return;
    }

    $this->oldOptionValue = $this->fieldDatum->getOptionValue();
    if ($this->oldOptionValue === basename($this->oldName)) {
      $this->fieldDatum->setOptionValue(basename($this->newName));
      $this->datumUpdated = true;
    }
  }

  /** {@inheritdoc} */
  public function undo(): void
  {
    parent::undo();
    if ($this->datumUpdated) {
      $this->fieldDatum->setOptionValue($this->oldOptionValue);
    }
    $this->datumUpdated = false;
  }

  /** {@inheritdoc} */
  public function reset(): void
  {
    parent::reset();
    $this->datumUpdated = false;
    $this->oldOptionValue = null;
  }
}
