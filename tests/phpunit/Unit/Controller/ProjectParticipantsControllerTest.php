<?php
/**
 * Orchestra member, musician and project management application.
 *
 * CAFEVDB -- Camerata Academica Freiburg e.V. DataBase.
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @copyright 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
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

use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

use OCP\IDateTimeFormatter;
use OCP\IRequest;

use OCA\CAFEVDB\Controller;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipantFieldDataType as FieldDataType;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipantFieldMultiplicity as FieldMultiplicity;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipationContext as ParticipationContext;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities;
use OCA\CAFEVDB\Database\EntityManager;
use OCA\CAFEVDB\Database\Legacy\PME\PHPMyEdit;
use OCA\CAFEVDB\Service\ProjectParticipantFieldsService;
use OCA\CAFEVDB\Service\ProjectService;
use OCA\CAFEVDB\Storage\Database\Factory as StorageFactory;
use OCA\CAFEVDB\Storage\UserStorage;
use OCA\CAFEVDB\Tests\MockProvider;
use OCA\CAFEVDB\Wrapped\Doctrine\ORM\EntityRepository;
use ReflectionProperty;
use RuntimeException;

/** Test aspects of the ProjectParticipantsController. */
#[Attributes\CoversClass(Controller\ProjectParticipantsController::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Common\Util::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\ConfigService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\L10N\L10NFactory::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Service\Registration::class)]
#[Attributes\UsesClass(ProjectService::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\AppInfo\AbstractApplication::class)]
class ProjectParticipantsControllerTest extends TestCase
{
  use TestRoutesAreDefinedTrait;
  use \OCA\CAFEVDB\Tests\Unit\Database\Doctrine\EnableDeprecationsTrait;

  private const CONTROLLER_CLASS = Controller\ProjectParticipantsController::class;
  private const EXPECTED_ROUTES = [
    'addmusicians',
    'validateinstrumentsselection',
    'files',
    'mailinglistsubscriptions',
  ];

  private MockProvider $mockProvider;

  private Controller\ProjectParticipantsController $controller;

  private array $postData = [];

  /** {@inheritdoc} */
  public function setup(): void
  {
    self::enableDeprecations();

    $this->mockProvider = $this->mockProvider ?? MockProvider::create($this);

    /** @var IRequest $request */
    $request = $this->createStub(IRequest::class);
    $request->method('getParam')->willReturnCallback(
      function(string $key, mixed $default = null) {
        return $this->postData[$key] ?? $default;
      },
    );

    // $appContainer = $this->mockProvider->getAppContainer();

    $this->controller = new Controller\ProjectParticipantsController(
      appName: $this->mockProvider->appName,
      request: $request,
      configService: $this->mockProvider->getConfigService(),
      entityManager: $this->createStub(EntityManager::class),
      participantFieldsService: $this->createStub(ProjectParticipantFieldsService::class),
      pme: $this->createStub(PHPMyEdit::class),
      projectService: $this->createStub(ProjectService::class),
      storageFactory: $this->createStub(StorageFactory::class),
    );
  }

  /** @return void */
  public function tearDown(): void
  {
    restore_error_handler();
  }

  /**
   * @param FieldDataType $type
   * @param bool $hasParticipantRole
   * @param ParticipationContext $expected
   *
   * @return void
   */
  #[Attributes\DataProvider('unrestrictedUploadContexts')]
  public function testUnrestrictedDatabaseUploadProvisionsActiveRole(
    FieldDataType $type,
    bool $hasParticipantRole,
    ParticipationContext $expected,
  ): void {
    $project = $this->createStub(Entities\Project::class);
    $project->method('getId')->willReturn(11);
    $musician = $this->createStub(Entities\Musician::class);
    $musician->method('getId')->willReturn(22);
    $participant = $this->createStub(Entities\ProjectParticipant::class);
    $participant->method('getProject')->willReturn($project);
    $participant->method('getMusician')->willReturn($musician);
    $participant->method('hasParticipationContext')->willReturn($hasParticipantRole);
    $field = $this->createStub(Entities\ProjectParticipantField::class);
    $field->method('getDataType')->willReturn($type);
    $field->method('getParticipationContext')->willReturn(ParticipationContext::UNRESTRICTED);
    $field->method('getMultiplicity')->willReturn(FieldMultiplicity::SIMPLE);

    $participants = $this->createStub(EntityRepository::class);
    $participants->method('find')->willReturn($participant);
    $fields = $this->createStub(EntityRepository::class);
    $fields->method('find')->willReturn($field);
    $entityManager = $this->createStub(EntityManager::class);
    $entityManager->method('getRepository')->willReturnCallback(
      static fn(string $class) => $class === Entities\ProjectParticipant::class ? $participants : $fields,
    );
    $entityManager->method('find')->willReturn($participant);
    $projectService = $this->getMockBuilder(ProjectService::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['ensureParticipantFolder'])
      ->getMock();
    (new ReflectionProperty(ProjectService::class, 'entityManager'))->setValue($projectService, $entityManager);
    $projectService->expects(self::once())->method('ensureParticipantFolder')
      ->with($project, $musician, false, $expected)
      ->willThrowException(new RuntimeException('Provisioning reached'));
    $this->mockProvider->registerClassInstance(UserStorage::class, $this->createStub(UserStorage::class));
    $controller = new Controller\ProjectParticipantsController(
      appName: $this->mockProvider->appName,
      request: $this->createStub(IRequest::class),
      configService: $this->mockProvider->getConfigService(),
      entityManager: $entityManager,
      participantFieldsService: $this->createStub(ProjectParticipantFieldsService::class),
      pme: $this->createStub(PHPMyEdit::class),
      projectService: $projectService,
      storageFactory: $this->createStub(StorageFactory::class),
    );

    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('Provisioning reached');
    $controller->files(
      operation: Controller\ProjectParticipantsController::FILE_ACTION_UPLOAD,
      musicianId: 22,
      projectId: 11,
      fieldId: null,
      optionKey: null,
      subDir: null,
      fileName: null,
      data: json_encode(['fieldId' => 33, 'optionKey' => 'option']),
      files: json_encode([['name' => 'document.pdf', 'size' => 0, 'error' => UPLOAD_ERR_OK]]),
    );
  }

  /** @return array */
  public static function unrestrictedUploadContexts(): array
  {
    return [
      'associate DB file' => [FieldDataType::DB_FILE, false, ParticipationContext::ASSOCIATES],
      'participant DB file' => [FieldDataType::DB_FILE, true, ParticipationContext::PARTICIPANTS],
      'associate receivable' => [FieldDataType::RECEIVABLES, false, ParticipationContext::ASSOCIATES],
      'associate liability' => [FieldDataType::LIABILITIES, false, ParticipationContext::ASSOCIATES],
    ];
  }
}
