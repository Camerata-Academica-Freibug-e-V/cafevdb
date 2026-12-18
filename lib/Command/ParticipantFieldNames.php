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
 * Report project participant fields with duplicate names and field options
 * with duplicate labels. Both are used as file-system names and must be
 * unique, see the unique indices on the respective tables.
 */
class ParticipantFieldNames extends Command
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
      ->setName($this->appName . ':projects:field-names')
      ->setDescription(
        'Audit participant field names and field option labels for duplicates and invalid file-system names. '
        . 'Duplicates (case-sensitive) must be renamed before the unique indices can be created. '
        . 'Soft-deleted entries are included, as they take part in the unique indices.'
      )
      ->addOption(
        'check-storage',
        null,
        InputOption::VALUE_NONE,
        'Report for each participant which of the old, legacy and new folder names of the affected '
        . 'fields exist in the cloud storage. Nothing is changed.'
      )
      ->addOption(
        'fix',
        null,
        InputOption::VALUE_NONE,
        'Rename database-file fields to their translation in the app-locale and rename the existing '
        . 'folders and files carrying legacy names (e.g. "files" -> "Files"), '
        . 'together with the field names and option labels, to the normalized file-system names.'
      )
      ->addOption('locale', null, InputOption::VALUE_REQUIRED, 'Locale of the field-name translations to use, defaults to the orchestra locale.')
      ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Together with --fix only show the renames, do not apply any of them.');
  }

  /**
   * @param int $fieldId
   *
   * @param string $name
   *
   * @return bool Whether another field of the same project already has the given name.
   */
  private function fieldNameTaken(int $fieldId, string $name): bool
  {
    $qb = $this->entityManager->getConnection()->createQueryBuilder();
    $projectId = $this->entityManager->getConnection()->createQueryBuilder();
    $projectId
      ->select('project_id')
      ->from(DatabaseTables::PROJECT_PARTICIPANT_FIELDS_TABLE)
      ->where($projectId->expr()->eq('id', $qb->createNamedParameter($fieldId)));
    $count = $qb
      ->select('COUNT(*)')
      ->from(DatabaseTables::PROJECT_PARTICIPANT_FIELDS_TABLE)
      ->where('project_id = (' . $projectId->getSQL() . ')')
      ->andWhere($qb->expr()->neq('id', $qb->createNamedParameter($fieldId)))
      ->andWhere('name COLLATE utf8mb4_bin = ' . $qb->createNamedParameter($name) . ' COLLATE utf8mb4_bin')
      ->executeQuery()
      ->fetchOne();
    return (int)$count > 0;
  }

  /** {@inheritdoc} */
  protected function execute(InputInterface $input, OutputInterface $output): int
  {
    $result = $this->authenticate($input, $output);
    if ($result != 0) {
      return $result;
    }

    $connection = $this->entityManager->getConnection();
    $participantFieldsService = $this->appContainer->get(ProjectParticipantFieldsService::class);

    $locale = $input->getOption('locale')
      ?: explode('.', $this->appContainer->get(ConfigService::class)->getAppLocale(), 2)[0];
    // Translations whose normalized name is already installed, e.g. by the
    // migration, need no further action.
    $translated = array_values(array_filter(
      ParticipantFieldNameAudit::findTranslatedDatabaseFileNames($connection, $locale),
      function(array $row) use ($participantFieldsService): bool {
        try {
          return $participantFieldsService->normalizeFileSystemName($row['translation']) !== $row['field'];
        } catch (Throwable $t) {
          return true;
        }
      },
    ));
    if (!empty($translated)) {
      $dryRun = (bool)$input->getOption('dry-run');
      $fix = (bool)$input->getOption('fix');
      $output->writeln('<comment>' . $this->l->t('Pending renames of database-file fields to their translation in the locale "%s":', $locale) . '</comment>');
      $failures = 0;
      $planned = [];
      $rows = [];
      foreach ($translated as $row) {
        $fieldId = (int)$row['field_id'];
        $newName = $row['translation'];
        $status = $fix ? ($dryRun ? 'dry run' : 'renamed') : 'pending';
        try {
          $normalized = $participantFieldsService->normalizeFileSystemName($newName);
        } catch (Throwable $t) {
          $normalized = null;
        }
        if ($normalized !== $newName) {
          $status = 'not a normalized file-system name, rename manually';
        } elseif (isset($planned[$row['project']][$newName]) || $this->fieldNameTaken($fieldId, $newName)) {
          $status = 'name already in use in the project';
        } else {
          $planned[$row['project']][$newName] = true;
          if ($fix && !$dryRun) {
            // go through the ORM in order to synchronize the stored documents
            try {
              $participantFieldsService->renameFileSystemEntries([[
                'type' => 'field',
                'field_id' => $fieldId,
                'new' => $newName,
              ]]);
            } catch (Throwable $t) {
              $status = 'renaming failed: ' . $t->getMessage();
            }
          }
        }
        if (!in_array($status, [ 'pending', 'dry run', 'renamed' ])) {
          $failures++;
        }
        $rows[] = [ $row['project'], $fieldId, $row['field'], $newName, $status ];
      }
      (new Table($output))
        ->setHeaders(['Project', 'Field id', 'Field name', 'Translated name', 'Status'])
        ->setRows($rows)
        ->render();
      if (!$fix) {
        $output->writeln($this->l->t('Use the option "--fix" to rename the fields to their translated names.'));
      } elseif ($failures > 0) {
        return 1;
      }
    }

    $fields = ParticipantFieldNameAudit::findDuplicateFields($connection);
    $options = ParticipantFieldNameAudit::findDuplicateOptions($connection);

    $audit = fn() => ParticipantFieldNameAudit::findFileSystemNameChanges(
      $connection,
      fn(string $name) => $participantFieldsService->normalizeFileSystemName($name),
      fn(string $name) => $participantFieldsService->legacyFileSystemName($name),
      ParticipantFieldNameAudit::translationMap(
        ParticipantFieldNameAudit::findTranslatedDatabaseFileNames($connection, $locale),
      ),
    );
    $changes = $audit();

    if ($input->getOption('check-storage')) {
      $entries = array_merge($changes['legacy'], array_filter(
        $changes['renames'],
        fn($row) => empty(array_filter($changes['legacy'], fn($legacy) => $legacy['type'] === $row['type'] && $legacy['field_id'] === $row['field_id'] && $legacy['key'] === $row['key'])),
      ));
      $report = $participantFieldsService->checkFileSystemStorage($entries);
      $output->writeln('<comment>' . $this->l->t('Existing folders in the cloud storage:') . '</comment>');
      (new Table($output))
        ->setHeaders(['Project', 'Field', 'Participant', 'Existing names'])
        ->setRows(array_map(
          fn($row) => [ $row['project'], $row['field'], $row['participant'], empty($row['existing']) ? '-' : implode(', ', $row['existing']) ],
          $report,
        ))
        ->render();
    }

    if ($input->getOption('fix') && !$input->getOption('dry-run') && !empty($changes['legacy'])) {
      $output->writeln('<comment>' . $this->l->t('Renaming existing folders and files to the normalized names:') . '</comment>');
      (new Table($output))
        ->setHeaders(['Type', 'Project', 'Field', 'Old name', 'New name'])
        ->setRows(array_map(
          fn($row) => [ $row['type'], $row['project'], $row['field'], $row['old'], $row['new'] ],
          $changes['legacy'],
        ))
        ->render();
      try {
        $count = $participantFieldsService->renameFileSystemEntries($changes['legacy']);
        $output->writeln('<info>' . $this->l->t('Renamed %d entries.', $count) . '</info>');
      } catch (\Throwable $t) {
        $output->writeln('<error>' . $this->l->t('Renaming failed: %s', $t->getMessage()) . '</error>');
        if ($output->isVerbose()) {
          for ($e = $t; $e !== null; $e = $e->getPrevious()) {
            $output->writeln(get_class($e) . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString());
          }
        }
        return 1;
      }
      $changes = $audit();
    }

    if (!empty($changes['renames'])) {
      $output->writeln('<comment>' . $this->l->t('The migration will rename these file-system related names:') . '</comment>');
      (new Table($output))
        ->setHeaders(['Type', 'Project', 'Field', 'Old name', 'New name'])
        ->setRows(array_map(
          fn($row) => [ $row['type'], $row['project'], $row['field'], $row['old'], $row['new'] ],
          $changes['renames'],
        ))
        ->render();
    }
    if (!empty($changes['problems'])) {
      $output->writeln('<error>' . $this->l->t('Invalid or colliding file-system names:') . '</error>');
      foreach ($changes['problems'] as $problem) {
        $output->writeln('  ' . $problem);
      }
    }

    if (empty($fields) && empty($options) && empty($changes['problems'])) {
      $output->writeln('<info>' . $this->l->t('No duplicate or invalid field names or option labels found.') . '</info>');
      return 0;
    }

    if (!empty($fields)) {
      $output->writeln('<error>' . $this->l->t('Duplicate field names:') . '</error>');
      (new Table($output))
        ->setHeaders(['Project', 'Field name', 'Field ids', 'Soft-deleted'])
        ->setRows(array_map(fn($row) => array_values($row), $fields))
        ->render();
    }
    if (!empty($options)) {
      $output->writeln('<error>' . $this->l->t('Duplicate option labels:') . '</error>');
      (new Table($output))
        ->setHeaders(['Project', 'Field', 'Option label', 'Option keys', 'Soft-deleted'])
        ->setRows(array_map(fn($row) => array_values($row), $options))
        ->render();
    }
    $output->writeln($this->l->t('Please rename the entries above, then run the database migration again. Use the option "--fix" to rename the existing folders and files of legacy names automatically.'));

    return 1;
  }
}
