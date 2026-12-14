<?php
/**
 * CAFEVDB -- Orchestra Management App.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Unit\Common;

use ErrorException;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

use OCP\Files\File;
use OCP\Files\Folder;

use OCA\CAFEVDB\Common\UndoableTextFileUpdate;
use OCA\CAFEVDB\Storage\UserStorage;

/** Test text file updates with optional replacement content. */
#[Attributes\CoversClass(UndoableTextFileUpdate::class)]
final class UndoableTextFileUpdateTest extends TestCase
{
  /** @return void */
  public function testMissingReplacementContentDoesNotTriggerDeprecation(): void
  {
    $storage = $this->createMock(UserStorage::class);
    $storage->method('ensureFolderChain')->willReturn($this->createStub(Folder::class));
    $storage->method('get')->willReturn(null);
    $storage->expects(self::once())->method('putContent')
      ->with('field/README.md', 'Description')
      ->willReturn($this->createStub(File::class));
    $action = new UndoableTextFileUpdate('field/README.md', 'Description');
    (new ReflectionProperty($action, 'userStorage'))->setValue($action, $storage);

    set_error_handler(static function(int $severity, string $message, string $file, int $line): bool {
      if ($severity === E_DEPRECATED) {
        throw new ErrorException($message, 0, $severity, $file, $line);
      }
      return false;
    });
    try {
      $action->do();
    } finally {
      restore_error_handler();
    }
  }
}
