<?php
/**
 * Orchestra member, musician and project management application.
 *
 * CAFEVDB -- Camerata Academica Freiburg e.V. DataBase.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Unit\Listener;

use ReflectionClass;
use ReflectionProperty;

use OC\Files\FilenameValidator;
use OCP\Files\IFilenameValidator;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

use OCA\CAFEVDB\Database\Doctrine\ORM\Entities\DatabaseStorageDirEntry;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities\DatabaseStorageFile;
use OCA\CAFEVDB\Listener\DatabaseStorageFileEntityListener;
use OCA\CAFEVDB\Wrapped\Doctrine\ORM\EntityManagerInterface;
use OCA\CAFEVDB\Wrapped\Doctrine\ORM\Event\PrePersistEventArgs;
use OCA\CAFEVDB\Wrapped\Doctrine\ORM\Event\PreUpdateEventArgs;

/** Exercise upload names with Nextcloud's real filename sanitizer. */
#[Attributes\CoversClass(DatabaseStorageFileEntityListener::class)]
#[Attributes\UsesClass(DatabaseStorageDirEntry::class)]
#[Attributes\UsesClass(DatabaseStorageFile::class)]
class DatabaseStorageFileEntityListenerTest extends TestCase
{
  /**
   * @param string $name
   * @param string $expected
   *
   * @return void
   */
  #[Attributes\DataProvider('filenames')]
  public function testSanitizesNamesOnInsertAndUpdate(string $name, string $expected):void
  {
    $listener = $this->listener();
    $entry = (new DatabaseStorageFile)->setName($name);
    $manager = $this->createStub(EntityManagerInterface::class);
    $listener->prePersist($entry, new PrePersistEventArgs($entry, $manager));
    self::assertSame($expected, $entry->getName());

    $entry->setName($name);
    $changes = ['name' => ['old.txt', $name]];
    $event = new PreUpdateEventArgs($entry, $manager, $changes);
    $listener->preUpdate($entry, $event);
    self::assertSame($expected, $entry->getName());
  }

  /** @return iterable<string, array{string, string}> */
  public static function filenames():iterable
  {
    $upload = '256f1c6f5659d8c2d0776064dad8868c.ocTransferId989188916.part';
    yield 'hashed WebDAV upload' => [$upload, $upload];
    yield 'legacy WebDAV upload' => ['Readme.md.ocTransferId123.part', 'Readme.md.ocTransferId123.part'];
    yield 'upload still sanitizes forbidden characters' => ['a\\b.ocTransferId123.part', 'a_b.ocTransferId123.part'];
    yield 'ordinary part file' => ['document.part', 'document'];
    yield 'invalid transfer id' => ['document.ocTransferIdinvalid.part', 'document.ocTransferIdinvalid'];
    yield 'final README extension' => ['Readme.MD', 'Readme.md'];
  }

  /** @return DatabaseStorageFileEntityListener */
  private function listener():DatabaseStorageFileEntityListener
  {
    $config = $this->createStub(IConfig::class);
    $config->method('getSystemValue')->willReturnArgument(1);
    $l10n = $this->createStub(IL10N::class);
    $factory = $this->createStub(IFactory::class);
    $factory->method('get')->willReturn($l10n);
    $validator = new FilenameValidator(
      $factory,
      $this->createStub(IDBConnection::class),
      $config,
      $this->createStub(LoggerInterface::class),
    );
    $container = $this->createStub(ContainerInterface::class);
    $container->method('get')->willReturnMap([[IFilenameValidator::class, $validator]]);
    $listener = (new ReflectionClass(DatabaseStorageFileEntityListener::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(DatabaseStorageFileEntityListener::class, 'appContainer'))->setValue($listener, $container);
    (new ReflectionProperty(DatabaseStorageFileEntityListener::class, 'l'))->setValue($listener, $l10n);

    return $listener;
  }
}
