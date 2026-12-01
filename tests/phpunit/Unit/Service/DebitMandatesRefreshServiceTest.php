<?php
/**
 * CAFEVDB -- Orchestra Management App.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Unit\Service;

use OCA\CAFEVDB\Database\EntityManager;
use OCA\CAFEVDB\Service\AuthorizationService;
use OCA\CAFEVDB\Service\DebitMandatesRefreshService;
use OCA\CAFEVDB\Storage\Database\DebitMandatesStorage;
use OCA\CAFEVDB\Storage\Database\Factory;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/** Test authenticated, throttled mandate refreshes. */
#[CoversClass(DebitMandatesRefreshService::class)]
class DebitMandatesRefreshServiceTest extends TestCase
{
  private IUserSession&MockObject $session;
  private AuthorizationService&MockObject $authorization;
  private ILockingProvider&MockObject $locking;
  private IConfig&MockObject $config;
  private ITimeFactory&MockObject $clock;
  private ContainerInterface&MockObject $container;
  private DebitMandatesStorage&MockObject $storage;
  private DebitMandatesRefreshService $service;

  /** {@inheritdoc} */
  protected function setUp(): void
  {
    $user = $this->createStub(IUser::class);
    $user->method('getUID')->willReturn('alice');
    $this->session = $this->createMock(IUserSession::class);
    $this->session->method('getUser')->willReturn($user);
    $this->session->method('isLoggedIn')->willReturn(true);
    $this->authorization = $this->createMock(AuthorizationService::class);
    $this->locking = $this->createMock(ILockingProvider::class);
    $this->config = $this->createMock(IConfig::class);
    $this->clock = $this->createMock(ITimeFactory::class);
    $this->container = $this->createMock(ContainerInterface::class);
    $this->storage = $this->createMock(DebitMandatesStorage::class);
    $this->service = new DebitMandatesRefreshService(
      'cafevdb',
      $this->session,
      $this->authorization,
      $this->locking,
      $this->config,
      $this->clock,
      $this->container,
    );
  }

  /** @return void */
  public function testUnauthorizedUserDoesNotAccessStorage(): void
  {
    $this->authorization->method('authorized')->willReturn(false);
    $this->container->expects(self::never())->method('get');
    $this->locking->expects(self::never())->method('acquireLock');
    $this->service->refreshIfDue();
  }

  /** @return void */
  public function testRecentRefreshIsThrottled(): void
  {
    $this->authorization->method('authorized')->willReturn(true);
    $this->clock->method('getTime')->willReturn(1000);
    $this->config->method('getAppValue')->willReturn('701');
    $this->container->expects(self::never())->method('get');
    $this->locking->expects(self::once())->method('releaseLock');
    $this->service->refreshIfDue();
  }

  /** @return void */
  public function testSuccessfulRefreshRecordsCompletion(): void
  {
    $this->prepareDueRefresh();
    $this->storage->expects(self::once())->method('synchronize');
    $this->config->expects(self::once())->method('setAppValue')
      ->with('cafevdb', 'debitMandatesLastRefresh', '1000');
    $this->locking->expects(self::once())->method('releaseLock');
    $this->service->refreshIfDue();
  }

  /** @return void */
  public function testFailureDoesNotThrottleRetry(): void
  {
    $this->prepareDueRefresh();
    $this->storage->expects(self::once())->method('synchronize')
      ->willThrowException(new RuntimeException('Reconciliation failed'));
    $this->config->expects(self::never())->method('setAppValue');
    $this->locking->expects(self::once())->method('releaseLock');
    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('Reconciliation failed');
    $this->service->refreshIfDue();
  }

  /** @return void */
  public function testExplicitScanIgnoresThrottle(): void
  {
    $this->prepareDueRefresh('999');
    $this->storage->expects(self::once())->method('synchronize');
    $this->config->expects(self::once())->method('setAppValue');
    $this->service->refreshIfDue(force: true);
  }

  /** @return void */
  public function testConcurrentRefreshIsSkipped(): void
  {
    $this->authorization->method('authorized')->willReturn(true);
    $this->locking->method('acquireLock')->willThrowException(new LockedException('busy'));
    $this->locking->expects(self::never())->method('releaseLock');
    $this->container->expects(self::never())->method('get');
    $this->service->refreshIfDue();
  }

  /** @return void */
  public function testExplicitScanRequiresFinanceAccess(): void
  {
    $this->authorization->method('authorized')->willReturn(false);
    $this->container->expects(self::never())->method('get');
    $this->expectException(RuntimeException::class);
    $this->service->refreshIfDue(force: true);
  }

  /**
   * @param string $lastRefresh
   *
   * @return void
   */
  private function prepareDueRefresh(string $lastRefresh = '700'): void
  {
    $this->authorization->method('authorized')->willReturn(true);
    $this->clock->method('getTime')->willReturn(1000);
    $this->config->method('getAppValue')->willReturn($lastRefresh);
    $entityManager = $this->createStub(EntityManager::class);
    $entityManager->method('connected')->willReturn(true);
    $entityManager->method('getUserId')->willReturn('alice');
    $factory = $this->createStub(Factory::class);
    $factory->method('getDebitMandatesStorage')->willReturn($this->storage);
    $this->container->method('get')->willReturnMap([
      [EntityManager::class, $entityManager],
      [Factory::class, $factory],
    ]);
  }
}
