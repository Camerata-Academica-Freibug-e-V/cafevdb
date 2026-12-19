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

namespace OCA\CAFEVDB\Migration;

use RuntimeException;
use Throwable;

use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface as ILogger;

use OCA\CAFEVDB\Service\ConfigService;
use OCA\CAFEVDB\Settings\ConfigConstants;

/**
 * Replace the separate post-box and out-box folder settings by a single
 * post-box folder setting with "incoming" and "outgoing" sub-folders. The
 * physical sub-folder names are persisted: either the ones of the legacy
 * settings or the default names translated to the orchestra locale.
 *
 * The configuration values are encrypted, so the step can only do its work if
 * the app encryption key is available (or encryption is disabled). Otherwise
 * it leaves the settings untouched and tries again on the next run.
 */
class ConfigurePoBoxFolder implements IRepairStep
{
  use \OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Traits\LoggerTrait;

  // phpcs:disable Squiz.Commenting.FunctionComment.Missing
  public function __construct(
    protected string $appName,
    protected ILogger $logger,
    protected ConfigService $configService,
  ) {
  }
  // phpcs:enable

  /** {@inheritdoc} */
  public function getName()
  {
    return 'Configure the post-box folder of ' . $this->appName . ' from the legacy post-box and out-box settings';
  }

  /** {@inheritdoc} */
  public function run(IOutput $output)
  {
    $config = $this->configService;
    try {
      if (!empty($config->getConfigValue(ConfigConstants::PO_BOX_FOLDER))) {
        return;
      }

      $legacy = [
        ConfigConstants::PO_BOX_INCOMING_FOLDER => trim((string)$config->getConfigValue(ConfigConstants::POSTBOX_FOLDER), '/'),
        ConfigConstants::PO_BOX_OUTGOING_FOLDER => trim((string)$config->getConfigValue(ConfigConstants::OUTBOX_FOLDER), '/'),
      ];
      $legacyFolders = array_filter($legacy);
      if (empty($legacyFolders)) {
        return;
      }

      $values = [ ConfigConstants::PO_BOX_FOLDER => self::commonFirstComponent($legacyFolders) ];
      foreach ($legacy as $key => $folder) {
        $values[$key] = self::subFolderName($folder) ?? $this->defaultSubFolderName($key);
      }
      foreach ($values as $key => $value) {
        if (!$config->setConfigValue($key, $value)) {
          throw new RuntimeException('Unable to store the config value "' . $key . '", is the app encryption key available?');
        }
      }
    } catch (Throwable $t) {
      $this->logException($t);
      $output->warning(
        'Post-box folder not configured, the legacy settings are kept and the step is repeated on the next run: '
        . $t->getMessage()
      );
    }
  }

  /**
   * @param string $key
   *
   * @return string The default sub-folder name translated to the orchestra locale.
   */
  private function defaultSubFolderName(string $key):string
  {
    $l = $this->configService->getAppL10n();
    if ($key === ConfigConstants::PO_BOX_INCOMING_FOLDER) {
      // TRANSLATORS: This is the name of the sub-folder of the PO-Box folder
      // TRANSLATORS: (orchestra/post-box/) which receives public uploads,
      // TRANSLATORS: i.e. incoming data.
      return $l->t('incoming');
    }
    // TRANSLATORS: This is the name of the sub-folder of the PO-Box folder
    // TRANSLATORS: (orchestra/post-box/) which holds data provided to others,
    // TRANSLATORS: i.e. outgoing data.
    return $l->t('outgoing');
  }

  /**
   * @param string $folder Legacy folder path relative to the shared folder.
   *
   * @return null|string The name of the sub-folder below the first path
   * component, or null if there is none or it is not a simple folder name.
   */
  public static function subFolderName(string $folder):?string
  {
    $parts = explode('/', trim($folder, '/'), 2);
    if (empty($parts[1]) || str_contains($parts[1], '/')) {
      return null;
    }
    return $parts[1];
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
        . ' and adjust the settings before running this repair step.'
      );
    }
    return reset($firstComponents);
  }
}
