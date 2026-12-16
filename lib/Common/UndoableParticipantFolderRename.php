<?php
/**
 * Orchestra member, musician and project management application.
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Common;

use OCA\CAFEVDB\Storage\Database\MountProvider;
use OCP\Files\Mount\IMountManager;
use RuntimeException;

/** Move a participant folder and its request-local database mount together. */
class UndoableParticipantFolderRename extends UndoableFolderRename
{
  /**
   * @param string $oldName
   * @param string $newName
   * @param string $documentsFolder
   */
  public function __construct(string $oldName, string $newName, private string $documentsFolder)
  {
    parent::__construct($oldName, $newName, preserveFiles: true);
  }

  /** {@inheritdoc} */
  public function do(): void
  {
    $this->withRelocatedMount($this->oldName, $this->newName, fn() => parent::do());
  }

  /** {@inheritdoc} */
  public function undo(): void
  {
    $this->withRelocatedMount($this->newName, $this->oldName, fn() => parent::undo());
  }

  /**
   * @param string $source
   * @param string $destination
   * @param callable $rename
   *
   * @return void
   */
  private function withRelocatedMount(string $source, string $destination, callable $rename): void
  {
    $root = $this->userStorage->get(null);
    if ($root === null) {
      throw new RuntimeException('Cannot move a participant folder without a user folder.');
    }
    $prefix = rtrim($root->getPath(), '/');
    $oldMountPath = $prefix . '/' . trim($source, '/') . '/' . $this->documentsFolder . '/';
    $newMountPath = $prefix . '/' . trim($destination, '/') . '/' . $this->documentsFolder . '/';
    $manager = $this->appContainer->get(IMountManager::class);
    $mount = $manager->find($oldMountPath);
    if ($mount === null || $mount->getMountPoint() !== $oldMountPath || $mount->getMountType() !== MountProvider::MOUNT_TYPE) {
      $rename();
      return;
    }
    $destinationMount = $manager->find($newMountPath);
    if ($destinationMount !== null && $destinationMount->getMountPoint() === $newMountPath) {
      throw new RuntimeException('Cannot move participant documents onto an existing mount: ' . $newMountPath);
    }

    $manager->removeMount($oldMountPath);
    $moved = false;
    try {
      $rename();
      $moved = true;
    } finally {
      $mount->setMountPoint($moved ? $newMountPath : $oldMountPath);
      $manager->addMount($mount);
    }
  }
}
