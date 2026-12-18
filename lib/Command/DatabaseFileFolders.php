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

namespace OCA\CAFEVDB\Command;

use Throwable;

use OCP\IL10N;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface as ILogger;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use OCA\CAFEVDB\Maintenance\ParticipantFieldNameAudit;
use OCA\CAFEVDB\PageRenderer\DatabaseTables;
use OCA\CAFEVDB\Service\ConfigService;
use OCA\CAFEVDB\Service\ProjectParticipantFieldsService;

/**
 * Report folders in the per-participant database storages which are named
 * after a stale translation of a database-file field name. Field names are
 * no longer translatable, hence the expected folder name is the untranslated
 * field name.
 */
class DatabaseFileFolders extends Command
{
  use AuthenticatedCommandTrait;

  // phpcs:disable Squiz.Commenting.FunctionComment.Missing
  public function __construct(
    protected string $appName,
    protected IL10N $l,
    protected ILogger $logger,
    protected IUserManager $userManager,
    protected IUserSession $userSession,
    protected ContainerInterface $appContainer,
  ) {
    parent::__construct();
  }
  // phpcs:enable

  /** {@inheritdoc} */
  protected function configure()
  {
    $this
      ->setName($this->appName . ':projects:db-file-folders')
      ->setDescription(
        'Audit of database-file field folders and files which are out of sync with the field names because '
        . 'they are named after a stale translation of the field name. '
        . 'With --repair the field names are set to the stale names, keeping the existing folders and files.'
      )
      ->addOption('repair', null, InputOption::VALUE_NONE, 'Set the field name to the stale translation, keeping the existing folders and files.')
      ->addOption('locale', null, InputOption::VALUE_REQUIRED, 'Locale of the translation to use for --repair, defaults to the orchestra locale.')
      ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only show what --repair would do.');
  }

  /** {@inheritdoc} */
  protected function execute(InputInterface $input, OutputInterface $output): int
  {
    $result = $this->authenticate($input, $output);
    if ($result != 0) {
      return $result;
    }

    $connection = $this->entityManager->getConnection();
    $stale = ParticipantFieldNameAudit::findStaleDatabaseFileFolders($connection);
    $files = ParticipantFieldNameAudit::findStaleDatabaseFileNames($connection);

    if (empty($stale) && empty($files)) {
      $output->writeln('<info>' . $this->l->t('No folders or files named after stale field-name translations found.') . '</info>');
      return 0;
    }

    if (!empty($stale)) {
      $output->writeln('<error>' . $this->l->t('Folders named after stale translations of the field name:') . '</error>');
      (new Table($output))
        ->setHeaders(['Project', 'Field id', 'Field name', 'Locale', 'Stale folder name', 'Dir-entry ids', 'Folder with current name exists'])
        ->setRows(array_map(fn($row) => array_values($row), $stale))
        ->render();
      $output->writeln($this->l->t(
        'The folders should be named like the field name. Use --repair to set the field name to the stale name instead, or merge manually if a folder with the current name already exists.'
      ));
    }
    if (!empty($files)) {
      $output->writeln('<error>' . $this->l->t('Files of single-value fields named after stale translations of the field name:') . '</error>');
      (new Table($output))
        ->setHeaders(['Project', 'Field id', 'Field name', 'Locale', 'Dir-entry id', 'Stale file name', 'Expected file name'])
        ->setRows(array_map(fn($row) => array_values(array_diff_key($row, ['stale_base' => true])), $files))
        ->render();
    }

    if (!$input->getOption('repair')) {
      return 1;
    }

    $locale = $input->getOption('locale')
      ?: explode('.', $this->appContainer->get(ConfigService::class)->getAppLocale(), 2)[0];
    $dryRun = (bool)$input->getOption('dry-run');
    $output->writeln($this->l->t('Repairing with locale "%s"%s.', [ $locale, $dryRun ? ' (dry run)' : '' ]));

    $fieldsService = $this->appContainer->get(ProjectParticipantFieldsService::class);
    $failures = 0;
    $done = [];
    foreach (array_merge($stale, $files) as $row) {
      if ($row['locale'] !== $locale) {
        continue;
      }
      $newName = $row['stale_base'] ?? $row['stale'];
      $fieldId = (int)$row['field_id'];
      $label = sprintf('project "%s", field "%s" (id %d)', $row['project'], $row['field'], $fieldId);
      if (isset($done[$fieldId])) {
        continue;
      }
      if (($row['current_exists'] ?? 'no') === 'yes') {
        $output->writeln('<error>' . sprintf('%s: a folder with the current name exists too, merge manually.', $label) . '</error>');
        $failures++;
        continue;
      }
      try {
        $normalized = $fieldsService->normalizeFileSystemName($newName);
      } catch (Throwable $t) {
        $normalized = null;
      }
      if ($normalized !== $newName) {
        $output->writeln('<error>' . sprintf('%s: "%s" is not a normalized file-system name, rename manually.', $label, $newName) . '</error>');
        $failures++;
        continue;
      }
      $taken = $connection->fetchOne(
        'SELECT COUNT(*) FROM ' . DatabaseTables::PROJECT_PARTICIPANT_FIELDS_TABLE
        . ' WHERE project_id = (SELECT project_id FROM ' . DatabaseTables::PROJECT_PARTICIPANT_FIELDS_TABLE . ' WHERE id = ?)'
        . ' AND id <> ? AND name COLLATE utf8mb4_bin = ? COLLATE utf8mb4_bin',
        [ $fieldId, $fieldId, $newName ],
      );
      if ((int)$taken > 0) {
        $output->writeln('<error>' . sprintf('%s: another field of the project is already named "%s".', $label, $newName) . '</error>');
        $failures++;
        continue;
      }
      $output->writeln(sprintf('%s: rename field to "%s".', $label, $newName));
      if (!$dryRun) {
        $connection->executeStatement(
          'UPDATE ' . DatabaseTables::PROJECT_PARTICIPANT_FIELDS_TABLE . ' SET name = ? WHERE id = ?',
          [ $newName, $fieldId ],
        );
      }
      $done[$fieldId] = true;
    }

    return $failures > 0 ? 1 : 0;
  }
}
