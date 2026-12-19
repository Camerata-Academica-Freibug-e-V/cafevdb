<?php
/**
 * Orchestra member, musician and project management application.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @copyright 2026 Claus-Justus Heine
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Unit\Migration;

use RuntimeException;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use OCA\CAFEVDB\Migration\ConfigurePoBoxFolder;

/** Test deriving the post-box folder from the legacy settings. */
#[CoversClass(ConfigurePoBoxFolder::class)]
class ConfigurePoBoxFolderTest extends TestCase
{
  /** @return void */
  public function testSharedFirstComponentBecomesPoBoxFolder(): void
  {
    self::assertSame('Postfach', ConfigurePoBoxFolder::commonFirstComponent(['Postfach/Eingang', 'Postfach/Ausgang']));
    self::assertSame('postbox', ConfigurePoBoxFolder::commonFirstComponent(['/postbox/incoming']));
  }

  /** @return void */
  public function testDifferingFirstComponentsAbort(): void
  {
    $this->expectException(RuntimeException::class);
    ConfigurePoBoxFolder::commonFirstComponent(['postbox/incoming', 'outbox']);
  }

  /** @return void */
  public function testSubFolderNameKeepsLegacyName(): void
  {
    self::assertSame('Eingang', ConfigurePoBoxFolder::subFolderName('Postfach/Eingang'));
    self::assertNull(ConfigurePoBoxFolder::subFolderName('Postfach'));
    self::assertNull(ConfigurePoBoxFolder::subFolderName('Postfach/a/b'));
  }
}
