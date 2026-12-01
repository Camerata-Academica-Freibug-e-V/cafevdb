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
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/** Test authenticated, throttled mandate refreshes. */
#[CoversClass(DebitMandatesRefreshService::class)]
class DebitMandatesRefreshServiceTest extends TestCase
{
  private IUserSession $session;
  private AuthorizationService $authorization;
  private ILockingProvider $locking;
  private IConfig $config;
  private ITimeFactory $clock;
  private ContainerInterface $container;
  private DebitMandatesStorage $storage;

  /** {@inheritdoc} */
  protected function setUp(): void
  {
    $user = $this->createStub(IUser::class);
    $user->method('getUID')->willReturn('alice');
    $this->session = $this->createStub(IUserSession::class);
    $this->session->method('getUser')->willReturn($user);
    $this->session->method('isLoggedIn')->willReturn(true);
    $this->authorization = $this->createStub(AuthorizationService::class);
    $this->locking = $this->createStub(ILockingProvider::class);
    $this->config = $this->createStub(IConfig::class);
    $this->clock = $this->createStub(ITimeFactory::class);
    $this->container = $this->createStub(ContainerInterface::class);
    $this->storage = $this->createStub(DebitMandatesStorage::class);
  }

  /** @return DebitMandatesRefreshService */
  private function service(): DebitMandatesRefreshService
  {
    return new DebitMandatesRefreshService(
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
    $container = $this->container = $this->createMock(ContainerInterface::class);
    $locking = $this->locking = $this->createMock(ILockingProvider::class);
    $container->expects(self::never())->method('get');
    $locking->expects(self::never())->method('acquireLock');
    $this->service()->refreshIfDue();
  }

  /** @return void */
  public function testRecentRefreshIsThrottled(): void
  {
    $this->authorization->method('authorized')->willReturn(true);
    $this->clock->method('getTime')->willReturn(1000);
    $this->config->method('getAppValue')->willReturn('701');
    $container = $this->container = $this->createMock(ContainerInterface::class);
    $locking = $this->locking = $this->createMock(ILockingProvider::class);
    $container->expects(self::never())->method('get');
    $locking->expects(self::once())->method('releaseLock');
    $this->service()->refreshIfDue();
  }

  /** @return void */
  public function testSuccessfulRefreshRecordsCompletion(): void
  {
    $storage = $this->storage = $this->createMock(DebitMandatesStorage::class);
    $config = $this->config = $this->createMock(IConfig::class);
    $locking = $this->locking = $this->createMock(ILockingProvider::class);
    $this->prepareDueRefresh();
    $storage->expects(self::once())->method('synchronize');
    $config->expects(self::once())->method('setAppValue')
      ->with('cafevdb', 'debitMandatesLastRefresh', '1000');
    $locking->expects(self::once())->method('releaseLock');
    $this->service()->refreshIfDue();
  }

  /** @return void */
  public function testFailureDoesNotThrottleRetry(): void
  {
    $storage = $this->storage = $this->createMock(DebitMandatesStorage::class);
    $config = $this->config = $this->createMock(IConfig::class);
    $locking = $this->locking = $this->createMock(ILockingProvider::class);
    $this->prepareDueRefresh();
    $storage->expects(self::once())->method('synchronize')
      ->willThrowException(new RuntimeException('Reconciliation failed'));
    $config->expects(self::never())->method('setAppValue');
    $locking->expects(self::once())->method('releaseLock');
    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('Reconciliation failed');
    $this->service()->refreshIfDue();
  }

  /** @return void */
  public function testExplicitScanIgnoresThrottle(): void
  {
    $storage = $this->storage = $this->createMock(DebitMandatesStorage::class);
    $config = $this->config = $this->createMock(IConfig::class);
    $this->prepareDueRefresh('999');
    $storage->expects(self::once())->method('synchronize');
    $config->expects(self::once())->method('setAppValue');
    $this->service()->refreshIfDue(force: true);
  }

  /** @return void */
  public function testConcurrentRefreshIsSkipped(): void
  {
    $this->authorization->method('authorized')->willReturn(true);
    $locking = $this->locking = $this->createMock(ILockingProvider::class);
    $container = $this->container = $this->createMock(ContainerInterface::class);
    $locking->method('acquireLock')->willThrowException(new LockedException('busy'));
    $locking->expects(self::never())->method('releaseLock');
    $container->expects(self::never())->method('get');
    $this->service()->refreshIfDue();
  }

  /** @return void */
  public function testExplicitScanRequiresFinanceAccess(): void
  {
    $this->authorization->method('authorized')->willReturn(false);
    $container = $this->container = $this->createMock(ContainerInterface::class);
    $container->expects(self::never())->method('get');
    $this->expectException(RuntimeException::class);
    $this->service()->refreshIfDue(force: true);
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
