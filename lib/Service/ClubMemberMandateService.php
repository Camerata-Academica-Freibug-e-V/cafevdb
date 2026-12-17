<?php
/**
 * CAFEVDB -- Orchestra Management App.
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @copyright 2026 Claus-Justus Heine
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Service;

use RuntimeException;
use Throwable;

use OCA\CAFEVDB\Database\EntityManager;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities;
use OCA\CAFEVDB\Settings\ConfigConstants;
use OCA\CAFEVDB\Storage\Database\DatabaseStorageNodeNameTrait;
use OCA\CAFEVDB\Storage\Database\ProjectParticipantsStorage;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Connection;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Platforms\SQLitePlatform;
use OCP\IL10N;

/** Audit and repair participant links to club mandates. */
class ClubMemberMandateService
{
  use DatabaseStorageNodeNameTrait;

  /**
   * @param ConfigService $configService
   * @param EntityManager $entityManager
   */
  public function __construct(
    private ConfigService $configService,
    private EntityManager $entityManager,
  ) {
  }

  /** @return IL10N */
  protected function getAppL10n(): IL10N
  {
    return $this->configService->getAppL10n();
  }

  /**
   * Serialize participant reconciliation and mandate uploads for a musician.
   *
   * @param Connection $connection
   * @param int $musicianId
   *
   * @return void
   */
  public static function lockMusician(Connection $connection, int $musicianId): void
  {
    if (!$connection->isTransactionActive()) {
      throw new RuntimeException('Mandate synchronization requires an active transaction.');
    }
    if (!($connection->getDatabasePlatform() instanceof SQLitePlatform)) {
      $connection->createQueryBuilder()
        ->select('id')
        ->from('Musicians')
        ->where('id = :musicianId')
        ->setParameter('musicianId', $musicianId)
        ->forUpdate()
        ->fetchOne();
    }
  }

  /**
   * Audit or repair club mandate links, optionally for a newly added participant.
   *
   * @param bool $repair
   * @param null|Entities\ProjectParticipant $participant Blocked automatic links abort participant creation.
   *
   * @return array{summary: array, links: array}
   */
  public function reconcileClubMandates(bool $repair = false, ?Entities\ProjectParticipant $participant = null): array
  {
    $reconciler = new ClubMemberMandateReconciler(
      $this->entityManager->getConnection(),
      (int)$this->configService->getConfigValue(ConfigConstants::CLUB_MEMBER_PROJECT_ID_KEY, 0),
      $this->getDebitMandatesFolderName(),
      function(array $candidate): int {
        $target = $this->entityManager->find(Entities\ProjectParticipant::class, [
          'musician' => (int)$candidate['musician_id'],
          'project' => (int)$candidate['project_id'],
        ]);
        $file = $this->entityManager->find(Entities\EncryptedFile::class, (int)$candidate['file_id']);
        if ($target === null || $file === null) {
          throw new RuntimeException('The participant or mandate file disappeared during reconciliation.');
        }
        $storage = new ProjectParticipantsStorage([
          'configService' => $this->configService,
          'participant' => $target,
        ]);
        return $storage->linkClubMandate($file, $candidate['name'], $candidate['root_id'])->getId();
      },
    );
    $musicianId = $participant?->getMusician()->getId();
    $projectId = $participant?->getProject()->getId();
    if (!$repair) {
      return $reconciler->reconcile(false, $musicianId, $projectId);
    }
    $this->entityManager->beginTransaction();
    try {
      $report = $reconciler->reconcile(true, $musicianId, $projectId);
      if ($participant !== null && !empty($report['summary']['blocked'])) {
        throw new RuntimeException('Club mandate links could not be synchronized: ' . json_encode($report, JSON_THROW_ON_ERROR));
      }
      $this->entityManager->flush();
      $this->entityManager->commit();
      return $report;
    } catch (Throwable $exception) {
      $this->entityManager->rollback();
      throw $exception;
    }
  }
}
