<?php
/**
 * CAFEVDB -- Orchestra Management App.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Unit\Listener;

use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumProjectTemporalType as ProjectType;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities\Project;
use OCA\CAFEVDB\Database\EntityManager;
use OCA\CAFEVDB\Listener\ProjectEntityListener;
use OCA\CAFEVDB\Service\ProjectService;
use OCA\CAFEVDB\Wrapped\Doctrine\ORM\EntityManagerInterface;
use OCA\CAFEVDB\Wrapped\Doctrine\ORM\Event\PrePersistEventArgs;
use OCA\CAFEVDB\Wrapped\Doctrine\ORM\Event\PreUpdateEventArgs;

/** Test project name validation at ORM lifecycle boundaries. */
#[Attributes\CoversClass(ProjectEntityListener::class)]
final class ProjectEntityListenerTest extends TestCase
{
  /**
   * @param string $operation
   * @param array $changes
   * @param bool $validate
   *
   * @return void
   */
  #[Attributes\DataProvider('projectChanges')]
  public function testValidatesNameOnInsertAndRelevantUpdates(string $operation, array $changes, bool $validate):void
  {
    $project = $this->createStub(Project::class);
    $project->method('getName')->willReturn('templates');
    $project->method('getType')->willReturn(ProjectType::PERMANENT);
    $service = $this->createMock(ProjectService::class);
    $service->expects($validate ? $this->once() : $this->never())
      ->method('assertAllowedProjectName')
      ->with('templates', ProjectType::PERMANENT);
    $container = $this->createStub(ContainerInterface::class);
    $container->method('get')->willReturn($service);
    $listener = new ProjectEntityListener(
      $this->createStub(LoggerInterface::class),
      $container,
      $this->createStub(EntityManager::class),
    );
    $manager = $this->createStub(EntityManagerInterface::class);
    if ($operation === 'insert') {
      $listener->prePersist($project, new PrePersistEventArgs($project, $manager));
    } else {
      $listener->preUpdate($project, new PreUpdateEventArgs($project, $manager, $changes));
    }
  }

  /** @return array */
  public static function projectChanges():array
  {
    return [
      'insert' => ['insert', [], true],
      'rename' => ['update', ['name' => ['Old', 'templates']], true],
      'change to permanent' => ['update', ['type' => [ProjectType::TEMPORARY, ProjectType::PERMANENT]], true],
      'unrelated update' => ['update', ['year' => [2025, 2026]], false],
    ];
  }
}
