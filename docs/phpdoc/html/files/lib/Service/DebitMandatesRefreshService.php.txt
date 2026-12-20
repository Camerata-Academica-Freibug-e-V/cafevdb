<?php
/**
 * CAFEVDB -- Orchestra Management App.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Service;

use OC\Lock\NoopLockingProvider;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use OCP\IUserSession;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use Psr\Container\ContainerInterface;
use RuntimeException;

use OCA\CAFEVDB\Database\EntityManager;
use OCA\CAFEVDB\Storage\Database\Factory;

/** Refresh the global mandate view in an authenticated finance session. */
class DebitMandatesRefreshService
{
  private const INTERVAL = 300;
  private const LAST_REFRESH = 'debitMandatesLastRefresh';
  private const LOCK = 'cafevdb:debit-mandates-refresh';

  // phpcs:disable Squiz.Commenting.FunctionComment.Missing
  public function __construct(
    private string $appName,
    private IUserSession $session,
    private AuthorizationService $authorization,
    private ILockingProvider $locking,
    private IConfig $config,
    private ITimeFactory $clock,
    private ContainerInterface $container,
  ) {
  }
  // phpcs:enable

  /**
   * @param bool $force Run even when the previous refresh is recent.
   *
   * @return void
   */
  public function refreshIfDue(bool $force = false): void
  {
    $user = $this->session->getUser();
    if (!$this->session->isLoggedIn() || $user === null
        || !$this->authorization->authorized($user->getUID(), AuthorizationService::PERMISSION_FINANCE)
        || !$this->authorization->authorized($user->getUID(), AuthorizationService::PERMISSION_FILESYSTEM)) {
      if ($force) {
        throw new RuntimeException('An authenticated finance user with filesystem access is required.');
      }
      return;
    }

    if ($this->locking instanceof NoopLockingProvider) {
      throw new RuntimeException('File locking must be enabled to refresh debit-mandate storage.');
    }
    try {
      $this->locking->acquireLock(self::LOCK, ILockingProvider::LOCK_EXCLUSIVE);
    } catch (LockedException $exception) {
      if ($force) {
        throw $exception;
      }
      return;
    }
    try {
      $now = $this->clock->getTime();
      $lastRefresh = (int)$this->config->getAppValue($this->appName, self::LAST_REFRESH, '0');
      if (!$force && $lastRefresh > 0 && $now >= $lastRefresh && $now - $lastRefresh < self::INTERVAL) {
        return;
      }
      $entityManager = $this->container->get(EntityManager::class);
      if (!$entityManager->connected() || $entityManager->getUserId() !== $user->getUID()) {
        throw new RuntimeException('Authenticated database access is required to refresh debit-mandate storage.');
      }
      $this->container->get(Factory::class)->getDebitMandatesStorage()->synchronize();
      $this->config->setAppValue($this->appName, self::LAST_REFRESH, (string)$this->clock->getTime());
    } finally {
      $this->locking->releaseLock(self::LOCK, ILockingProvider::LOCK_EXCLUSIVE);
    }
  }
}
