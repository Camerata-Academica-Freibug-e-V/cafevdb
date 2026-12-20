<?php
/**
 * CAFEVDB -- Camerata Academica Freiburg e.V. DataBase.
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @copyright 2026 Claus-Justus Heine
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Controller\DTO;

/** A pending recryption request. */
class RecryptionRequest extends \OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\DTO\AbstractDTO
{
  /** {@inheritdoc} */
  public function __construct(
    public readonly string $userId,
    public readonly int $timeStamp,
  ) {
  }

  /**
   * @param array $data
   *
   * @return self
   */
  public static function fromArray(array $data): self
  {
    return new self(userId: $data['userId'], timeStamp: $data['timeStamp']);
  }
}
