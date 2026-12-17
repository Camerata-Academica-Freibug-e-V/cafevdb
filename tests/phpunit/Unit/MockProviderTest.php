<?php
/**
 * CAFEVDB -- Orchestra Management App.
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @copyright 2026 Claus-Justus Heine
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Unit;

use RuntimeException;

use OCA\CAFEVDB\AppInfo\Application;
use OCA\CAFEVDB\Tests\MockProvider;
use OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Service\AnyToPdf;
use OCP\Server;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/** Verify that eager dependency injection does not require external converters. */
#[CoversNothing]
class MockProviderTest extends TestCase
{
  /** @return void */
  public function testPdfConverterIsMockedInTheAppContainer(): void
  {
    $provider = MockProvider::create($this);
    $converter = Server::get(Application::class)->getContainer()->get(AnyToPdf::class);
    self::assertSame($provider->getAnyToPdf(), $converter);

    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('Unexpected PDF conversion');
    $converter->convertData('document');
  }
}
