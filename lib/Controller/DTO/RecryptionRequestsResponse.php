<?php
/**
 * CAFEVDB -- Camerata Academica Freiburg e.V. DataBase.
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @copyright 2026 Claus-Justus Heine
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Controller\DTO;

/** Pending recryption requests and informational messages. */
class RecryptionRequestsResponse extends \OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\DTO\AbstractResponseDTO
{
  /**
   * @param array $requests
   *
   * @param array $messages
   */
  public function __construct(
    /** @var RecryptionRequest[] */
    public readonly array $requests,
    /** @var string[] */
    public readonly array $messages = [],
  ) {
  }

  /**
   * @param array $data
   *
   * @return self
   */
  public static function fromArray(array $data): self
  {
    return new self(
      requests: array_map(
        static fn(RecryptionRequest|array $request) => is_array($request) ? RecryptionRequest::fromArray($request) : $request,
        $data['requests'],
      ),
      messages: $data['messages'],
    );
  }
}
