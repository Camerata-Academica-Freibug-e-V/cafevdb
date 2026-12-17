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
        'Audit participant field names and field option labels for duplicates. '
        . 'Duplicates (case-sensitive) must be renamed before the unique indices can be created. '
        . 'Soft-deleted entries are included, as they take part in the unique indices.'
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

    $fields = ParticipantFieldNameAudit::findDuplicateFields($connection);
    $options = ParticipantFieldNameAudit::findDuplicateOptions($connection);

    if (empty($fields) && empty($options)) {
      $output->writeln('<info>' . $this->l->t('No duplicate field names or option labels found.') . '</info>');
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
    $output->writeln($this->l->t('Please rename the entries above, then run the database migration again.'));

    return 1;
  }
}
