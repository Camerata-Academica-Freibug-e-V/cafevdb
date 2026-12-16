<?php
/**
 * CAFEVDB -- Camerata Academica Freiburg e.V. DataBase.
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @copyright 2026 Claus-Justus Heine
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Unit\Command;

use OCP\Files\AlreadyExistsException;
use OCP\Files\Folder;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

use OCA\CAFEVDB\Command\ProjectFolders;
use OCA\CAFEVDB\Database\EntityManager;
use OCA\CAFEVDB\Service\ProjectService;
use OCA\CAFEVDB\Storage\UserStorage;

/** Project folder command tests. */
#[Attributes\CoversClass(ProjectFolders::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Command\AuthenticatedCommandTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Traits\EntityManagerTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Traits\AuthenticatedCommandTrait::class)]
class ProjectFoldersTest extends TestCase
{
  /** @return void */
  public function testBusinessContactSkeletonRejectsAnExistingFile(): void
  {
    $user = $this->createStub(IUser::class);
    $user->method('getLastLogin')->willReturn(123);
    $users = $this->createStub(IUserManager::class);
    $users->method('get')->willReturn($user);
    $session = $this->createStub(IUserSession::class);
    $session->method('login')->willReturn(true);

    $projects = $this->createStub(ProjectService::class);
    $projects->method('getProjectSkeletonPaths')->willReturn([
      ProjectService::FOLDER_TYPE_PROJECT => 'templates/project',
      ProjectService::FOLDER_TYPE_BUSINESS_CONTACTS => 'templates/project/BusinessContacts',
    ]);
    $storage = $this->createMock(UserStorage::class);
    $folder = $this->createStub(Folder::class);
    $storage->expects(self::exactly(2))
      ->method('ensureFolder')
      ->willReturnCallback(function (string $path, bool $preserveFiles) use ($folder): Folder {
        if ($path === 'templates/project') {
          self::assertFalse($preserveFiles);
          return $folder;
        }
        self::assertSame('templates/project/BusinessContacts', $path);
        self::assertTrue($preserveFiles);
        throw new AlreadyExistsException('A file occupies the business-contact skeleton path.');
      });
    $container = $this->createStub(ContainerInterface::class);
    $container->method('get')->willReturnMap([
      [EntityManager::class, $this->createStub(EntityManager::class)],
      [ProjectService::class, $projects],
      [UserStorage::class, $storage],
    ]);
    $l = $this->createStub(IL10N::class);
    $l->method('t')->willReturnCallback(
      static function(string $message, ...$parameters): string {
        if ($parameters === []) {
          return $message;
        }
        return vsprintf($message, $parameters);
      },
    );
    $command = new ProjectFolders(
      $this->createStub(IAppConfig::class),
      $container,
      $this->createStub(IGroupManager::class),
      $l,
      $users,
      $session,
      'cafevdb',
    );
    (new Application())->add($command);
    $tester = new CommandTester($command);
    $tester->setInputs(['operator', 'password']);

    self::assertSame(1, $tester->execute(['--all' => true]));
    self::assertStringContainsString(
      'A file occupies the business-contact skeleton path.',
      $tester->getDisplay(),
    );
  }
}
