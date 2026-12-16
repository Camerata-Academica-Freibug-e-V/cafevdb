<?php
/**
 * CAFEVDB -- Orchestra Management App.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Common;

use OCA\CAFEVDB\Storage\Database\MountProvider;
use OCP\Files\Folder;
use OCP\Files\Mount\IMountManager;
use RuntimeException;
use Throwable;

/** A non-overwriting move, or folder creation, used by the contact migration. */
class UndoableBusinessContactMigration extends AbstractFileSystemUndoable
{
  /** @var int */
  private static int $moving = 0;

  /** @var list<string> */
  private array $createdParents = [];

  /** @var bool */
  private bool $done = false;

  /**
   * @param ?string $source Null to create an empty destination folder.
   * @param string $destination
   * @param bool $participantFolder Temporarily suspend participant mounts when moving a participant folder.
   */
  public function __construct(
    private ?string $source,
    private string $destination,
    private bool $participantFolder = false,
  ) {
  }

  /** @return bool */
  public static function isMoving(): bool
  {
    return self::$moving > 0;
  }

  /** {@inheritdoc} */
  public function do(): void
  {
    try {
      $this->ensureParents();
      if ($this->userStorage->get($this->destination) !== null) {
        throw new RuntimeException('Migration destination already exists: ' . $this->destination);
      }
      if ($this->source === null) {
        $this->createFolder($this->destination);
      } else {
        if ($this->userStorage->get($this->source) === null) {
          throw new RuntimeException('Migration source no longer exists: ' . $this->source);
        }
        $this->move($this->source, $this->destination);
      }
      $this->done = true;
    } catch (Throwable $exception) {
      try {
        $this->removeCreatedParents();
      } catch (Throwable $cleanupException) {
        throw new RuntimeException('Migration failed and cleanup failed: ' . $cleanupException->getMessage(), 0, $exception);
      }
      throw $exception;
    }
  }

  /** {@inheritdoc} */
  public function undo(): void
  {
    if (!$this->done && $this->createdParents === []) {
      return;
    }
    if ($this->done) {
      if ($this->source === null) {
        $this->removeFolder($this->destination);
      } else {
        if ($this->userStorage->get($this->source) !== null) {
          throw new RuntimeException('Cannot restore occupied migration source: ' . $this->source);
        }
        $this->move($this->destination, $this->source);
      }
      $this->done = false;
    }
    $this->removeCreatedParents();
  }

  /** {@inheritdoc} */
  public function reset(): void
  {
    $this->done = false;
    $this->createdParents = [];
  }

  /** @return void */
  private function ensureParents(): void
  {
    $components = explode('/', trim($this->destination, '/'));
    array_pop($components);
    $path = '';
    foreach ($components as $component) {
      $path = ltrim($path . '/' . $component, '/');
      $node = $this->userStorage->get($path);
      if ($node === null) {
        $this->createFolder($path);
        $this->createdParents[] = $path;
      } elseif (!$node instanceof Folder) {
        throw new RuntimeException('Migration parent is not a folder: ' . $path);
      }
    }
  }

  /**
   * @param string $path
   *
   * @return void
   */
  private function createFolder(string $path): void
  {
    $parentPath = dirname($path);
    $parent = $this->userStorage->get($parentPath === '.' ? null : $parentPath);
    if (!$parent instanceof Folder) {
      throw new RuntimeException('Migration parent is not a folder: ' . $parentPath);
    }
    try {
      $parent->newFolder(basename($path));
    } catch (Throwable $exception) {
      if ($this->userStorage->get($path) instanceof Folder) {
        $this->createdParents[] = $path;
      }
      throw $exception;
    }
  }

  /** @return void */
  private function removeCreatedParents(): void
  {
    while ($this->createdParents !== []) {
      $path = $this->createdParents[count($this->createdParents) - 1];
      $this->removeFolder($path);
      array_pop($this->createdParents);
    }
  }

  /**
   * @param string $path
   *
   * @return void
   */
  private function removeFolder(string $path): void
  {
    $this->withoutParticipantMounts($path, function() use ($path): void {
      $folder = $this->userStorage->getFolder($path);
      if ($folder === null || $folder->getDirectoryListing() !== []) {
        throw new RuntimeException('Cannot remove migration folder: ' . $path);
      }
      $folder->delete();
      if ($this->userStorage->get($path, useCache: false) !== null) {
        throw new RuntimeException('Migration folder remains after cleanup: ' . $path);
      }
    });
  }

  /**
   * @param string $source
   * @param string $destination
   *
   * @return void
   */
  private function move(string $source, string $destination): void
  {
    ++self::$moving;
    try {
      try {
        $this->rename($source, $destination);
      } catch (Throwable $exception) {
        $this->restoreAfterFailedRename($source, $destination, $exception);
        throw $exception;
      }
    } finally {
      --self::$moving;
    }
  }

  /**
   * @param string $source
   * @param string $destination
   *
   * @return void
   */
  private function rename(string $source, string $destination): void
  {
    if (!$this->participantFolder) {
      $this->userStorage->rename($source, $destination);
      return;
    }
    $this->withoutParticipantMounts($source, fn() => $this->userStorage->rename($source, $destination));
  }

  /**
   * Restore a move which may have completed before a listener failed.
   *
   * @param string $source
   * @param string $destination
   * @param Throwable $moveException
   *
   * @return void
   */
  private function restoreAfterFailedRename(string $source, string $destination, Throwable $moveException): void
  {
    if (!$this->participantFolder) {
      $this->restoreFailedRenamePaths($source, $destination, $moveException);
      return;
    }
    $this->withoutParticipantMounts($source, fn() => $this->withoutParticipantMounts(
      $destination,
      fn() => $this->restoreFailedRenamePaths($source, $destination, $moveException),
    ));
  }

  /**
   * @param string $source
   * @param string $destination
   * @param Throwable $moveException
   *
   * @return void
   */
  private function restoreFailedRenamePaths(string $source, string $destination, Throwable $moveException): void
  {
    try {
      $sourceExists = $this->userStorage->get($source, useCache: false) !== null;
      $destinationExists = $this->userStorage->get($destination, useCache: false) !== null;
    } catch (Throwable $inspectionException) {
      throw new RuntimeException(
        'Migration rename failed and path state could not be checked: ' . $inspectionException->getMessage(),
        0,
        $moveException,
      );
    }
    if ($sourceExists && !$destinationExists) {
      return;
    }
    $rollbackException = null;
    if (!$sourceExists && $destinationExists) {
      try {
        $this->userStorage->rename($destination, $source);
      } catch (Throwable $exception) {
        $rollbackException = $exception;
      }
      try {
        $sourceExists = $this->userStorage->get($source, useCache: false) !== null;
        $destinationExists = $this->userStorage->get($destination, useCache: false) !== null;
      } catch (Throwable $inspectionException) {
        throw new RuntimeException(
          'Migration rename rollback could not be verified: ' . $inspectionException->getMessage(),
          0,
          $moveException,
        );
      }
      if ($sourceExists && !$destinationExists) {
        return;
      }
    }
    $message = 'Migration rename failed and rollback left inconsistent paths: ' . $source . ' -> ' . $destination;
    if ($rollbackException !== null) {
      $message .= ' (' . $rollbackException->getMessage() . ')';
    }
    throw new RuntimeException($message, 0, $moveException);
  }

  /**
   * @param string $path
   * @param callable $operation
   *
   * @return void
   */
  private function withoutParticipantMounts(string $path, callable $operation): void
  {
    $root = $this->userStorage->get(null);
    if ($root === null) {
      throw new RuntimeException('Cannot change a migration folder without a user folder.');
    }
    $manager = $this->appContainer->get(IMountManager::class);
    $mountPath = rtrim($root->getPath(), '/') . '/' . trim($path, '/') . '/';
    $suspended = [];
    foreach ($manager->findIn($mountPath) as $mount) {
      if ($mount->getMountType() === MountProvider::MOUNT_TYPE) {
        $manager->removeMount($mount->getMountPoint());
        $suspended[] = $mount;
      }
    }
    try {
      $operation();
    } finally {
      foreach ($suspended as $mount) {
        $manager->addMount($mount);
      }
    }
  }
}
