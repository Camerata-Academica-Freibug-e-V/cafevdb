<?php
/**
 * Orchestra member, musician and project management application.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @copyright 2026 Claus-Justus Heine
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Unit\Maintenance\Migrations;

use OCA\CAFEVDB\Common\ConsoleLogger;
use OCA\CAFEVDB\Database\Doctrine\DeprecationLogger;
use OCA\CAFEVDB\Database\Doctrine\Migrations\AbstractMigration;
use OCA\CAFEVDB\Database\EntityManager;
use OCA\CAFEVDB\Maintenance\Migrations\Version20261129220000;
use OCA\CAFEVDB\Service\CloudUserConnectorService;
use OCA\CAFEVDB\Service\EncryptionService;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Schema\Schema;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/** Test the file-data migration's retry and view-refresh behavior. */
#[CoversClass(Version20261129220000::class)]
#[UsesClass(AbstractMigration::class)]
#[UsesClass(ConsoleLogger::class)]
#[UsesClass(DeprecationLogger::class)]
class Version20261129220000Test extends TestCase
{
  /** @return void */
  public function testDryRunDoesNotResolveConnectorServices(): void
  {
    $container = $this->createMock(ContainerInterface::class);
    $container->expects($this->never())->method('get');
    $migration = $this->migration($container);
    $migration->setDryRun(true);
    $migration->postUp(new Schema());
    $migration->postDown(new Schema());
  }

  /**
   * @param string $setting
   * @param null|string $database
   *
   * @return void
   */
  #[DataProvider('connectorSettings')]
  public function testRefreshFollowsConnectorSettings(string $setting, ?string $database): void
  {
    $config = $this->createStub(EncryptionService::class);
    $config->method('getConfigValue')->willReturnMap([
      ['musicianPersonalizedViews', 'off', false, $setting],
      ['cloudUserViewsDatabase', null, false, $database],
    ]);
    $connector = $this->createMock(CloudUserConnectorService::class);
    $connector->expects($setting === 'on' ? $this->exactly(2) : $this->never())
      ->method('updateMusicianPersonalizedViews')->with($database);
    $container = $this->createStub(ContainerInterface::class);
    $container->method('get')->willReturnMap([
      [EncryptionService::class, $config],
      [CloudUserConnectorService::class, $connector],
    ]);
    $migration = $this->migration($container);
    $migration->setDryRun(false);
    $migration->postUp(new Schema());
    $migration->postDown(new Schema());
  }

  /** @return array */
  public static function connectorSettings(): array
  {
    return [
      'default database' => ['on', null],
      'separate database' => ['on', 'connector'],
      'disabled' => ['off', null],
    ];
  }

  /** @return void */
  public function testRefreshFailureReportsRetryAndPreservesCause(): void
  {
    $config = $this->createStub(EncryptionService::class);
    $config->method('getConfigValue')->willReturnMap([
      ['musicianPersonalizedViews', 'off', false, 'on'],
      ['cloudUserViewsDatabase', null, false, null],
    ]);
    $failure = new RuntimeException('View creation failed');
    $connector = $this->createStub(CloudUserConnectorService::class);
    $connector->method('updateMusicianPersonalizedViews')->willThrowException($failure);
    $container = $this->createStub(ContainerInterface::class);
    $container->method('get')->willReturnMap([
      [EncryptionService::class, $config],
      [CloudUserConnectorService::class, $connector],
    ]);
    $migration = $this->migration($container);
    $migration->setDryRun(false);

    try {
      $migration->postUp(new Schema());
      self::fail('A failed view refresh must abort the migration.');
    } catch (RuntimeException $exception) {
      self::assertSame($failure, $exception->getPrevious());
      self::assertStringContainsString('retry migration 20261129220000', $exception->getMessage());
    }
  }

  /** @return void */
  public function testAlreadyAppliedSchemaDoesNotQueueDdlOnRetry(): void
  {
    $schema = new Schema();
    $table = $schema->createTable('FileData');
    $table->addColumn('id', 'integer', ['autoincrement' => true]);
    $table->addColumn('file_id', 'integer');
    $table->setPrimaryKey(['id']);
    $table->addUniqueIndex(['file_id'], 'UNIQ_969FA96893CB796C');
    $migration = $this->migration($this->createStub(ContainerInterface::class));
    $migration->up($schema);
    self::assertSame([], $migration->getSql());
    $migration->down($schema);
    self::assertCount(1, $migration->getSql());

    $schema = new Schema();
    $table = $schema->createTable('FileData');
    $table->addColumn('file_id', 'integer');
    $table->addColumn('lazy_file_data_dummy', 'boolean');
    $table->setPrimaryKey(['file_id', 'lazy_file_data_dummy']);
    $table->addIndex(['file_id'], 'IDX_969FA96893CB796C');
    $migration = $this->migration($this->createStub(ContainerInterface::class));
    $migration->down($schema);
    self::assertSame([], $migration->getSql());
    $migration->up($schema);
    self::assertCount(1, $migration->getSql());
  }

  /** @return void */
  public function testUnexpectedSchemaIsNotSilentlyAccepted(): void
  {
    $schema = new Schema();
    $table = $schema->createTable('FileData');
    $table->addColumn('id', 'integer', ['autoincrement' => true]);
    $table->addColumn('file_id', 'integer');
    $table->setPrimaryKey(['id']);
    $migration = $this->migration($this->createStub(ContainerInterface::class));

    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('Unexpected FileData schema');
    $migration->up($schema);
  }

  /**
   * @param ContainerInterface $container
   *
   * @return Version20261129220000
   */
  private function migration(ContainerInterface $container): Version20261129220000
  {
    return new Version20261129220000(
      $this->createStub(EntityManager::class),
      $container,
      $this->createStub(IL10N::class),
    );
  }
}
