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

use OCP\IL10N;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface as ILogger;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use OCA\CAFEVDB\Maintenance\ParticipantFieldNameAudit;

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
        'Read-only audit of database-file field folders and files which are out of sync with the field names because '
        . 'they are named after a stale translation of the field name.'
      );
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
        'The folders should be named like the field name. Rename them, or merge them manually if a folder with the current name already exists.'
      ));
    }
    if (!empty($files)) {
      $output->writeln('<error>' . $this->l->t('Files of single-value fields named after stale translations of the field name:') . '</error>');
      (new Table($output))
        ->setHeaders(['Project', 'Field id', 'Field name', 'Locale', 'Dir-entry id', 'Stale file name', 'Expected file name'])
        ->setRows(array_map(fn($row) => array_values($row), $files))
        ->render();
    }

    return 1;
  }
}
