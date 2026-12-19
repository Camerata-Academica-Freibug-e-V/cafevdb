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
use OCA\CAFEVDB\Constants;
use OCA\CAFEVDB\Service\ConfigCheckService;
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
      fn(string $key) => trim((string)$config->getConfigValue($key), Constants::PATH_SEP),
      [ ConfigConstants::POSTBOX_FOLDER, ConfigConstants::OUTBOX_FOLDER ],
    ));
    if (empty($legacyFolders)) {
      return;
    }

    $poBoxFolder = self::commonFirstComponent($legacyFolders);
    $sharedFolder = trim((string)$config->getConfigValue(ConfigConstants::SHARED_FOLDER), Constants::PATH_SEP);
    $configCheck = $this->appContainer->get(ConfigCheckService::class);
    $poBoxPath = Constants::PATH_SEP . $sharedFolder . Constants::PATH_SEP . $poBoxFolder;

    // The sub-folders get their fixed names in the orchestra locale. Rename
    // existing legacy sub-folders of the same parent; shares are bound to
    // the folder node and thus survive the renaming.
    $subFolders = [
      ConfigConstants::PO_BOX_INCOMING_FOLDER => ConfigConstants::POSTBOX_FOLDER,
      ConfigConstants::PO_BOX_OUTGOING_FOLDER => ConfigConstants::OUTBOX_FOLDER,
    ];
    $subFolderNames = [];
    foreach ($subFolders as $key => $legacyKey) {
      $newName = $config->getPoBoxSubFolderDefaultName($key);
      $legacyName = self::subFolderName(trim((string)$config->getConfigValue($legacyKey), Constants::PATH_SEP));
      $subFolderNames[$key] = $newName;
      if ($legacyName === null || $legacyName === $newName) {
        continue;
      }
      if (!$configCheck->renameFolder(
        $poBoxPath . Constants::PATH_SEP . $legacyName,
        $poBoxPath . Constants::PATH_SEP . $newName,
      )) {
        // Do not lose track of the existing data.
        $this->write(
          'Unable to rename the legacy PO-Box sub-folder "' . $legacyName . '" to "' . $newName . '", keeping the old name.'
        );
        $subFolderNames[$key] = $legacyName;
      }
    }

    // Repair the share-link setting, it may contain a bogus value like "1".
    // The incoming folder keeps an existing write-only link share, otherwise
    // a new one is generated. Stale shares of the parent would expose the
    // outgoing folder.
    $configCheck->removeLinkShares($poBoxPath);
    $shareLink = $configCheck->checkLinkSharedFolder(
      $poBoxPath . Constants::PATH_SEP . $subFolderNames[ConfigConstants::PO_BOX_INCOMING_FOLDER]
    );
    if (empty($shareLink)) {
      throw new RuntimeException('Unable to find or create the link-share of the incoming PO-Box folder.');
    }

    $this->storeConfigValue($config, ConfigConstants::PO_BOX_FOLDER, $poBoxFolder);
    foreach ($subFolderNames as $key => $name) {
      $this->storeConfigValue($config, $key, $name);
    }
    $this->storeConfigValue($config, ConfigConstants::POSTBOX_SHARE_LINK, $shareLink);
  }

  /**
   * Store a config value and fail the migration if it could not be saved,
   * e.g. because no app encryption key is bound.
   *
   * @param ConfigService $config
   *
   * @param string $key
   *
   * @param string $value
   *
   * @return void
   *
   * @throws RuntimeException
   */
  private function storeConfigValue(ConfigService $config, string $key, string $value):void
  {
    if (!$config->setConfigValue($key, $value)) {
      throw new RuntimeException('Unable to store the config value "' . $key . '", is the app encryption key available?');
    }
  }

  /**
   * @param string $folder Legacy folder path relative to the shared folder.
   *
   * @return null|string The name of the sub-folder below the first path
   * component, or null if there is none.
   */
  public static function subFolderName(string $folder):?string
  {
    $parts = explode(Constants::PATH_SEP, trim($folder, Constants::PATH_SEP), 2);
    return empty($parts[1]) ? null : $parts[1];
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
      fn(string $folder) => explode(Constants::PATH_SEP, trim($folder, Constants::PATH_SEP), 2)[0],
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
