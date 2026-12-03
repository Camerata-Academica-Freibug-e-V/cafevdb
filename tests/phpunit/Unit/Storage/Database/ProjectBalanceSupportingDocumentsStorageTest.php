<?php
/**
 * Orchestra member, musician and project management application.
 *
 * CAFEVDB -- Camerata Academica Freiburg e.V. DataBase.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Unit\Storage\Database;

use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;

use OCA\CAFEVDB\Storage\Database\ProjectBalanceSupportingDocumentsStorage;

/** Test cleanup behavior for WebDAV temporary upload files. */
#[Attributes\CoversClass(ProjectBalanceSupportingDocumentsStorage::class)]
class ProjectBalanceSupportingDocumentsStorageTest extends TestCase
{
  /** @return void */
  public function testUnlinkIgnoresMissingWebDavTemporaryFile():void
  {
    $storage = new class([]) extends ProjectBalanceSupportingDocumentsStorage {
      public function __construct(array $params)
      {
      }

      /** {@inheritdoc} */
      public function is_dir(string $path): bool
      {
        return false;
      }

      /** {@inheritdoc} */
      public function fileFromFileName(string $name)
      {
        return null;
      }
    };

    self::assertTrue(
      $storage->unlink('256f1c6f5659d8c2d0776064dad8868c.ocTransferId989188916.part'),
    );
  }
}
