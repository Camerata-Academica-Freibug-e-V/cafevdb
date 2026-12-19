<?php
/**
 * Orchestra member, musician and project management application.
 *
 * CAFEVDB -- Camerata Academica Freiburg e.V. DataBase.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @copyright 2026 Claus-Justus Heine
 * @license AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\CAFEVDB\Maintenance\Migrations;

use RuntimeException;

use OCA\CAFEVDB\Database\Doctrine\Migrations\AbstractStructuralMigration;
use OCA\CAFEVDB\Service\ConfigService;
use OCA\CAFEVDB\Settings\ConfigConstants;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Schema\Schema;

/**
 * Replace the separate post-box and out-box folder settings by a single
 * post-box folder setting with fixed "incoming" and "outgoing" sub-folders.
 */
final class Version20261219140000 extends AbstractStructuralMigration
{
  /** {@inheritdoc} */
  public function getDescription(): string
  {
    return $this->l->t('Configure a single post-box folder from the former post-box and out-box folder settings.');
  }

  /** {@inheritdoc} */
  public function up(Schema $schema): void
  {
    // Only the app configuration is changed, see postUp().
  }

  /** {@inheritdoc} */
  public function postUp(Schema $schema): void
  {
    if ($this->dryRun) {
      return;
    }

    $config = $this->appContainer->get(ConfigService::class);
    if (!empty($config->getConfigValue(ConfigConstants::PO_BOX_FOLDER))) {
      return;
    }

    $legacyFolders = array_filter(array_map(
      fn(string $key) => trim((string)$config->getConfigValue($key), '/'),
      [ ConfigConstants::POSTBOX_FOLDER, ConfigConstants::OUTBOX_FOLDER ],
    ));
    if (empty($legacyFolders)) {
      return;
    }

    $poBoxFolder = self::commonFirstComponent($legacyFolders);
    $config->setConfigValue(ConfigConstants::PO_BOX_FOLDER, $poBoxFolder);
  }

  /** {@inheritdoc} */
  public function down(Schema $schema): void
  {
    // The legacy settings are kept, nothing to undo.
  }

  /**
   * @param array $folders Non-empty list of legacy folder paths.
   *
   * @return string The first path component shared by all given paths.
   *
   * @throws RuntimeException If the first components differ.
   */
  public static function commonFirstComponent(array $folders): string
  {
    $firstComponents = array_unique(array_map(
      fn(string $folder) => explode('/', trim($folder, '/'), 2)[0],
      $folders,
    ));
    if (count($firstComponents) !== 1) {
      throw new RuntimeException(
        'The post-box and out-box folders "' . implode('", "', $folders)
        . '" do not share their first path component, please move them below a common folder'
        . ' and adjust the settings before running this migration.'
      );
    }
    return reset($firstComponents);
  }
}
