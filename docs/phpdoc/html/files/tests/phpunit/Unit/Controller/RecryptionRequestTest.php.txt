<?php
/**
 * CAFEVDB -- Camerata Academica Freiburg e.V. DataBase.
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @copyright 2026 Claus-Justus Heine
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Unit\Controller;

use OC\AppFramework\Middleware\MiddlewareDispatcher;
use OC\AppFramework\Middleware\OCSMiddleware;
use OCP\AppFramework\OCS\OCSException;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

use OCA\CAFEVDB\AppInfo\Application;
use OCA\CAFEVDB\Controller\EncryptionController;
use OCA\CAFEVDB\Controller\DTO\RecryptionRequest;
use OCA\CAFEVDB\Controller\DTO\RecryptionRequestsResponse;
use OCA\CAFEVDB\Crypto\AsymmetricKeyService;
use OCA\CAFEVDB\Middleware\ExceptionMiddleware;
use OCA\CAFEVDB\Service\AuthorizationService;
use OCA\CAFEVDB\Service\UserEncryptionService;
use OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Middleware\ExceptionMiddleware as ToolkitExceptionMiddleware;

/** Recryption requests and their OCS error responses. */
#[Attributes\CoversClass(EncryptionController::class)]
#[Attributes\CoversClass(ExceptionMiddleware::class)]
#[Attributes\UsesClass(RecryptionRequest::class)]
#[Attributes\UsesClass(RecryptionRequestsResponse::class)]
#[Attributes\UsesClass(Application::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Controller\DTO\UserRecryptionResponse::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\DTO\AbstractDTO::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\DTO\AbstractResponseDTO::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Exceptions\EnduserNotificationException::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Listener\BeforeMessageLoggedEventListener::class)]
#[Attributes\UsesClass(ToolkitExceptionMiddleware::class)]
class RecryptionRequestTest extends TestCase
{
  private AsymmetricKeyService $keyService;
  private UserEncryptionService $userEncryptionService;
  private ContainerInterface $container;
  private EncryptionController $controller;
  private IRequest $request;
  private IL10N $l;

  /** {@inheritdoc} */
  protected function setUp(): void
  {
    $this->request = $this->createStub(IRequest::class);
    $this->request->method('getScriptName')->willReturn('/ocs/v2.php');
    $this->request->method('getFormat')->willReturn('json');
    $this->l = $this->createStub(IL10N::class);
    $this->l->method('t')->willReturnCallback(
      static fn(string $message, mixed $parameters = []): string => vsprintf($message, (array)$parameters),
    );
    $user = $this->createStub(IUser::class);
    $user->method('getUID')->willReturn('member');
    $session = $this->createStub(IUserSession::class);
    $session->method('getUser')->willReturn($user);
    $authorization = $this->createStub(AuthorizationService::class);
    $authorization->method('isAdmin')->willReturn(false);
    $this->container = $this->createStub(ContainerInterface::class);
    $this->container->method('get')->willReturnMap([
      [IUserSession::class, $session],
      [AuthorizationService::class, $authorization],
    ]);
    $this->keyService = $this->createStub(AsymmetricKeyService::class);
    $this->userEncryptionService = $this->createStub(UserEncryptionService::class);
    $this->createController();
  }

  /** @return void */
  public function testOpenApiDocumentsRecryptionResponseSchemas(): void
  {
    $openApi = json_decode(
      file_get_contents(dirname(__DIR__, 4) . '/openapi.json'),
      true,
      flags: JSON_THROW_ON_ERROR,
    );
    $recryptPath = '/ocs/v2.php/apps/cafevdb/api/v1/maintenance/encryption/recrypt';
    $collection = $openApi['paths'][$recryptPath]['get'];
    $userRequest = $openApi['paths'][$recryptPath . '/{userId}']['get'];
    $putRequest = $openApi['paths'][$recryptPath . '/{userId}']['put'];
    $dataSchema = static fn(array $operation, string $status): array =>
      $operation['responses'][$status]['content']['application/json']['schema']['properties']['ocs']['properties']['data'];
    $userData = $dataSchema($userRequest, '200');
    $requestItem = $userData['properties']['requests']['items'];

    self::assertSame(['OCS-APIRequest'], array_column($collection['parameters'], 'name'));
    self::assertSame(['requests', 'messages'], $dataSchema($collection, '200')['required']);
    self::assertArrayNotHasKey('minItems', $userData['properties']['requests']);
    self::assertSame(['userId', 'timeStamp'], $requestItem['required']);
    self::assertSame('string', $requestItem['properties']['userId']['type']);
    self::assertSame('integer', $requestItem['properties']['timeStamp']['type']);
    self::assertSame('string', $userData['properties']['messages']['items']['type']);
    self::assertSame('string', $userRequest['parameters'][0]['schema']['type']);
    self::assertArrayNotHasKey('nullable', $userRequest['parameters'][0]['schema']);

    $putData = $dataSchema($putRequest, '200');
    self::assertSame(['ownerId', 'request'], $putData['required']);
    self::assertSame('string', $putData['properties']['ownerId']['type']);
    self::assertSame(['timestamp'], $putData['properties']['request']['required']);
    self::assertSame('integer', $putData['properties']['request']['properties']['timestamp']['type']);

    foreach ([$collection, $userRequest, $putRequest] as $operation) {
      $forbiddenSchema = $operation['responses']['403']['content']['application/json']['schema'];
      self::assertSame(['ocs'], $forbiddenSchema['required']);
      self::assertSame(['meta', 'data'], $forbiddenSchema['properties']['ocs']['required']);
      self::assertSame(
        ['$ref' => '#/components/schemas/OCSMeta'],
        $forbiddenSchema['properties']['ocs']['properties']['meta'],
      );
      self::assertSame(
        [],
        $forbiddenSchema['properties']['ocs']['properties']['data'],
      );
    }
  }

  /** @return void */
  private function createController(): void
  {
    $this->controller = new EncryptionController(
      'cafevdb',
      $this->request,
      $this->container,
      $this->keyService,
      $this->userEncryptionService,
      new NullLogger,
      $this->l,
    );
  }

  /** @return void */
  public function testMissingRequestReturnsEmptyListAndMessage(): void
  {
    $this->keyService->method('getRecryptionRequests')->willReturn([]);
    $response = $this->controller->getRecryptRequest('member');
    self::assertSame(200, $response->getStatus());
    $this->controller->setOCSVersion(2);
    $payload = json_decode($this->controller->buildResponse($response, 'json')->render(), true, flags: JSON_THROW_ON_ERROR);
    self::assertSame('ok', $payload['ocs']['meta']['status']);
    self::assertSame([], $payload['ocs']['data']['requests']);
    self::assertSame(['Recryption-request for user "member" not found.'], $payload['ocs']['data']['messages']);
  }

  /** @return void */
  public function testExistingRequestIsReturned(): void
  {
    $keyService = $this->createMock(AsymmetricKeyService::class);
    $keyService->expects(self::once())->method('getRecryptionRequests')->with('member')
      ->willReturn([new RecryptionRequest('member', 123)]);
    $this->keyService = $keyService;
    $this->createController();
    $response = $this->controller->getRecryptRequest('member');
    self::assertSame(200, $response->getStatus());
    $this->controller->setOCSVersion(2);
    $payload = json_decode($this->controller->buildResponse($response, 'json')->render(), true, flags: JSON_THROW_ON_ERROR);
    self::assertSame([['userId' => 'member', 'timeStamp' => 123]], $payload['ocs']['data']['requests']);
    self::assertSame([], $payload['ocs']['data']['messages']);
  }

  /** @return void */
  public function testAdminReceivesAllRequestsInSameFormat(): void
  {
    $authorization = $this->createStub(AuthorizationService::class);
    $authorization->method('isAdmin')->willReturn(true);
    $session = $this->createStub(IUserSession::class);
    $user = $this->createStub(IUser::class);
    $user->method('getUID')->willReturn('admin');
    $session->method('getUser')->willReturn($user);
    $this->container = $this->createStub(ContainerInterface::class);
    $this->container->method('get')->willReturnMap([
      [IUserSession::class, $session],
      [AuthorizationService::class, $authorization],
    ]);
    $keyService = $this->createMock(AsymmetricKeyService::class);
    $keyService->expects(self::exactly(2))->method('getRecryptionRequests')->with(null)
      ->willReturnOnConsecutiveCalls([new RecryptionRequest('first', 123), new RecryptionRequest('second', 42)], []);
    $this->keyService = $keyService;
    $this->createController();
    $response = $this->controller->getRecryptRequests();
    $this->controller->setOCSVersion(2);
    $payload = json_decode($this->controller->buildResponse($response, 'json')->render(), true, flags: JSON_THROW_ON_ERROR);
    self::assertSame([
      ['userId' => 'first', 'timeStamp' => 123],
      ['userId' => 'second', 'timeStamp' => 42],
    ], $payload['ocs']['data']['requests']);
    self::assertSame([], $payload['ocs']['data']['messages']);
    $response = $this->controller->getRecryptRequests();
    $payload = json_decode($this->controller->buildResponse($response, 'json')->render(), true, flags: JSON_THROW_ON_ERROR);
    self::assertSame(['requests' => [], 'messages' => []], $payload['ocs']['data']);
  }

  /** @return void */
  public function testAnotherUsersRequestIsForbidden(): void
  {
    $keyService = $this->createMock(AsymmetricKeyService::class);
    $keyService->expects(self::never())->method('getRecryptionRequests');
    $this->keyService = $keyService;
    $this->createController();
    $this->expectException(OCSForbiddenException::class);
    $this->controller->getRecryptRequest('another');
  }

  /** @return void */
  public function testRequestLookupFailureIsNotReportedAsAnEmptyList(): void
  {
    $this->keyService->method('getRecryptionRequests')->willThrowException(new RuntimeException('lookup failed'));
    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('lookup failed');
    $this->controller->getRecryptRequest('member');
  }

  /** @return void */
  public function testMissingRequestIsNotRecrypted(): void
  {
    $this->keyService->method('getRecryptionRequests')->willReturn([]);
    $userEncryptionService = $this->createMock(UserEncryptionService::class);
    $userEncryptionService->expects(self::never())->method('recrypt');
    $this->userEncryptionService = $userEncryptionService;
    $this->createController();
    $this->expectException(OCSNotFoundException::class);
    $this->controller->handleRecryptRequest('member');
  }

  /** @return void */
  public function testPendingRequestIsRecrypted(): void
  {
    $keyService = $this->createMock(AsymmetricKeyService::class);
    $keyService->method('getRecryptionRequests')->willReturn([new RecryptionRequest('member', 123)]);
    $keyService->expects(self::once())->method('pushRecryptionRequestHandledNotification')
      ->with('member')->willReturn($this->createStub(INotification::class));
    $userEncryptionService = $this->createMock(UserEncryptionService::class);
    $userEncryptionService->expects(self::once())->method('recrypt')->with('member')->willReturn(true);
    $this->keyService = $keyService;
    $this->userEncryptionService = $userEncryptionService;
    $this->createController();
    self::assertSame(200, $this->controller->handleRecryptRequest('member')->getStatus());
  }

  /** @return void */
  public function testSilentAdministrativeRecryptionDoesNotRequireRequest(): void
  {
    $keyService = $this->createMock(AsymmetricKeyService::class);
    $keyService->expects(self::never())->method('getRecryptionRequests');
    $userEncryptionService = $this->createMock(UserEncryptionService::class);
    $userEncryptionService->expects(self::once())->method('recrypt')->with('member')->willReturn(true);
    $this->keyService = $keyService;
    $this->userEncryptionService = $userEncryptionService;
    $this->createController();
    self::assertSame(200, $this->controller->handleRecryptRequest('member', notifyUser: false)->getStatus());
  }

  /** @return void */
  public function testAppUsesOcsAwareMiddleware(): void
  {
    self::assertInstanceOf(
      ExceptionMiddleware::class,
      Application::getAppContainer()->get(ToolkitExceptionMiddleware::class),
    );
  }

  /**
   * @param OCSException $exception
   *
   * @param int $status
   *
   * @return void
   */
  #[Attributes\DataProvider('ocsErrors')]
  public function testOcsErrorsReachCoreMiddleware(OCSException $exception, int $status): void
  {
    $appMiddleware = Application::getAppContainer()->get(ToolkitExceptionMiddleware::class);
    $dispatcher = new MiddlewareDispatcher();
    $dispatcher->registerMiddleware(new OCSMiddleware($this->request));
    $dispatcher->registerMiddleware($appMiddleware);
    $dispatcher->beforeController($this->controller, 'getRecryptRequest');
    $response = $dispatcher->afterException($this->controller, 'getRecryptRequest', $exception);
    $payload = json_decode($response->render(), true, flags: JSON_THROW_ON_ERROR);

    self::assertSame($status, $response->getStatus());
    self::assertSame($status, $payload['ocs']['meta']['statuscode']);
    self::assertSame('failure', $payload['ocs']['meta']['status']);
    self::assertSame($exception->getMessage(), $payload['ocs']['meta']['message']);
  }

  /** @return array */
  public static function ocsErrors(): array
  {
    return [
      'not found' => [new OCSNotFoundException('not found'), 404],
      'forbidden' => [new OCSForbiddenException('forbidden'), 403],
    ];
  }

  /** @return void */
  public function testUnexpectedExceptionsRemainServerErrors(): void
  {
    $middleware = Application::getAppContainer()->get(ToolkitExceptionMiddleware::class);
    $response = $middleware->afterException(
      $this->controller,
      'getRecryptRequest',
      new RuntimeException('unexpected failure'),
    );

    self::assertSame(500, $response->getStatus());
  }
}
