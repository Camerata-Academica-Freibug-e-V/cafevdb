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

namespace OCA\CAFEVDB\Tests\Unit\Service;

use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;

use OCA\CAFEVDB\Common\Util;
use OCA\CAFEVDB\Service\EmailTemplateDefaultsService;

/** Test the announcement template names derived from bulk-transaction slugs. */
#[Attributes\CoversClass(EmailTemplateDefaultsService::class)]
#[Attributes\CoversMethod(EmailTemplateDefaultsService::class, 'announcementTemplateName')]
#[Attributes\UsesClass(Util::class)]
#[Attributes\UsesTrait(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Traits\CamelCaseToDashesTrait::class)]
class EmailTemplateDefaultsServiceTest extends TestCase
{
  /**
   * The transaction type must not be repeated in the template name.
   *
   * @param string $slug
   *
   * @param string $expected
   *
   * @return void
   */
  #[Attributes\DataProvider('slugProvider')]
  public function testAnnouncementTemplateName(string $slug, string $expected): void
  {
    $name = EmailTemplateDefaultsService::announcementTemplateName($slug);
    $this->assertSame($expected, Util::dashesToCamelCase(Util::normalizeSpaces($name), true, '_- '));
  }

  /** @return array<string, array{0: string, 1: string}> */
  public static function slugProvider(): array
  {
    return [
      'debit note with field' => [ 'debit-note-Fees', 'DebitNoteFeesAnnouncement' ],
      'generic debit note' => [ 'debit-note', 'DebitNoteAnnouncement' ],
      'bank transfer' => [ 'bank-transfer', 'BankTransferAnnouncement' ],
    ];
  }
}
