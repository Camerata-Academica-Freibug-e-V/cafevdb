<?php
/**
 * Orchestra member, musician and project management application.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @copyright 2026 Claus-Justus Heine
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Unit\Maintenance\Migrations;

use ReflectionProperty;
use RuntimeException;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use OCP\IL10N;

use OCA\CAFEVDB\Common\ConsoleLogger;
use OCA\CAFEVDB\Database\Doctrine\DeprecationLogger;
use OCA\CAFEVDB\Database\Doctrine\Migrations\AbstractMigration;
use OCA\CAFEVDB\Database\EntityManager;
use OCA\CAFEVDB\Maintenance\Migrations\Version20261217150000;
use OCA\CAFEVDB\Maintenance\ParticipantFieldNameAudit;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Connection;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Schema\Schema;

/** Test the unique-index migration and its duplicate-name pre-check. */
#[CoversClass(Version20261217150000::class)]
#[CoversClass(ParticipantFieldNameAudit::class)]
#[UsesClass(AbstractMigration::class)]
#[UsesClass(ConsoleLogger::class)]
#[UsesClass(DeprecationLogger::class)]
class Version20261217150000Test extends TestCase
{
  /** @return void */
  public function testDuplicatesAbortMigrationAndAreListed(): void
  {
    $connection = $this->createStub(Connection::class);
    $connection->method('fetchAllAssociative')->willReturnOnConsecutiveCalls(
      [['project' => 'Spring', 'name' => 'Score', 'ids' => '1, 2', 'deleted' => 'no, yes']],
      [['project' => 'Spring', 'field' => 'Score', 'label' => 'Piano', 'keys' => 'a, b', 'deleted' => 'no, no']],
    );
    $migration = $this->migration($connection);

    try {
      $migration->up(new Schema());
      self::fail('Duplicate names must abort the migration.');
    } catch (RuntimeException $exception) {
      self::assertStringContainsString('field name "Score"', $exception->getMessage());
      self::assertStringContainsString('option label "Piano"', $exception->getMessage());
    }
    self::assertSame([], $migration->getSql());
  }

  /** @return void */
  public function testCollationIsChangedBeforeIndicesAreCreated(): void
  {
    $connection = $this->createStub(Connection::class);
    $connection->method('fetchAllAssociative')->willReturn([]);
    $migration = $this->migration($connection);
    $migration->up(new Schema());

    $sql = array_map(fn($query) => $query->getStatement(), $migration->getSql());
    self::assertCount(4, $sql);
    self::assertStringContainsString('utf8mb4_bin', $sql[0]);
    self::assertStringContainsString('utf8mb4_bin', $sql[1]);
    self::assertStringContainsString('CREATE UNIQUE INDEX', $sql[2]);
    self::assertStringContainsString('CREATE UNIQUE INDEX', $sql[3]);
  }

  /** @return void */
  public function testDownRestoresCollation(): void
  {
    $migration = $this->migration($this->createStub(Connection::class));
    $migration->down(new Schema());

    $sql = array_map(fn($query) => $query->getStatement(), $migration->getSql());
    self::assertCount(4, $sql);
    self::assertStringContainsString('DROP INDEX', $sql[0]);
    self::assertStringNotContainsString('utf8mb4_bin', $sql[2] . $sql[3]);
  }

  /**
   * @param Connection $connection
   *
   * @return Version20261217150000
   */
  private function migration(Connection $connection): Version20261217150000
  {
    $migration = new Version20261217150000(
      $this->createStub(EntityManager::class),
      $this->createStub(ContainerInterface::class),
      $this->createStub(IL10N::class),
    );
    (new ReflectionProperty($migration, 'connection'))->setValue($migration, $connection);
    return $migration;
  }
}
