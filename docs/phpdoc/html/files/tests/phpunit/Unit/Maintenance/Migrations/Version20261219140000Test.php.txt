<?php
/**
 * Orchestra member, musician and project management application.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @copyright 2026 Claus-Justus Heine
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Unit\Maintenance\Migrations;

use RuntimeException;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use OCA\CAFEVDB\Maintenance\Migrations\Version20261219140000;

/** Test deriving the post-box folder from the legacy settings. */
#[CoversClass(Version20261219140000::class)]
class Version20261219140000Test extends TestCase
{
  /** @return void */
  public function testSharedFirstComponentBecomesPoBoxFolder(): void
  {
    self::assertSame('Postfach', Version20261219140000::commonFirstComponent(['Postfach/Eingang', 'Postfach/Ausgang']));
    self::assertSame('postbox', Version20261219140000::commonFirstComponent(['/postbox/incoming']));
  }

  /** @return void */
  public function testDifferingFirstComponentsAbort(): void
  {
    $this->expectException(RuntimeException::class);
    Version20261219140000::commonFirstComponent(['postbox/incoming', 'outbox']);
  }

  /** @return void */
  public function testSubFolderName(): void
  {
    self::assertSame('Eingang', Version20261219140000::subFolderName('Postfach/Eingang'));
    self::assertNull(Version20261219140000::subFolderName('Postfach'));
  }
}
