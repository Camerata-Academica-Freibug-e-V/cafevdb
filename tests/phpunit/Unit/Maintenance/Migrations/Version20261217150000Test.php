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
use OCA\CAFEVDB\Service\ConfigService;
use OCA\CAFEVDB\Service\ProjectParticipantFieldsService;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Connection;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Query\Expression\ExpressionBuilder;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Query\QueryBuilder;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Result;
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
    $connection = $this->connectionReturning(
      [],
      [],
      [],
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
  public function testFileSystemNamesAreRenamedAndCollisionsAbort(): void
  {
    $fields = [
      ['field_id' => '1', 'opt_key' => null, 'project' => 'Spring', 'field' => 'My Field', 'name' => 'My Field', 'is_file' => '1'],
    ];
    $options = [
      ['field_id' => '1', 'opt_key' => 'AB12', 'project' => 'Spring', 'field' => 'My Field', 'name' => 'Score A', 'is_file' => '1'],
    ];
    $connection = $this->connectionReturning([], $fields, $options, [], []);
    $migration = $this->migration($connection);
    $migration->up(new Schema());

    $sql = array_map(fn($query) => $query->getStatement(), $migration->getSql());
    self::assertCount(6, $sql);
    self::assertStringContainsString('UPDATE', $sql[0]);
    self::assertSame(['MyField', 1], $migration->getSql()[0]->getParameters());
    self::assertSame(['ScoreA', 1, 'AB12'], $migration->getSql()[1]->getParameters());

    $fields[] = ['field_id' => '2', 'opt_key' => null, 'project' => 'Spring', 'field' => 'MyField', 'name' => 'MyField', 'is_file' => '0'];
    $connection = $this->connectionReturning([], $fields, [], [], []);
    $migration = $this->migration($connection);
    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('all map to the file-system name "MyField"');
    $migration->up(new Schema());
  }

  /** @return void */
  public function testNamesDifferingFromLegacyFolderNamesAbort(): void
  {
    $fields = [
      ['field_id' => '1', 'opt_key' => null, 'project' => 'Spring', 'field' => 'my field', 'name' => 'my field', 'is_file' => '1'],
    ];
    $connection = $this->connectionReturning([], $fields, [], [], []);
    $migration = $this->migration($connection);
    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('existing folders are named "myfield"');
    $migration->up(new Schema());
  }

  /** @return void */
  public function testLegacyNamesAreReportedAsFixable(): void
  {
    $fields = [
      ['field_id' => '1', 'opt_key' => null, 'project' => 'Spring', 'field' => 'my field', 'name' => 'my field', 'is_file' => '1'],
    ];
    $connection = $this->connectionReturning($fields, []);
    $service = $this->createStub(ProjectParticipantFieldsService::class);
    $service->method('normalizeFileSystemName')->willReturnCallback(fn(string $name) => str_replace(' ', '', ucwords($name)));
    $service->method('legacyFileSystemName')->willReturnCallback(fn(string $name) => str_replace(' ', '', $name));

    $changes = ParticipantFieldNameAudit::findFileSystemNameChanges(
      $connection,
      fn(string $name) => $service->normalizeFileSystemName($name),
      fn(string $name) => $service->legacyFileSystemName($name),
    );

    self::assertCount(1, $changes['legacy']);
    self::assertSame('MyField', $changes['legacy'][0]['new']);
    self::assertSame('myfield', $changes['legacy'][0]['legacy']);
    self::assertCount(1, $changes['problems']);
    self::assertStringContainsString('--fix', $changes['problems'][0]);
  }

  /** @return void */
  public function testPendingTranslationBecomesFieldNameWithoutFolderRename(): void
  {
    $translated = [['project' => 'Spring', 'field_id' => '1', 'field' => 'files', 'translation' => 'Dateien']];
    $fields = [
      ['field_id' => '1', 'opt_key' => null, 'project' => 'Spring', 'field' => 'files', 'name' => 'files', 'is_file' => '1'],
    ];
    $migration = $this->migration($this->connectionReturning($translated, $fields, [], [], []));
    $migration->up(new Schema());

    $sql = $migration->getSql();
    self::assertCount(5, $sql);
    self::assertSame(['Dateien', 1], $sql[0]->getParameters());
  }

  /** @return void */
  public function testCollationIsChangedBeforeIndicesAreCreated(): void
  {
    $connection = $this->connectionReturning();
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
   * The audit builds its queries with the query builder, hence provide a
   * connection whose builder hands out the given result sets in turn.
   *
   * @param array ...$results Result of the n-th executed query, further queries yield no rows.
   *
   * @return Connection
   */
  private function connectionReturning(array ...$results): Connection
  {
    $connection = $this->createStub(Connection::class);
    $connection->method('createQueryBuilder')->willReturnCallback(function() use (&$results) {
      $builder = $this->createStub(QueryBuilder::class);
      foreach (['select', 'from', 'innerJoin', 'where', 'andWhere', 'groupBy', 'having', 'orderBy', 'addOrderBy', 'setParameter'] as $method) {
        $builder->method($method)->willReturnSelf();
      }
      $builder->method('expr')->willReturn(new ExpressionBuilder($this->createStub(Connection::class)));
      $result = $this->createStub(Result::class);
      $result->method('fetchAllAssociative')->willReturn(array_shift($results) ?? []);
      $builder->method('executeQuery')->willReturn($result);
      return $builder;
    });
    return $connection;
  }

  /**
   * @param Connection $connection
   *
   * @return Version20261217150000
   */
  private function migration(Connection $connection): Version20261217150000
  {
    $entityManager = $this->createStub(EntityManager::class);
    $entityManager->method('getConnection')->willReturn($connection);
    $service = $this->createStub(ProjectParticipantFieldsService::class);
    $service->method('normalizeFileSystemName')->willReturnCallback(
      fn(string $name) => str_replace(' ', '', ucwords($name)),
    );
    $service->method('legacyFileSystemName')->willReturnCallback(
      fn(string $name) => str_replace(' ', '', $name),
    );
    $container = $this->createStub(ContainerInterface::class);
    $config = $this->createStub(ConfigService::class);
    $config->method('getAppLocale')->willReturn('de_DE.UTF-8');
    $container->method('get')->willReturnCallback(
      fn(string $id) => $id === ConfigService::class ? $config : $service,
    );
    $migration = new Version20261217150000(
      $entityManager,
      $container,
      $this->createStub(IL10N::class),
    );
    return $migration;
  }
}
