<?php
/**
 * CAFEVDB -- Orchestra Management App.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Unit\Database\Doctrine\ORM\Entities;

use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipationContext as Context;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipationStatus as Status;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities\ProjectParticipant;
use OCA\CAFEVDB\Wrapped\Doctrine\Common\Collections\Collection;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;

/** Project views must recognize people with both roles. */
#[Attributes\CoversClass(ProjectParticipant::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Database\Doctrine\ORM\Traits\ArrayTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Database\Doctrine\ORM\Traits\TimestampableEntity::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Database\Doctrine\ORM\Traits\SoftDeleteableEntity::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Database\Doctrine\ORM\Traits\GetByUuidTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Database\Doctrine\ORM\Traits\FactoryTrait::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Traits\BackedEnumTrait::class)]
class ProjectParticipantContextTest extends TestCase
{
  /**
   * @return iterable
   */
  public static function roles(): iterable
  {
    yield 'participant' => [Status::REGULAR, false, true, true, false, Context::PARTICIPANTS];
    yield 'associate' => [Status::ASSOCIATED, false, false, false, true, Context::ASSOCIATES];
    yield 'regular contact with no musical instrument' => [Status::REGULAR, true, false, true, true, Context::UNRESTRICTED];
    yield 'both' => [Status::ASSOCIATED, true, true, true, true, Context::UNRESTRICTED];
  }

  /**
   * @param Status $status
   * @param bool $hasSpecialRole
   * @param bool $hasRealInstrument
   * @param bool $participant
   * @param bool $associate
   * @param Context $combined
   *
   * @return void
   */
  #[Attributes\DataProvider('roles')]
  public function testRoles(
    Status $status,
    bool $hasSpecialRole,
    bool $hasRealInstrument,
    bool $participant,
    bool $associate,
    Context $combined,
  ): void {
    $roles = $this->createStub(Collection::class);
    $roles->method('isEmpty')->willReturn(!$hasSpecialRole);
    $realInstruments = $this->createStub(Collection::class);
    $realInstruments->method('isEmpty')->willReturn(!$hasRealInstrument);
    $entity = $this->getMockBuilder(ProjectParticipant::class)
      ->onlyMethods(['getNonInstruments', 'getRealInstruments'])
      ->getMock();
    $entity->expects(self::atLeastOnce())->method('getNonInstruments')->willReturn($roles);
    $entity->expects(self::atLeastOnce())->method('getRealInstruments')->willReturn($realInstruments);
    $entity->setParticipationStatus($status);

    self::assertSame($participant, $entity->hasParticipationContext(Context::PARTICIPANTS));
    self::assertSame($associate, $entity->hasParticipationContext(Context::ASSOCIATES));
    self::assertTrue($entity->hasParticipationContext(Context::UNRESTRICTED));
    self::assertSame($combined, $entity->getParticipationContext());
    self::assertSame((int)$participant, $entity->usage(Context::ASSOCIATES));
    self::assertSame((int)$associate, $entity->usage(Context::PARTICIPANTS));
  }
}
