<?php
/**
 * Orchestra member, musician and project management application.
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Unit\Listener;

use OCP\Files\Events\Node\BeforeNodeCreatedEvent;
use OCP\Files\Events\Node\BeforeNodeRenamedEvent;
use OCP\Files\Events\Node\NodeCreatedEvent;
use OCP\Files\Events\Node\NodeRenamedEvent;
use OCP\Files\FileInfo;
use OCP\Files\Node;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionMethod;
use ReflectionProperty;

use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipantFieldDataType;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipationContext;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities\Musician;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities\ProjectParticipantField;
use OCA\CAFEVDB\Database\Doctrine\ORM\Repositories\ProjectParticipantFieldDataRepository;
use OCA\CAFEVDB\Database\Doctrine\ORM\Repositories\ProjectParticipantFieldsRepository;
use OCA\CAFEVDB\Listener\ParticipantFieldCloudFolderListener;
use OCA\CAFEVDB\Listener\ParticipantFieldNodeEventsTrait;
use OCA\CAFEVDB\Service\ConfigService;
use OCA\CAFEVDB\Service\ProjectService;
use OCA\Files_Trashbin\Events\BeforeNodeRestoredEvent;
use OCA\Files_Trashbin\Events\NodeRestoredEvent;

/** Tests filesystem event handling before participant-field lookup. */
#[CoversClass(ParticipantFieldCloudFolderListener::class)]
#[CoversTrait(ParticipantFieldNodeEventsTrait::class)]
#[UsesClass(ProjectService::class)]
#[UsesClass(\OCA\CAFEVDB\Storage\UserStorage::class)]
final class ParticipantFieldCloudFolderListenerTest extends TestCase
{
  /** @return void */
  public function testBusinessContactPathRequiresMatchingOrganization(): void
  {
    $organization = null;
    $musician = $this->createStub(Musician::class);
    $musician->method('getOrganization')->willReturnCallback(static function() use (&$organization): ?string {
      return $organization;
    });
    $listener = new ParticipantFieldCloudFolderListener($this->createStub(ContainerInterface::class));
    (new ReflectionProperty($listener, 'musicians'))->setValue($listener, ['alice.smith' => $musician]);
    $config = $this->createStub(ConfigService::class);
    $config->method('transliterate')->willReturnCallback(static fn(string $value): string => $value);
    (new ReflectionProperty($listener, 'configService'))->setValue($listener, $config);
    $lookup = new ReflectionMethod($listener, 'businessContactSlug');

    self::assertSame('alice.smith', $lookup->invoke($listener, ['_NoOrganization', 'alice.smith', 'Contracts']));
    self::assertNull($lookup->invoke($listener, ['noorganization', 'alice.smith', 'Contracts']));
    $organization = '';
    self::assertSame('alice.smith', $lookup->invoke($listener, ['_NoOrganization', 'alice.smith']));
    $organization = 'NoOrganization';
    self::assertSame('alice.smith', $lookup->invoke($listener, ['noorganization', 'alice.smith']));
    self::assertNull($lookup->invoke($listener, ['_NoOrganization', 'alice.smith']));
    $organization = '0';
    self::assertSame('alice.smith', $lookup->invoke($listener, ['0', 'alice.smith']));
    self::assertNull($lookup->invoke($listener, ['alice.smith']));
  }

  /** @return void */
  public function testConfiguredRootsAreNormalizedLikeStoredFolderComponents(): void
  {
    $normalize = new ReflectionMethod(ParticipantFieldCloudFolderListener::class, 'normalizeConfiguredFolderRoot');
    self::assertSame(
      'Participants',
      $normalize->invoke(null, '/Participants/'),
    );
    self::assertSame(
      'BusinessContacts',
      $normalize->invoke(null, 'BusinessContacts/'),
    );
  }

  /** @return void */
  public function testFieldLookupSeparatesParticipantAndBusinessRoots(): void
  {
    $field = $this->createStub(ProjectParticipantField::class);
    $field->method('getDataType')->willReturn(EnumParticipantFieldDataType::CLOUD_FOLDER);
    $field->method('getParticipationContext')->willReturn(EnumParticipationContext::PARTICIPANTS);
    $fields = $this->createStub(ProjectParticipantFieldsRepository::class);
    $fields->method('findOneBy')->willReturn($field);
    $data = $this->createStub(ProjectParticipantFieldDataRepository::class);
    $data->method('findOneBy')->willReturn(null);
    $listener = new ParticipantFieldCloudFolderListener($this->createStub(ContainerInterface::class));
    (new ReflectionProperty($listener, 'fieldsRepository'))->setValue($listener, $fields);
    (new ReflectionProperty($listener, 'fieldDataRepository'))->setValue($listener, $data);
    $lookup = new ReflectionMethod($listener, 'getField');
    $criterion = [
      'field.name' => 'Contracts',
      'project.year' => null,
      'project.type' => 'permanent',
      'project.name' => 'Example',
      'musician.userIdSlug' => 'person',
      'context' => EnumParticipationContext::PARTICIPANTS,
    ];
    self::assertSame($field, $lookup->invoke($listener, $criterion));
    $criterion['context'] = EnumParticipationContext::ASSOCIATES;
    self::assertNull($lookup->invoke($listener, $criterion));
  }

  /**
   * The target of a pre-rename event need not exist yet.
   *
   * @return void
   */
  public function testBeforeRenameUsesSourceType(): void
  {
    $source = $this->createMock(Node::class);
    $source->method('getPath')->willReturn('/alice/files/old');
    $source->expects($this->once())->method('getType')->willReturn(FileInfo::TYPE_FOLDER);
    $target = $this->createMock(Node::class);
    $target->method('getPath')->willReturn('/alice/files/new');
    $target->expects($this->never())->method('getType');

    $this->listenerWithoutUser()->handle(new BeforeNodeRenamedEvent($source, $target));
  }

  /**
   * The source of a post-rename event need not exist anymore.
   *
   * @return void
   */
  public function testAfterRenameUsesTargetType(): void
  {
    $source = $this->createMock(Node::class);
    $source->method('getPath')->willReturn('/alice/files/old');
    $source->expects($this->never())->method('getType');
    $target = $this->createMock(Node::class);
    $target->method('getPath')->willReturn('/alice/files/new');
    $target->expects($this->once())->method('getType')->willReturn(FileInfo::TYPE_FOLDER);

    $this->listenerWithoutUser()->handle(new NodeRenamedEvent($source, $target));
  }

  /**
   * Before a trash restore, only the trash item has metadata.
   *
   * @return void
   */
  public function testBeforeRestoreUsesTrashItemType(): void
  {
    $source = $this->createMock(Node::class);
    $source->expects($this->once())->method('getType')->willReturn(FileInfo::TYPE_FILE);
    $target = $this->createMock(Node::class);
    $target->expects($this->never())->method('getType');
    $run = true;

    $this->listenerWithoutUser()->handle(new BeforeNodeRestoredEvent($source, $target, $run));
  }

  /**
   * A restore synchronizes the destination without looking up the now-missing trash item.
   *
   * @return void
   */
  public function testAfterRestoreUsesRestoredNode(): void
  {
    $source = $this->createMock(Node::class);
    $source->expects($this->never())->method('getPath');
    $source->expects($this->never())->method('getType');
    $target = $this->createMock(Node::class);
    $target->expects($this->once())->method('getType')->willReturn(FileInfo::TYPE_FILE);

    $this->listenerWithoutUser()->handle(new NodeRestoredEvent($source, $target));
  }

  /**
   * Use only the trashbin event if a patched server also emits a rename event.
   *
   * @return void
   */
  public function testRestoreRenameDoesNotRunTwice(): void
  {
    $source = $this->createStub(Node::class);
    $source->method('getPath')->willReturn('/alice/files_trashbin/files/report.pdf.d123');
    $container = $this->createMock(ContainerInterface::class);
    $container->expects($this->never())->method('get');

    (new ParticipantFieldCloudFolderListener($container))->handle(
      new NodeRenamedEvent($source, $this->createStub(Node::class))
    );
  }

  /**
   * Files and folders are indistinguishable until the stock create event completes.
   *
   * @return void
   */
  public function testBeforeCreateDoesNotReadPlaceholderType(): void
  {
    $node = $this->createMock(Node::class);
    $node->expects($this->never())->method('getType');

    $this->listenerWithoutUser()->handle(new BeforeNodeCreatedEvent($node));
  }

  /**
   * A completed mkdir must not be handled as a file upload.
   *
   * @return void
   */
  public function testAfterCreateReadsActualNodeType(): void
  {
    $node = $this->createMock(Node::class);
    $node->method('getPath')->willReturn('/alice/files/new');
    $node->expects($this->once())->method('getType')->willReturn(FileInfo::TYPE_FOLDER);

    $this->listenerWithoutUser()->handle(new NodeCreatedEvent($node));
  }

  /**
   * Stop handling after extracting the node information.
   *
   * @return ParticipantFieldCloudFolderListener
   */
  private function listenerWithoutUser(): ParticipantFieldCloudFolderListener
  {
    $session = $this->createStub(IUserSession::class);
    $session->method('getUser')->willReturn(null);
    $container = $this->createMock(ContainerInterface::class);
    $container->expects($this->once())->method('get')->with(IUserSession::class)->willReturn($session);

    return new ParticipantFieldCloudFolderListener($container);
  }
}
