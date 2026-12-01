<?php
/**
 * CAFEVDB -- Orchestra Management App.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Command;

use OCA\CAFEVDB\Storage\Database\Factory;
use OCP\IL10N;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Reconcile the global debit-mandate storage. */
class DebitMandatesSynchronize extends Command
{
  use AuthenticatedCommandTrait;

  // phpcs:disable Squiz.Commenting.FunctionComment.Missing
  public function __construct(
    protected string $appName,
    protected IL10N $l,
    protected LoggerInterface $logger,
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
    $this->setName($this->appName . ':storage:debit-mandates:sync')
      ->setDescription('Reconcile the global debit-mandate storage');
  }

  /** {@inheritdoc} */
  protected function execute(InputInterface $input, OutputInterface $output): int
  {
    $result = $this->authenticate($input, $output);
    if ($result !== 0) {
      return $result;
    }
    $this->appContainer->get(Factory::class)->getDebitMandatesStorage()->synchronize();
    $output->writeln('Debit-mandate storage reconciled.');
    return self::SUCCESS;
  }
}
