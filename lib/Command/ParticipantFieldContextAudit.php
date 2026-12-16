<?php
/**
 * CAFEVDB -- Orchestra Management App.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Command;

use InvalidArgumentException;
use RuntimeException;
use OCP\IL10N;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Files\File;
use OCP\Files\Folder;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use OCA\CAFEVDB\Common;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipantFieldDataType as FieldDataType;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipantFieldMultiplicity as FieldMultiplicity;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipationContext as ParticipationContext;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities;
use OCA\CAFEVDB\Database\EntityManager;
use OCA\CAFEVDB\Service\ParticipantFieldContextAudit as AuditService;
use OCA\CAFEVDB\Service\ProjectParticipantFieldsService;
use OCA\CAFEVDB\Service\ProjectService;
use OCA\CAFEVDB\Storage\UserStorage;

/** Audit or migrate business-contact folder and cloud-field context data. */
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
      ->setDescription('Check or migrate project business-contact folders and cloud-field contexts.')
      ->addOption('migrate', null, InputOption::VALUE_NONE, 'Apply the migration after a clean preflight.')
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
      $projects = $projectService->fetchAll();
      $conflicts = $this->findFieldConflicts($projects, $audit);
      $migration = $this->prepareMigration($projects, $projectService);
      array_push($conflicts, ...$migration['conflicts']);
    } finally {
      $this->enableFilter(EntityManager::SOFT_DELETEABLE_FILTER, $state);
    }

    if ($input->getOption('json')) {
      $output->writeln(json_encode([
        'scope' => 'cloud-field-data-and-participant-folder-collisions',
        'migration_requested' => (bool)$input->getOption('migrate'),
        'conflicts' => $conflicts,
      ], JSON_THROW_ON_ERROR));
    } elseif (empty($conflicts)) {
      $output->writeln('Migration preflight found no cloud-field or participant-folder conflicts.');
    } else {
      foreach ($conflicts as $conflict) {
        if (isset($conflict['path'])) {
          $output->writeln(sprintf('Folder conflict at %s: %s', $conflict['path'], $conflict['reason']));
        } else {
          $output->writeln(sprintf(
            'Project %s, field %s, musician %s: %s',
            $conflict['project_id'] ?? '?',
            $conflict['field_id'] ?? '?',
            $conflict['musician_id'] ?? '?',
            $conflict['reason'],
          ));
        }
      }
    }

    if (!empty($conflicts)) {
      return self::FAILURE;
    }
    if (!$input->getOption('migrate')) {
      return self::SUCCESS;
    }

    $entityManager = $this->appContainer->get(EntityManager::class);
    if ($entityManager->isTransactionActive()) {
      throw new RuntimeException('Cannot migrate business contacts inside an existing transaction.');
    }
    $actions = clone $this->appContainer->get(Common\UndoableRunQueue::class);
    $entityManager->beginTransaction();
    try {
      foreach ($migration['folder_moves'] as [$source, $destination]) {
        $actions->register(new Common\UndoableBusinessContactMigration($source, $destination, true));
      }
      foreach ($migration['folder_creates'] as $folder) {
        $actions->register(new Common\UndoableBusinessContactMigration(null, $folder));
      }
      foreach ($migration['data_moves'] as $move) {
        $actions->register($move);
      }
      $actions->executeActions();
      foreach ($migration['fields_to_narrow'] as $field) {
        $field->setParticipationContext(ParticipationContext::PARTICIPANTS);
      }
      $entityManager->flush();
      $entityManager->commit();
    } catch (\Throwable $exception) {
      if (!$entityManager->isTransactionActive()) {
        throw new RuntimeException('Migration failed after the database transaction ended; inspect its state and backups.', 0, $exception);
      }
      $rollbackError = null;
      try {
        $entityManager->rollback();
      } catch (\Throwable $rollbackException) {
        $rollbackError = $rollbackException->getMessage();
      }
      if ($actions->active()) {
        $actions->executeUndo();
        foreach ($actions->getUndoExceptions() as $undoException) {
          $rollbackError = ($rollbackError === null ? '' : $rollbackError . '; ') . $undoException->getMessage();
        }
      }
      if ($rollbackError !== null) {
        throw new RuntimeException('Migration rollback failed: ' . $rollbackError, 0, $exception);
      }
      throw $exception;
    }
    if (!$input->getOption('json')) {
      $output->writeln('Business-contact folder and field-context migration completed.');
    }
    return self::SUCCESS;
  }

  /**
   * @param iterable $projects
   * @param AuditService $audit
   *
   * @return array
   */
  private function findFieldConflicts(iterable $projects, AuditService $audit):array
  {
    $conflicts = [];
    foreach ($projects as $project) {
      array_push($conflicts, ...$audit->findConflicts($project->getParticipantFields()));
    }
    return $conflicts;
  }

  /**
   * Preflight folder moves and paths for participant-side cloud-field data.
   *
   * @param iterable $projects
   * @param ProjectService $projectService
   *
   * @return array
   */
  private function prepareMigration(iterable $projects, ProjectService $projectService):array
  {
    /** @var UserStorage $storage */
    $storage = $this->appContainer->get(UserStorage::class);
    /** @var ProjectParticipantFieldsService $fieldsService */
    $fieldsService = $this->appContainer->get(ProjectParticipantFieldsService::class);
    $result = [
      'conflicts' => [],
      'folder_moves' => [],
      'folder_creates' => [],
      'data_moves' => [],
      'fields_to_narrow' => [],
    ];
    $plannedDataMoves = [];
    $conflictedDataMoveSources = [];

    foreach ($projects as $project) {
      /** @var Entities\ProjectParticipantField $field */
      foreach ($project->getParticipantFields() as $field) {
        if ($field->getParticipationContext() === ParticipationContext::UNRESTRICTED
            && in_array($field->getDataType(), [FieldDataType::CLOUD_FILE, FieldDataType::CLOUD_FOLDER], true)) {
          $result['fields_to_narrow'][$field->getId()] = $field;
        }
      }
      /** @var Entities\ProjectParticipant $participant */
      foreach ($project->getParticipants() as $participant) {
        if (!$participant->hasParticipationContext(ParticipationContext::ASSOCIATES)) {
          array_push(
            $result['conflicts'],
            ...$this->findMissingRegularParticipantCloudData(
              $project,
              $participant,
              $projectService,
              $fieldsService,
              $storage,
            ),
          );
          continue;
        }
        $musician = $participant->getMusician();
        $slug = $musician->getUserIdSlug();
        if (empty($slug)) {
          $result['conflicts'][] = [
            'path' => '?',
            'reason' => 'missing_user_id_slug',
          ];
          continue;
        }
        $sourceFolder = null;
        $businessFolder = null;
        try {
          $sourceFolder = $projectService->getParticipantFolder($project, $musician, ParticipationContext::PARTICIPANTS);
          $businessFolder = $projectService->getParticipantFolder($project, $musician, ParticipationContext::ASSOCIATES);
          $projectService->assertBusinessContactOrganizationNoCollision(
            $project,
            $musician,
            $musician->getOrganization(),
          );
        } catch (InvalidArgumentException|RuntimeException $exception) {
          $result['conflicts'][] = [
            'path' => $businessFolder ?? $sourceFolder ?? '?',
            'reason' => $exception->getMessage(),
          ];
          continue;
        }

        $parentConflict = $this->nonFolderParent($storage, $businessFolder);
        if ($parentConflict !== null) {
          $result['conflicts'][] = [
            'path' => $parentConflict,
            'reason' => 'destination_parent_is_not_a_folder',
          ];
          continue;
        }
        $sourceNodeExists = $storage->get($sourceFolder) !== null;
        $sourceExists = $storage->getFolder($sourceFolder) !== null;
        $destinationNode = $storage->get($businessFolder);
        if ($destinationNode !== null && !$destinationNode instanceof Folder) {
          $result['conflicts'][] = [
            'path' => $businessFolder,
            'reason' => 'destination_path_is_not_a_folder',
          ];
          continue;
        }
        $destinationExists = $destinationNode instanceof Folder;
        if ($sourceNodeExists && !$sourceExists) {
          $result['conflicts'][] = [
            'path' => $sourceFolder,
            'reason' => 'participant_path_is_not_a_folder',
          ];
          continue;
        }
        if ($sourceExists) {
          $participantFieldNames = [];
          $associateFieldNames = [];
          /** @var Entities\ProjectParticipantField $field */
          foreach ($project->getParticipantFields() as $field) {
            $dataType = $field->getDataType();
            if (!in_array($dataType, [FieldDataType::CLOUD_FOLDER, FieldDataType::CLOUD_FILE], true)) {
              continue;
            }
            $fieldNames = [];
            if ($dataType === FieldDataType::CLOUD_FILE && $field->getMultiplicity() === FieldMultiplicity::SIMPLE) {
              foreach ($field->getFieldData() as $datum) {
                $fileName = $datum->getOptionValue();
                if ($datum->getProjectParticipant() === $participant && $fileName !== null && $fileName !== '') {
                  $fieldNames[$fileName] = true;
                }
              }
            } else {
              $fieldName = $fieldsService->getFileSystemFieldName($field);
              if ($this->isRepresentableCloudFieldName($fieldName)) {
                $fieldNames[$fieldName] = true;
              }
            }
            if ($field->getParticipationContext() === ParticipationContext::ASSOCIATES) {
              $associateFieldNames += $fieldNames;
            } elseif (in_array(
              $field->getParticipationContext(),
              [ParticipationContext::UNRESTRICTED, ParticipationContext::PARTICIPANTS],
              true,
            )) {
              $participantFieldNames += $fieldNames;
            }
          }
          foreach (array_keys(array_intersect_key($participantFieldNames, $associateFieldNames)) as $fieldName) {
            $result['conflicts'][] = [
              'path' => $sourceFolder . UserStorage::PATH_SEP . $fieldName,
              'reason' => 'participant_and_associate_fields_share_cloud_path',
            ];
          }
        }
        if ($sourceExists && $destinationExists) {
          $result['conflicts'][] = [
            'path' => $businessFolder,
            'reason' => 'destination_folder_already_exists',
          ];
          continue;
        }
        if (!$sourceExists && !$sourceNodeExists && $destinationExists
            && $participant->hasParticipationContext(ParticipationContext::PARTICIPANTS)
            && $participant->hasParticipationContext(ParticipationContext::ASSOCIATES)) {
          if ($this->isVerifiedCompletedDualRoleMigration(
            $project,
            $participant,
            $fieldsService,
            $storage,
            $businessFolder,
          )) {
            continue;
          }
          $result['conflicts'][] = [
            'path' => $businessFolder,
            'reason' => 'participant_field_data_at_business_destination',
          ];
          continue;
        }
        if ($sourceExists) {
          $result['folder_moves'][] = [$sourceFolder, $businessFolder];
          if ($participant->hasParticipationContext(ParticipationContext::PARTICIPANTS)) {
            $result['folder_creates'][] = $sourceFolder;
          }
        }

        $dataMoveCount = count($result['data_moves']);
        /** @var Entities\ProjectParticipantField $field */
        foreach ($project->getParticipantFields() as $field) {
          if (!in_array($field->getParticipationContext(), [ParticipationContext::UNRESTRICTED, ParticipationContext::PARTICIPANTS], true)
              || !in_array($field->getDataType(), [FieldDataType::CLOUD_FILE, FieldDataType::CLOUD_FOLDER], true)) {
            continue;
          }
          $fieldName = $fieldsService->getFileSystemFieldName($field);
          if (!$this->isRepresentableCloudFieldName($fieldName)) {
            $result['conflicts'][] = [
              'path' => $sourceFolder,
              'reason' => 'unrepresentable_cloud_field_name',
            ];
            continue;
          }
          if ($field->getDataType() === FieldDataType::CLOUD_FOLDER
              || $field->getMultiplicity() !== FieldMultiplicity::SIMPLE) {
            $path = $sourceFolder . UserStorage::PATH_SEP . $fieldName;
            $businessPath = $businessFolder . UserStorage::PATH_SEP . $fieldName;
            if (!$sourceExists && $destinationExists && $storage->get($businessPath) !== null) {
              $result['conflicts'][] = [
                'path' => $businessPath,
                'reason' => 'participant_field_data_at_business_destination',
              ];
              continue;
            }
            if ($storage->getFolder($path) !== null) {
              if ($field->getDataType() === FieldDataType::CLOUD_FILE) {
                $this->checkRecordedCloudFileChildren(
                  $result,
                  $plannedDataMoves,
                  $conflictedDataMoveSources,
                  $participant,
                  $field,
                  $storage,
                  $path,
                  $businessPath,
                  !$sourceExists,
                );
                if ($sourceExists
                    && in_array($field->getParticipationContext(), [ParticipationContext::UNRESTRICTED, ParticipationContext::PARTICIPANTS], true)) {
                  $this->planDataMove(
                    $result,
                    $plannedDataMoves,
                    $conflictedDataMoveSources,
                    $businessPath,
                    $path,
                  );
                }
              } elseif (!$sourceExists) {
                $this->planDataMove(
                  $result,
                  $plannedDataMoves,
                  $conflictedDataMoveSources,
                  $path,
                  $businessPath,
                );
              } elseif (in_array(
                $field->getParticipationContext(),
                [ParticipationContext::UNRESTRICTED, ParticipationContext::PARTICIPANTS],
                true,
              )) {
                $this->planDataMove(
                  $result,
                  $plannedDataMoves,
                  $conflictedDataMoveSources,
                  $businessPath,
                  $path,
                );
              }
            } elseif ($this->participantHasFieldData($participant, $field)) {
              $result['conflicts'][] = [
                'path' => $path,
                'reason' => 'recorded_field_folder_is_missing',
              ];
            }
            continue;
          }

          foreach ($field->getFieldData() as $datum) {
            $fileName = $datum->getOptionValue();
            if ($datum->getProjectParticipant() !== $participant || $fileName === null || $fileName === '') {
              continue;
            }
            $path = $sourceFolder . UserStorage::PATH_SEP . $fileName;
            $node = $storage->get($path);
            if (!$node instanceof File) {
              $result['conflicts'][] = [
                'path' => $path,
                'reason' => $node === null
                  ? 'recorded_field_file_is_missing'
                  : 'recorded_field_path_is_not_a_file',
              ];
              continue;
            }
            if (!$sourceExists) {
              $this->planDataMove(
                $result,
                $plannedDataMoves,
                $conflictedDataMoveSources,
                $path,
                $businessFolder . UserStorage::PATH_SEP . $fileName,
              );
            } elseif ($field->getParticipationContext() === ParticipationContext::UNRESTRICTED
                || $field->getParticipationContext() === ParticipationContext::PARTICIPANTS) {
              $this->planDataMove(
                $result,
                $plannedDataMoves,
                $conflictedDataMoveSources,
                $businessFolder . UserStorage::PATH_SEP . $fileName,
                $path,
              );
            }
          }
        }
        if ($sourceExists && !$participant->hasParticipationContext(ParticipationContext::PARTICIPANTS)
            && count($result['data_moves']) > $dataMoveCount) {
          $result['folder_creates'][] = $sourceFolder;
        }
      }
    }

    return $result;
  }

  /**
   * @param Entities\Project $project
   * @param Entities\ProjectParticipant $participant
   * @param ProjectService $projectService
   * @param ProjectParticipantFieldsService $fieldsService
   * @param UserStorage $storage
   *
   * @return array
   */
  private function findMissingRegularParticipantCloudData(
    Entities\Project $project,
    Entities\ProjectParticipant $participant,
    ProjectService $projectService,
    ProjectParticipantFieldsService $fieldsService,
    UserStorage $storage,
  ): array {
    $fields = [];
    foreach ($project->getParticipantFields() as $field) {
      if ($field->getParticipationContext() !== ParticipationContext::UNRESTRICTED
          || !in_array($field->getDataType(), [FieldDataType::CLOUD_FILE, FieldDataType::CLOUD_FOLDER], true)
          || !$this->participantHasFieldData($participant, $field)) {
        continue;
      }
      $fields[] = $field;
    }
    if ($fields === []) {
      return [];
    }

    $musician = $participant->getMusician();
    try {
      $participantFolder = $projectService->getParticipantFolder(
        $project,
        $musician,
        ParticipationContext::PARTICIPANTS,
      );
    } catch (InvalidArgumentException|RuntimeException $exception) {
      return [[
        'path' => '?',
        'reason' => $exception->getMessage(),
      ]];
    }

    $conflicts = [];
    foreach ($fields as $field) {
      $fieldName = $fieldsService->getFileSystemFieldName($field);
      if (!$this->isRepresentableCloudFieldName($fieldName)) {
        $conflicts[] = [
          'path' => $participantFolder,
          'reason' => 'unrepresentable_cloud_field_name',
        ];
        continue;
      }
      if ($field->getDataType() === FieldDataType::CLOUD_FOLDER
          || $field->getMultiplicity() !== FieldMultiplicity::SIMPLE) {
        $path = $participantFolder . UserStorage::PATH_SEP . $fieldName;
        if ($storage->getFolder($path) === null) {
          $conflicts[] = [
            'path' => $path,
            'reason' => 'recorded_field_folder_is_missing',
          ];
        } elseif ($field->getDataType() === FieldDataType::CLOUD_FILE) {
          foreach ($field->getFieldData() as $datum) {
            $fileName = $datum->getOptionValue();
            if ($datum->getProjectParticipant() !== $participant || $fileName === null || $fileName === '') {
              continue;
            }
            $childPath = $path . UserStorage::PATH_SEP . $fileName;
            $node = $storage->get($childPath);
            if (!$node instanceof File) {
              $conflicts[] = [
                'path' => $childPath,
                'reason' => $node === null
                  ? 'recorded_field_file_is_missing'
                  : 'recorded_field_path_is_not_a_file',
              ];
            }
          }
        }
        continue;
      }

      foreach ($field->getFieldData() as $datum) {
        $fileName = $datum->getOptionValue();
        if ($datum->getProjectParticipant() !== $participant || $fileName === null || $fileName === '') {
          continue;
        }
        $path = $participantFolder . UserStorage::PATH_SEP . $fileName;
        $node = $storage->get($path);
        if (!$node instanceof File) {
          $conflicts[] = [
            'path' => $path,
            'reason' => $node === null
              ? 'recorded_field_file_is_missing'
              : 'recorded_field_path_is_not_a_file',
          ];
        }
      }
    }
    return $conflicts;
  }

  /**
   * @param array $result
   * @param array $plannedDataMoves
   * @param array $conflictedDataMoveSources
   * @param Entities\ProjectParticipant $participant
   * @param Entities\ProjectParticipantField $field
   * @param UserStorage $storage
   * @param string $sourceFolder
   * @param string $destinationFolder
   * @param bool $planMoves
   *
   * @return void
   */
  private function checkRecordedCloudFileChildren(
    array &$result,
    array &$plannedDataMoves,
    array &$conflictedDataMoveSources,
    Entities\ProjectParticipant $participant,
    Entities\ProjectParticipantField $field,
    UserStorage $storage,
    string $sourceFolder,
    string $destinationFolder,
    bool $planMoves = true,
  ): void {
    foreach ($field->getFieldData() as $datum) {
      $fileName = $datum->getOptionValue();
      if ($datum->getProjectParticipant() !== $participant || $fileName === null || $fileName === '') {
        continue;
      }
      $source = $sourceFolder . UserStorage::PATH_SEP . $fileName;
      $node = $storage->get($source);
      if (!$node instanceof File) {
        $result['conflicts'][] = [
          'path' => $source,
          'reason' => $node === null
            ? 'recorded_field_file_is_missing'
            : 'recorded_field_path_is_not_a_file',
        ];
        continue;
      }
      if ($planMoves) {
        $this->planDataMove(
          $result,
          $plannedDataMoves,
          $conflictedDataMoveSources,
          $source,
          $destinationFolder . UserStorage::PATH_SEP . $fileName,
        );
      }
    }
  }

  /**
   * @param UserStorage $storage
   * @param string $path
   *
   * @return ?string
   */
  private function nonFolderParent(UserStorage $storage, string $path): ?string
  {
    $components = explode(UserStorage::PATH_SEP, trim($path, UserStorage::PATH_SEP));
    array_pop($components);
    $parent = '';
    foreach ($components as $component) {
      $parent = ltrim($parent . UserStorage::PATH_SEP . $component, UserStorage::PATH_SEP);
      $node = $storage->get($parent);
      if ($node === null) {
        break;
      }
      if (!$node instanceof Folder) {
        return $parent;
      }
    }
    return null;
  }

  /**
   * Plan a field-data move once per physical source path.
   *
   * @param array $result
   * @param array $plannedDataMoves
   * @param array $conflictedDataMoveSources
   * @param string $source
   * @param string $destination
   *
   * @return void
   */
  private function planDataMove(
    array &$result,
    array &$plannedDataMoves,
    array &$conflictedDataMoveSources,
    string $source,
    string $destination,
  ): void {
    if (array_key_exists($source, $plannedDataMoves)) {
      if ($plannedDataMoves[$source] !== $destination && !isset($conflictedDataMoveSources[$source])) {
        $result['conflicts'][] = [
          'path' => $source,
          'reason' => 'field_data_path_has_multiple_destinations',
        ];
        $conflictedDataMoveSources[$source] = true;
      }
      return;
    }

    $plannedDataMoves[$source] = $destination;
    $result['data_moves'][] = new Common\UndoableBusinessContactMigration(
      $source,
      $destination,
    );
  }

  /**
   * @param ?string $name
   *
   * @return bool
   */
  private function isRepresentableCloudFieldName(?string $name): bool
  {
    return $name !== null
      && $name !== ''
      && $name !== '.'
      && $name !== '..'
      && basename($name) === $name
      && !str_contains($name, '\\');
  }

  /**
   * @param Entities\Project $project
   * @param Entities\ProjectParticipant $participant
   * @param ProjectParticipantFieldsService $fieldsService
   * @param UserStorage $storage
   * @param string $businessFolder
   *
   * @return bool
   */
  private function isVerifiedCompletedDualRoleMigration(
    Entities\Project $project,
    Entities\ProjectParticipant $participant,
    ProjectParticipantFieldsService $fieldsService,
    UserStorage $storage,
    string $businessFolder,
  ): bool {
    $verified = false;
    foreach ($project->getParticipantFields() as $field) {
      if (!in_array($field->getDataType(), [FieldDataType::CLOUD_FILE, FieldDataType::CLOUD_FOLDER], true)) {
        continue;
      }
      $fieldName = $fieldsService->getFileSystemFieldName($field);
      if (!$this->isRepresentableCloudFieldName($fieldName)) {
        continue;
      }
      if ($field->getDataType() === FieldDataType::CLOUD_FOLDER
          || $field->getMultiplicity() !== FieldMultiplicity::SIMPLE) {
        $path = $businessFolder . UserStorage::PATH_SEP . $fieldName;
        $hasParticipantData = false;
        foreach ($field->getFieldData() as $datum) {
          if ($datum->getProjectParticipant() === $participant) {
            $hasParticipantData = true;
            break;
          }
        }
        if (!$hasParticipantData) {
          continue;
        }
        if ($storage->getFolder($path) === null) {
          return false;
        }
        $verified = true;
        continue;
      }
      foreach ($field->getFieldData() as $datum) {
        if ($datum->getProjectParticipant() !== $participant) {
          continue;
        }
        $fileName = $datum->getOptionValue();
        if ($fileName === null || $fileName === '') {
          continue;
        }
        $path = $businessFolder . UserStorage::PATH_SEP . $fileName;
        if (!$storage->get($path) instanceof File) {
          return false;
        }
        $verified = true;
      }
    }
    return $verified;
  }

  /**
   * @param Entities\ProjectParticipant $participant
   * @param Entities\ProjectParticipantField $field
   *
   * @return bool
   */
  private function participantHasFieldData(
    Entities\ProjectParticipant $participant,
    Entities\ProjectParticipantField $field,
  ):bool {
    foreach ($field->getFieldData() as $datum) {
      if ($datum->getProjectParticipant() === $participant) {
        return true;
      }
    }
    return false;
  }
}
