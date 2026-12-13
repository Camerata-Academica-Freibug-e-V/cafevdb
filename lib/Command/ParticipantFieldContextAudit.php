<?php
/**
 * CAFEVDB -- Orchestra Management App.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Command;

use OCP\IL10N;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use OCA\CAFEVDB\Database\EntityManager;
use OCA\CAFEVDB\Service\ParticipantFieldContextAudit as AuditService;
use OCA\CAFEVDB\Service\ProjectService;

/** Report cloud-field data incompatible with a participants-only context. */
class ParticipantFieldContextAudit extends Command
{
  use AuthenticatedCommandTrait;

  // phpcs:disable Squiz.Commenting.FunctionComment.Missing
  public function __construct(
    protected string $appName,
    protected IL10N $l,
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
    $this->setName($this->appName . ':projects:business-contacts:check-field-contexts')
      ->setDescription('Report conflicts when changing unrestricted cloud fields to participants-only.')
      ->addOption('json', null, InputOption::VALUE_NONE, 'Output conflict identifiers as JSON.');
  }

  /** {@inheritdoc} */
  protected function execute(InputInterface $input, OutputInterface $output): int
  {
    $authOutput = $input->getOption('json') && $output instanceof ConsoleOutputInterface
      ? $output->getErrorOutput() : $output;
    $result = $this->authenticate($input, $authOutput);
    if ($result !== 0) {
      return $result;
    }

    $state = $this->disableFilter(EntityManager::SOFT_DELETEABLE_FILTER);
    try {
      $projectService = $this->appContainer->get(ProjectService::class);
      $audit = $this->appContainer->get(AuditService::class);
      $conflicts = [];
      foreach ($projectService->fetchAll() as $project) {
        array_push($conflicts, ...$audit->findConflicts($project->getParticipantFields()));
      }
    } finally {
      $this->enableFilter(EntityManager::SOFT_DELETEABLE_FILTER, $state);
    }

    if ($input->getOption('json')) {
      $output->writeln(json_encode([
        'scope' => 'unrestricted-cloud-field-data-only',
        'conflicts' => $conflicts,
      ], JSON_THROW_ON_ERROR));
    } elseif (empty($conflicts)) {
      $output->writeln('No field-context conflicts found. Folder paths and other migration prerequisites were not checked.');
    } else {
      foreach ($conflicts as $conflict) {
        $output->writeln(sprintf(
          'Project %s, field %s, musician %s: %s',
          $conflict['project_id'] ?? '?',
          $conflict['field_id'] ?? '?',
          $conflict['musician_id'] ?? '?',
          $conflict['reason'],
        ));
      }
    }

    return empty($conflicts) ? self::SUCCESS : self::FAILURE;
  }
}
