<?php
/**
 * CAFEVDB -- Orchestra Management App.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Common;

use OC\Lock\NoopLockingProvider;
use Psr\Container\ContainerInterface;
use RuntimeException;
use OCP\Lock\ILockingProvider;

use OCA\CAFEVDB\Service\ConfigService;
use OCA\CAFEVDB\Settings\ConfigConstants;
use OCA\CAFEVDB\Storage\UserStorage;

/** Serialize contact-root changes with filesystem creation under that root. */
final class BusinessContactFolderLock
{
  private const LOCK = 'cafevdb:business-contact-folder-root';

  /** @var array<int, int> Reentrant depth per locking-provider instance. */
  private static array $depth = [];

  /**
   * @param ContainerInterface $container
   * @param callable $operation
   *
   * @return mixed
   */
  public static function synchronized(ContainerInterface $container, callable $operation): mixed
  {
    /** @var ILockingProvider $locking */
    $locking = $container->get(ILockingProvider::class);
    if ($locking instanceof NoopLockingProvider) {
      throw new RuntimeException('File locking must be enabled for business-contact folder operations.');
    }

    $providerId = spl_object_id($locking);
    if (isset(self::$depth[$providerId])) {
      ++self::$depth[$providerId];
      try {
        return $operation();
      } finally {
        --self::$depth[$providerId];
      }
    }

    $locking->acquireLock(self::LOCK, ILockingProvider::LOCK_EXCLUSIVE);
    self::$depth[$providerId] = 1;
    try {
      return $operation();
    } finally {
      unset(self::$depth[$providerId]);
      $locking->releaseLock(self::LOCK, ILockingProvider::LOCK_EXCLUSIVE);
    }
  }

  /**
   * Serialize folder creation only when its path is below a project business-contact root.
   *
   * @param ContainerInterface $container
   * @param string $path User-storage-relative path.
   * @param callable $operation
   *
   * @return mixed
   */
  public static function synchronizePathCreation(
    ContainerInterface $container,
    string $path,
    callable $operation,
  ): mixed {
    /** @var ConfigService $config */
    $config = $container->get(ConfigService::class);
    $components = explode(UserStorage::PATH_SEP, trim(UserStorage::normalizePath($path), UserStorage::PATH_SEP));
    $projectsPath = array_merge(
      explode(UserStorage::PATH_SEP, trim((string)$config->getConfigValue(ConfigConstants::SHARED_FOLDER), UserStorage::PATH_SEP)),
      explode(UserStorage::PATH_SEP, trim((string)$config->getConfigValue(ConfigConstants::PROJECTS_FOLDER), UserStorage::PATH_SEP)),
    );

    if (array_slice($components, 0, count($projectsPath)) !== $projectsPath) {
      return $operation();
    }

    $projectPath = array_slice($components, count($projectsPath));
    $businessContactsRoot = trim(
      UserStorage::normalizePath((string)$config->getConfigValue(
        ConfigConstants::PROJECT_BUSINESS_CONTACTS_FOLDER,
        'BusinessContacts',
      )),
      UserStorage::PATH_SEP,
    );
    if (!in_array($businessContactsRoot, [$projectPath[1] ?? null, $projectPath[2] ?? null], true)) {
      return $operation();
    }

    return self::synchronized($container, $operation);
  }
}
