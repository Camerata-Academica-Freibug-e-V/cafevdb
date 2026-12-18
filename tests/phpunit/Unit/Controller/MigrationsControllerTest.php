<?php
/**
 * Orchestra member, musician and project management application.
 *
 * CAFEVDB -- Camerata Academica Freiburg e.V. DataBase.
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @copyright 2026 Claus-Justus Heine
 * @license AGPL-3.0-or-later
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

namespace OCA\CAFEVDB\Tests\Unit\Controller;

use RuntimeException;

use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;

use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;

use OCA\CAFEVDB\Controller;
use OCA\CAFEVDB\Controller\DTO\ApplyMigrationsResponse;
use OCA\CAFEVDB\Exceptions\EnduserNotificationException;
use OCA\CAFEVDB\Service\ConfigService;
use OCA\CAFEVDB\Service\MigrationsServiceInterface;
use OCA\CAFEVDB\Settings\ConfigConstants;
use OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Exceptions\EnduserNotificationException as ToolkitEnduserNotificationException;

/** Test the failing migration path of the MigrationsController. */
#[Attributes\CoversClass(Controller\MigrationsController::class)]
#[Attributes\UsesClass(ApplyMigrationsResponse::class)]
#[Attributes\UsesClass(EnduserNotificationException::class)]
#[Attributes\UsesClass(ToolkitEnduserNotificationException::class)]
class MigrationsControllerTest extends TestCase
{
  private const UNAPPLIED = [
    '20260101000000' => 'first',
    '20260102000000' => 'second',
    '20260103000000' => 'third',
  ];

  /** @return void */
  public function testFailingMigrationReportsVersionAndReason(): void
  {
    $service = $this->createMock(MigrationsServiceInterface::class);
    $service->method('getUnapplied')->willReturn(self::UNAPPLIED);
    $service->expects($this->exactly(2))
      ->method('apply')
      ->willReturnCallback(function(string $version) {
        if ($version === '20260102000000') {
          throw new RuntimeException('conflicting names');
        }
      });

    $controller = $this->makeController($service);

    try {
      $controller->post();
      $this->fail('Expected an EnduserNotificationException.');
    } catch (EnduserNotificationException $e) {
      $this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $e->getHttpStatusCode());
      $this->assertStringContainsString('20260102000000', $e->getMessage());
      $this->assertStringContainsString('conflicting names', $e->getMessage());
      $this->assertStringContainsString('20260101000000', $e->getMessage());
      $this->assertStringContainsString('20260103000000', $e->getMessage());

      /** @var ApplyMigrationsResponse $dto */
      $dto = $e->getContext()[ConfigConstants::MIGRATIONS_KEY];
      $this->assertInstanceOf(ApplyMigrationsResponse::class, $dto);
      $this->assertSame('20260102000000', $dto->failing);
      $this->assertSame(['20260101000000'], $dto->handled);
      $this->assertSame(self::UNAPPLIED, $dto->payload);
    }
  }

  /** @return void */
  public function testSuccessReportsNoFailingMigration(): void
  {
    $service = $this->createStub(MigrationsServiceInterface::class);
    $service->method('getUnapplied')->willReturn(self::UNAPPLIED);

    $response = $this->makeController($service)->post();

    $dto = $response->getData();
    $this->assertNull($dto->failing);
    $this->assertSame(array_map('strval', array_keys(self::UNAPPLIED)), $dto->handled);
  }

  /**
   * @param MigrationsServiceInterface $service
   *
   * @return Controller\MigrationsController
   */
  private function makeController(MigrationsServiceInterface $service): Controller\MigrationsController
  {
    $l = $this->createStub(IL10N::class);
    $l->method('t')->willReturnCallback(
      fn(string $text, $parameters = []) => vsprintf($text, (array)$parameters),
    );
    $l->method('n')->willReturnCallback(
      fn(string $singular, string $plural, int $count, $parameters = []) => vsprintf($count === 1 ? $singular : $plural, (array)$parameters),
    );

    return new Controller\MigrationsController(
      appName: 'cafevdb',
      request: $this->createStub(IRequest::class),
      migrationsService: $service,
      configService: $this->createStub(ConfigService::class),
      l: $l,
    );
  }
}
