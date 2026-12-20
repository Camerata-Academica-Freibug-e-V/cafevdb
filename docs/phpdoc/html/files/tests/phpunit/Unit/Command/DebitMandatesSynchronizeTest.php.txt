<?php
/**
 * CAFEVDB -- Orchestra Management App.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Unit\Command;

use OCA\CAFEVDB\Command\DebitMandatesSynchronize;
use OCA\CAFEVDB\Database\EntityManager;
use OCA\CAFEVDB\Storage\Database\DebitMandatesStorage;
use OCA\CAFEVDB\Storage\Database\Factory;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/** Test the administrative repair command. */
#[CoversClass(DebitMandatesSynchronize::class)]
#[UsesTrait(\OCA\CAFEVDB\Command\AuthenticatedCommandTrait::class)]
#[UsesTrait(\OCA\CAFEVDB\Traits\EntityManagerTrait::class)]
#[UsesTrait(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Traits\AuthenticatedCommandTrait::class)]
class DebitMandatesSynchronizeTest extends TestCase
{
  /** @return void */
  public function testAuthenticatedCommandRunsReconciliation(): void
  {
    $user = $this->createStub(IUser::class);
    $user->method('getLastLogin')->willReturn(123);
    $users = $this->createStub(IUserManager::class);
    $users->method('get')->willReturn($user);
    $session = $this->createStub(IUserSession::class);
    $session->method('login')->willReturn(true);
    $storage = $this->createMock(DebitMandatesStorage::class);
    $storage->expects(self::once())->method('synchronize');
    $factory = $this->createStub(Factory::class);
    $factory->method('getDebitMandatesStorage')->willReturn($storage);
    $container = $this->createStub(ContainerInterface::class);
    $container->method('get')->willReturnMap([
      [EntityManager::class, $this->createStub(EntityManager::class)],
      [Factory::class, $factory],
    ]);
    $command = new DebitMandatesSynchronize(
      'cafevdb',
      $this->createStub(IL10N::class),
      new NullLogger(),
      $users,
      $session,
      $container,
    );
    (new Application())->add($command);
    $tester = new CommandTester($command);
    $tester->setInputs(['operator', 'password']);
    self::assertSame(0, $tester->execute([]));
    self::assertStringContainsString('reconciled', $tester->getDisplay());
  }
}
