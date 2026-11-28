<?php
/**
 * Orchestra member, musician and project management application.
 *
 * CAFEVDB -- Camerata Academica Freiburg e.V. DataBase.
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @copyright 2020-2026 Claus-Justus Heine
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

namespace OCA\CAFEVDB\Controller;

use OCA\RotDrop\DevScripts\PhpToTypeScript;

use Throwable;

use OCP\AppFramework\Http\Attribute as CoreAttributes;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use Psr\Container\ContainerInterface;
use OCP\AppFramework\OCS;
use OCP\AppFramework\OCSController;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface as ILogger;

use OCA\CAFEVDB\Attributes;
use OCA\CAFEVDB\Crypto\AsymmetricKeyService;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities;
use OCA\CAFEVDB\Database\Doctrine\ORM\Repositories;
use OCA\CAFEVDB\Database\EntityManager;
use OCA\CAFEVDB\Exceptions;
use OCA\CAFEVDB\Service\AuthorizationService;
use OCA\CAFEVDB\Service\EncryptionService;
use OCA\CAFEVDB\Service\UserEncryptionService;

/** AJAX end-points in order to support encryption. */
#[PhpToTypeScript\Attributes\TypeScript]
class EncryptionController extends OCSController
{
  use \OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Traits\ResponseTrait;
  use \OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Traits\LoggerTrait;
  use \OCA\CAFEVDB\Traits\EntityManagerTrait;

  public const API_VERSION = 'v1';
  public const BASE_PATH = 'api/' . self::API_VERSION . '/maintenance/encryption';

  public const END_POINT_RECRYPT = 'recrypt';
  public const END_POINT_REVOKE = 'revoke';
  public const END_POINT_BULK_ENCRYPTION = 'bulk-recryption';

  // phpcs:disable Squiz.Commenting.FunctionComment.Missing
  public function __construct(
    $appName,
    IRequest $request,
    protected ContainerInterface $appContainer,
    private AsymmetricKeyService $keyService,
    private UserEncryptionService $userEncryptionService,
    protected ILogger $logger,
    protected IL10N $l,
  ) {
    parent::__construct($appName, $request);
  }
  // phpcs:enable

  /**
   * List pending recryption requests
   *
   * @param null|string $userId Limit requests to this user, or null for all users.
   *
   * @return DataResponse<Http::STATUS_OK, array{requests: list<array{userId: string, timeStamp: int}>, messages: list<string>}, array{}>
   * 200: Pending requests and informational messages
   *
   * @throws OCSForbiddenException When the requested user does not match the current user and the caller is not an administrator.
   */
  #[CoreAttributes\NoAdminRequired]
  #[Attributes\NoGroupMemberRequired]
  #[CoreAttributes\ApiRoute(
    verb: 'GET',
    url: '/' . self::BASE_PATH . '/' . self::END_POINT_RECRYPT . '/{userId}',
    defaults: [ 'userId' => null ],
  )]
  public function getRecryptRequests(?string $userId = null):Response
  {
    if (!$this->isMatchingUserOrAdmin($userId)) {
      throw new OCS\OCSForbiddenException($this->l->t('Access denied for mis-matching user id "%s".', $userId));
    }
    $requests = $this->keyService->getRecryptionRequests($userId);
    $messages = !empty($userId) && empty($requests)
      ? [$this->l->t('Recryption-request for user "%s" not found.', $userId)]
      : [];
    return new DataResponse(new DTO\RecryptionRequestsResponse($requests, $messages)->toArray());
  }

  /**
   * Deny and remove a recryption request
   *
   * @param string $userId User whose request should be removed.
   *
   * @param bool $notifyUser Whether to notify the user that the request was denied.
   *
   * @return DataResponse<Http::STATUS_OK, array{ownerId: string}, array{}>
   * 200: The request was removed
   *
   * @throws OCSNotFoundException When the request cannot be found.
   */
  #[CoreAttributes\AuthorizedAdminSetting(settings: \OCA\CAFEVDB\Settings\Admin::class)]
  #[CoreAttributes\ApiRoute(
    verb: 'DELETE',
    url: '/' . self::BASE_PATH . '/' . self::END_POINT_RECRYPT . '/{userId}',
  )]
  public function deleteRecryptRequest(string $userId, bool $notifyUser = true):Response
  {
    try {
      if ($notifyUser) {
        $this->keyService->pushRecryptionRequestDeniedNotification($userId);
      }
      $this->keyService->removeRecryptionRequestNotification($userId);
    } catch (Exceptions\RecryptionRequestNotFoundException $e) {
      throw new OCS\OCSNotFoundException($this->l->t('Recryption-request for user "%s" not found.', $userId), $e);
    }
    return new DataResponse([
      'ownerId' => $userId,
    ]);
  }

  /**
   * Create a recryption request
   *
   * @param string $userId User requesting recryption.
   *
   * @return DataResponse<Http::STATUS_OK, array{ownerId: string, request: array{timestamp: int}}, array{}>
   * 200: The request was created
   *
   * @throws OCSForbiddenException When the requested user does not match the current user and the caller is not an administrator.
   */
  #[CoreAttributes\NoAdminRequired]
  #[Attributes\NoGroupMemberRequired]
  #[CoreAttributes\ApiRoute(
    verb: 'PUT',
    url: '/' . self::BASE_PATH . '/' . self::END_POINT_RECRYPT . '/{userId}',
  )]
  public function putRecryptRequest(string $userId):Response
  {
    if (!$this->isMatchingUserOrAdmin($userId)) {
      throw new OCS\OCSForbiddenException($this->l->t('Access denied for mis-matching user id "%s".', $userId));
    }
    $this->keyService->removeRecryptionRequestNotification($userId);
    $notification = $this->keyService->pushRecryptionRequestNotification($userId);
    return new DataResponse([
      'ownerId' => $userId,
      'request' => $notification->getSubjectParameters(),
    ]);
  }

  /**
   * Revoke a user's cloud access
   *
   * Remove the row access token from the database and the cloud's user settings,
   * and mark the cloud account as disabled and deactivated.
   *
   * @param string $userId User whose access should be revoked.
   *
   * @param bool $allowFailure Whether to return a failure message instead of rethrowing an error.
   *
   * @return DataResponse<Http::STATUS_OK, array{userId: string, access: 'revoked'}|array{userId: string, status: 'failure', message: string}, array{}>
   * 200: Access was revoked or a failure was returned when allowed
   */
  #[CoreAttributes\AuthorizedAdminSetting(settings: \OCA\CAFEVDB\Settings\Admin::class)]
  #[CoreAttributes\ApiRoute(
    verb: 'POST',
    url: '/' . self::BASE_PATH . '/' . self::END_POINT_REVOKE . '/{userId}',
  )]
  public function revokeCloudAccess(string $userId, bool $allowFailure = false):Response
  {
    try {
      $this->entityManager = $this->appContainer->get(EntityManager::class);
      /** @var Entities\Musician $musician */
      $musician = $this->getDatabaseRepository(Entities\Musician::class)->findByUserId($userId);
      $rowAccessToken = $musician->getRowAccessToken();
      if (!empty($rowAccessToken)) {
        $this->remove($musician->getRowAccessToken());
        $musician->setRowAccessToken(null);
        $this->flush();
      }
      $musician->setCloudAccountDeactivated(true);
      $musician->setCloudAccountDisabled(true);
      $this->flush();
      $this->keyService->deleteSharedPrivateValue($userId, UserEncryptionService::ROW_ACCESS_TOKEN_KEY);
      return new DataResponse([
        'userId' => $userId,
        'access' => 'revoked',
      ]);
    } catch (Throwable $t) {
      if ($allowFailure) {
        return new DataResponse([
          'userId' => $userId,
          'status' => 'failure',
          'message' => $t->getMessage(),
        ]);
      }
      throw $t;
    }
  }

  /**
   * Handle a recryption request
   *
   * @param string $userId User whose data should be recrypted.
   *
   * @param bool $notifyUser Whether to require a pending request and notify the user after handling it.
   *
   * @param bool $allowFailure Whether to return a failure message instead of raising a bad request on recryption failure.
   *
   * @return JSONResponse<Http::STATUS_OK, array{status: 'granted'|'failure', userId: string, keyStatus: 'set'|'unset'|null, message: null|string}, array{}>
   * 200: The request was handled or a failure was returned when allowed
   *
   * @throws OCSBadRequestException When recryption fails and failures are not allowed.
   * @throws OCSNotFoundException When the required pending request cannot be found.
   */
  #[CoreAttributes\AuthorizedAdminSetting(settings: \OCA\CAFEVDB\Settings\Admin::class)]
  #[CoreAttributes\ApiRoute(
    verb: 'POST',
    url: '/' . self::BASE_PATH . '/' . self::END_POINT_RECRYPT . '/{userId}',
  )]
  public function handleRecryptRequest(string $userId, bool $notifyUser = true, bool $allowFailure = false):Response
  {
    try {
      if ($notifyUser && empty($this->keyService->getRecryptionRequests($userId))) {
        throw new OCS\OCSNotFoundException($this->l->t('Recryption-request for user "%s" not found.', $userId));
      }

      try {
        $appEncryptionKey = $this->userEncryptionService->recrypt($userId);
      } catch (Throwable $t) {
        if ($allowFailure) {
          return new DTO\UserRecryptionResponse(
            userId: $userId,
            status: EnumRecryptionStatus::FAILURE,
            message: $t->getMessage(),
          )->response();
        }
        throw new OCS\OCSBadRequestException($t->getMessage(), $t);
      }

      if ($notifyUser) {
        $this->keyService->pushRecryptionRequestHandledNotification($userId);
      }
      $this->keyService->removeRecryptionRequestDeniedNotification($userId);
      $this->keyService->removeRecryptionRequestNotification($userId);

      return new DTO\UserRecryptionResponse(
        userId: $userId,
        keyStatus: empty($appEncryptionKey) ? EnumSetUnset::UNSET : EnumSetUnset::SET,
        status: EnumRecryptionStatus::GRANTED,
      )->response();

    } catch (Exceptions\RecryptionRequestNotFoundException $e) {
      throw new OCS\OCSNotFoundException($this->l->t('Recryption-request for user "%s" not found.', $userId), $e);
    }
  }

  /**
   * Handle bulk recryption requests
   *
   * @param bool $grantAccess If true grant access, if false deny access.
   *
   * @param bool $includeDisabled Whether to include disabled cloud accounts.
   *
   * @param bool $includeDeactivated Whether to include deactivated cloud accounts.
   *
   * @param int $offset Start at the given offset; zero with a zero limit returns only the count.
   *
   * @param int $limit Work at most on that many musicians before returning.
   *
   * @param int $projectId Restrict the operation to this project when positive.
   *
   * @return DataResponse<Http::STATUS_OK, array{count: int}|list<array{status: 'granted'|'revoked'|'failure', userId: string, keyStatus: 'set'|'unset'|null, message: null|string}>, array{}>
   * 200: The matching count or the results for the selected musicians
   */
  #[CoreAttributes\AuthorizedAdminSetting(settings: \OCA\CAFEVDB\Settings\Admin::class)]
  #[CoreAttributes\ApiRoute(
    verb: 'POST',
    url: '/' . self::BASE_PATH . '/' . self::END_POINT_BULK_ENCRYPTION,
  )]
  public function bulkRecryptionRequest(bool $grantAccess, bool $includeDisabled, bool $includeDeactivated, int $offset, int $limit = 1, int $projectId = 0):Response
  {
    $this->entityManager = $this->appContainer->get(EntityManager::class);
    /** @var Repositories\MusiciansRepository */
    $musiciansRepository = $this->getDatabaseRepository(Entities\Musician::class);

    $criteria = [ [ '!userIdSlug' => null ], [ '!userIdSlug' => '' ] ];
    if (!$includeDeactivated) {
      $criteria[] = [ '(|cloudAccountDeactivated' => false ];
      $criteria[] = [ 'cloudAccountDeactivated' => null ];
      $criteria[] = [ ')' => true ];
    }
    if (!$includeDisabled) {
      $criteria[] = [ '(|cloudAccountDisabled' => false ];
      $criteria[] = [ 'cloudAccountDisabled' => null ];
      $criteria[] = [ ')' => true ];
    }
    $criteria[] = [ 'deleted' => null ];
    if ($projectId > 0) {
      $criteria[] = [ 'projectParticipation.project' => $projectId ];
    }

    $orderBy = [ 'surName' => 'ASC', 'firstName' => 'ASC', 'userIdSlug' => 'ASC' ];

    if ($offset == 0 && $limit == 0) {
      return self::dataResponse([
        'count' => $musiciansRepository->count($criteria),
      ]);
    } else {
      $musicians = $musiciansRepository->findBy($criteria, $orderBy, $limit, $offset);
      return self::dataResponse(
        array_map(function(Entities\Musician $musician) use ($grantAccess) {
          try {
            $userId = $musician->getUserIdSlug();
            $this->userEncryptionService->recrypt($userId);
            return new DTO\UserRecryptionResponse(userId: $userId, status: $grantAccess ? EnumRecryptionStatus::GRANTED : EnumRecryptionStatus::REVOKED);
          } catch (Throwable $t) {
            $this->logException($t);
            return new DTO\UserRecryptionResponse(userId: $userId, status: EnumRecryptionStatus::FAILURE);
          }
        }, $musicians)
      );
    }
  }

  /**
   * @param null|string $userId
   *
   * @return bool
   */
  private function isMatchingUserOrAdmin(?string $userId):bool
  {
    /** @var IUserSession $userSession */
    $userSession = $this->appContainer->get(IUserSession::class);

    $currentUserId = $userSession->getUser()
      ? $userSession->getUser()->getUID()
      : null;

    if (!empty($userId) && $currentUserId === $userId) {
      return true;
    }

    /** @var AuthorizationService $authorizationService */
    $authorizationService = $this->appContainer->get(AuthorizationService::class);
    return $authorizationService->isAdmin($currentUserId);
  }
}
