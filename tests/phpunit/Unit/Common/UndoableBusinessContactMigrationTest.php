<?php
/**
 * CAFEVDB -- Orchestra Management App.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Unit\Common;

use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

use OCP\Files\Folder;
use OCP\Files\Mount\IMountManager;
use OCP\Files\Mount\IMountPoint;
use OCP\Files\Node;

use OCA\CAFEVDB\Common\AbstractFileSystemUndoable;
use OCA\CAFEVDB\Common\AbstractUndoable;
use OCA\CAFEVDB\Common\UndoableBusinessContactMigration;
use OCA\CAFEVDB\Service\Registration;
use OCA\CAFEVDB\Storage\Database\MountProvider;
use OCA\CAFEVDB\Storage\UserStorage;
use OCA\CAFEVDB\Tests\MockProvider;

/** Test cleanup and restoration in the contact migration undo action. */
#[Attributes\CoversClass(UndoableBusinessContactMigration::class)]
#[Attributes\UsesClass(AbstractFileSystemUndoable::class)]
#[Attributes\UsesClass(AbstractUndoable::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\AppInfo\AbstractApplication::class)]
#[Attributes\UsesClass(Registration::class)]
final class UndoableBusinessContactMigrationTest extends TestCase
{
  /** @return void */
  public function testDoRemovesFolderCreatedBeforePostCreateFailure(): void
  {
    $provider = MockProvider::create($this);
    $folderExists = false;
    $root = $this->createMock(Folder::class);
    $root->method('getPath')->willReturn('/user/files');
    $root->expects($this->once())
      ->method('newFolder')
      ->with('created')
      ->willReturnCallback(static function() use (&$folderExists): Folder {
        $folderExists = true;
        throw new RuntimeException('Post-create listener failed.');
      });

    $created = $this->createMock(Folder::class);
    $created->method('getDirectoryListing')->willReturn([]);
    $created->expects($this->once())
      ->method('delete')
      ->willReturnCallback(static function() use (&$folderExists): void {
        $folderExists = false;
      });
    $mountManager = $this->createMock(IMountManager::class);
    $mountManager->expects($this->once())->method('findIn')->with('/user/files/created/')->willReturn([]);

    $storage = $this->createStub(UserStorage::class);
    $storage->method('getFolder')->willReturnCallback(
      static function(string $path) use (
        &$folderExists,
        $created,
      ): ?Folder {
        return $path === 'created' && $folderExists ? $created : null;
      },
    );
    $storage->method('get')->willReturnCallback(
      static function (
        ?string $path,
        ?string $type = null,
        bool $useCache = false,
        bool $throw = false,
      ) use (
        $root,
        $created,
        &$folderExists,
      ): ?Node {
        if ($path === null) {
          return $root;
        }
        if ($path === 'created' && $folderExists) {
          return $created;
        }
        return null;
      },
    );
    $provider->registerClassInstance(UserStorage::class, $storage, global: true);
    $provider->registerClassInstance(IMountManager::class, $mountManager, global: true);

    $action = new UndoableBusinessContactMigration('source', 'created/target');
    $action->initialize($provider->getAppContainer());

    try {
      $action->do();
      self::fail('A post-create listener failure must fail the migration action.');
    } catch (RuntimeException $exception) {
      self::assertSame('Post-create listener failed.', $exception->getMessage());
    }
    self::assertFalse($folderExists);
  }

  /** @return void */
  public function testUndoReportsFolderThatRemainsAfterDelete(): void
  {
    $provider = MockProvider::create($this);
    $path = 'created/target';
    $root = $this->createStub(Folder::class);
    $root->method('getPath')->willReturn('/user/files');
    $folder = $this->createMock(Folder::class);
    $folder->method('getDirectoryListing')->willReturn([]);
    $folder->expects($this->once())->method('delete');
    $verifiedWhileMountSuspended = false;

    $mount = $this->createStub(IMountPoint::class);
    $mount->method('getMountType')->willReturn(MountProvider::MOUNT_TYPE);
    $mount->method('getMountPoint')->willReturn('/user/files/created/target/Documents/');
    $mountManager = $this->createMock(IMountManager::class);
    $mountManager->expects($this->once())
      ->method('findIn')
      ->willReturn([$mount]);
    $mountManager->expects($this->once())
      ->method('removeMount')
      ->with('/user/files/created/target/Documents/');
    $mountManager->expects($this->once())
      ->method('addMount')
      ->with($mount)
      ->willReturnCallback(static function() use (&$verifiedWhileMountSuspended): void {
        self::assertTrue($verifiedWhileMountSuspended);
      });

    $storage = $this->createStub(UserStorage::class);
    $storage->method('getFolder')->willReturn($folder);
    $storage->method('get')->willReturnCallback(
      static function (
        ?string $lookupPath,
        ?string $type = null,
        bool $useCache = false,
        bool $throw = false,
      ) use (
        $path,
        $root,
        $folder,
        &$verifiedWhileMountSuspended,
      ): ?Node {
        if ($lookupPath === null) {
          return $root;
        }
        if ($lookupPath === $path) {
          self::assertFalse($useCache);
          $verifiedWhileMountSuspended = true;
          return $folder;
        }
        return null;
      },
    );
    $provider->registerClassInstance(UserStorage::class, $storage, global: true);
    $provider->registerClassInstance(IMountManager::class, $mountManager, global: true);

    $action = new UndoableBusinessContactMigration(null, $path);
    (new ReflectionProperty($action, 'done'))->setValue($action, true);
    $action->initialize($provider->getAppContainer());

    try {
      $action->undo();
      self::fail('Undo must report a folder that remains after deletion.');
    } catch (RuntimeException $exception) {
      self::assertSame('Migration folder remains after cleanup: ' . $path, $exception->getMessage());
    }
  }

  /** @return void */
  public function testUndoRetriesParentCleanupAfterPartialFailure(): void
  {
    $provider = MockProvider::create($this);
    $paths = ['created' => true, 'created/deep' => true];
    $createdDeleteCalls = 0;
    $root = $this->createStub(Folder::class);
    $root->method('getPath')->willReturn('/user/files');
    $createdFolder = $this->createMock(Folder::class);
    $createdFolder->method('getDirectoryListing')->willReturn([]);
    $createdFolder->expects(self::exactly(2))
      ->method('delete')
      ->willReturnCallback(static function() use (&$createdDeleteCalls, &$paths): void {
        ++$createdDeleteCalls;
        if ($createdDeleteCalls === 1) {
          throw new RuntimeException('Parent cleanup failed.');
        }
        unset($paths['created']);
      });
    $deepFolder = $this->createMock(Folder::class);
    $deepFolder->method('getDirectoryListing')->willReturn([]);
    $deepFolder->expects(self::once())
      ->method('delete')
      ->willReturnCallback(static function() use (&$paths): void {
        unset($paths['created/deep']);
      });
    $folders = ['created' => $createdFolder, 'created/deep' => $deepFolder];
    $storage = $this->createStub(UserStorage::class);
    $storage->method('getFolder')->willReturnCallback(
      static function(string $path) use (&$paths, $folders): ?Folder {
        return isset($paths[$path]) ? $folders[$path] : null;
      },
    );
    $storage->method('get')->willReturnCallback(
      static function (
        ?string $path,
        ?string $type = null,
        bool $useCache = false,
        bool $throw = false,
      ) use (
        $root,
        &$paths,
        $folders,
      ): ?Node {
        if ($path === null) {
          return $root;
        }
        return isset($paths[$path]) ? $folders[$path] : null;
      },
    );
    $mountManager = $this->createStub(IMountManager::class);
    $mountManager->method('findIn')->willReturn([]);
    $provider->registerClassInstance(UserStorage::class, $storage, global: true);
    $provider->registerClassInstance(IMountManager::class, $mountManager, global: true);

    $action = new UndoableBusinessContactMigration('source', 'created/deep/target');
    (new ReflectionProperty($action, 'createdParents'))->setValue($action, ['created', 'created/deep']);
    $action->initialize($provider->getAppContainer());

    try {
      $action->undo();
      self::fail('Undo must report the first parent cleanup failure.');
    } catch (RuntimeException $exception) {
      self::assertSame('Parent cleanup failed.', $exception->getMessage());
    }
    self::assertSame(['created' => true], $paths);

    $action->undo();

    self::assertSame(2, $createdDeleteCalls);
    self::assertSame([], $paths);
  }

  /** @return void */
  public function testDoRestoresSourceWhenRenameListenerThrowsAfterMove(): void
  {
    $provider = MockProvider::create($this);
    $sourceNode = $this->createStub(Folder::class);
    $paths = ['source' => true];
    $renameCalls = 0;
    $storage = $this->createStub(UserStorage::class);
    $storage->method('get')
      ->willReturnCallback(
        static function (
          ?string $lookupPath,
          ?string $type = null,
          bool $useCache = false,
          bool $throw = false,
        ) use (
          &$paths,
          $sourceNode,
        ): ?Node {
          return isset($paths[$lookupPath]) ? $sourceNode : null;
        },
      );
    $storage->method('rename')
      ->willReturnCallback(
        static function(
          string $oldPath,
          string $newPath,
        ) use (
          &$paths,
          &$renameCalls,
        ): void {
          ++$renameCalls;
          self::assertTrue(isset($paths[$oldPath]));
          self::assertFalse(isset($paths[$newPath]));
          unset($paths[$oldPath]);
          $paths[$newPath] = true;
          if ($oldPath === 'source') {
            throw new RuntimeException('Post-rename listener failed.');
          }
        },
      );
    $provider->registerClassInstance(UserStorage::class, $storage, global: true);

    $action = new UndoableBusinessContactMigration('source', 'target');
    $action->initialize($provider->getAppContainer());

    try {
      $action->do();
      self::fail('A listener failure after a rename must fail the migration action.');
    } catch (RuntimeException $exception) {
      self::assertSame('Post-rename listener failed.', $exception->getMessage());
    }
    self::assertSame(2, $renameCalls);
    self::assertSame(['source' => true], $paths);
  }
}
