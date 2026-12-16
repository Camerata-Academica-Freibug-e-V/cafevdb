<?php
/**
 * CAFEVDB -- Orchestra Management App.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Unit\Common;

use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use LogicException;
use OCP\Lock\ILockingProvider;

use OCA\CAFEVDB\Common\BusinessContactFolderLock;
use OCA\CAFEVDB\Service\ConfigService;
use OCA\CAFEVDB\Settings\ConfigConstants;

/** Test serialization of business-contact folder mutations. */
#[Attributes\CoversClass(BusinessContactFolderLock::class)]
final class BusinessContactFolderLockTest extends TestCase
{
  /** @return void */
  public function testContactPathCreationSharesTheExclusiveRootLock(): void
  {
    $config = $this->createStub(ConfigService::class);
    $config->method('getConfigValue')->willReturnCallback(static fn(string $key, mixed $default = null): mixed => match ($key) {
      ConfigConstants::SHARED_FOLDER => 'Shared',
      ConfigConstants::PROJECTS_FOLDER => 'Projects',
      ConfigConstants::PROJECT_BUSINESS_CONTACTS_FOLDER => $default,
      default => null,
    });
    $locking = $this->createMock(ILockingProvider::class);
    $locking->expects($this->once())
      ->method('acquireLock')
      ->with('cafevdb:business-contact-folder-root', ILockingProvider::LOCK_EXCLUSIVE);
    $locking->expects($this->once())
      ->method('releaseLock')
      ->with('cafevdb:business-contact-folder-root', ILockingProvider::LOCK_EXCLUSIVE);
    $container = $this->createStub(ContainerInterface::class);
    $container->method('get')->willReturnCallback(
      static fn(string $id): object => match ($id) {
        ConfigService::class => $config,
        ILockingProvider::class => $locking,
        default => throw new LogicException('Unexpected service ' . $id),
      },
    );

    $executed = false;
    BusinessContactFolderLock::synchronizePathCreation(
      $container,
      '/Shared/Projects/2026/Example/BusinessContacts/acme/alice',
      static function() use (&$executed): void {
        $executed = true;
      },
    );

    self::assertTrue($executed);
  }

  /** @return void */
  public function testUnrelatedFolderCreationDoesNotAcquireContactRootLock(): void
  {
    $config = $this->createStub(ConfigService::class);
    $config->method('getConfigValue')->willReturnCallback(static fn(string $key, mixed $default = null): mixed => match ($key) {
      ConfigConstants::SHARED_FOLDER => 'Shared',
      ConfigConstants::PROJECTS_FOLDER => 'Projects',
      ConfigConstants::PROJECT_BUSINESS_CONTACTS_FOLDER => $default,
      default => null,
    });
    $locking = $this->createMock(ILockingProvider::class);
    $locking->expects($this->never())->method('acquireLock');
    $locking->expects($this->never())->method('releaseLock');
    $container = $this->createStub(ContainerInterface::class);
    $container->method('get')->willReturnCallback(
      static fn(string $id): object => match ($id) {
        ConfigService::class => $config,
        ILockingProvider::class => $locking,
        default => throw new LogicException('Unexpected service ' . $id),
      },
    );

    BusinessContactFolderLock::synchronizePathCreation(
      $container,
      'Shared/Projects/2026/Example/Participants/alice',
      static fn(): string => 'created',
    );
  }
}
