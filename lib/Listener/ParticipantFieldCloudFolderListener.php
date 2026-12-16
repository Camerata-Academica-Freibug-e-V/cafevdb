<?php
/**
 * Orchestra member, musician and project management application.
 *
 * CAFEVDB -- Camerata Academica Freiburg e.V. DataBase.
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @copyright 2021-2025 Claus-Justus Heine
 * @license AGPL-3.0-or-later
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

namespace OCA\CAFEVDB\Listener;

use InvalidArgumentException;
use Throwable;

use Psr\Container\ContainerInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files;
use OCP\Files\File;
use OCP\Files\FileInfo;
use OCP\Files\IRootFolder;
use OCP\HintException;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Log\LoggerInterface as ILogger;

use OCA\CAFEVDB\Common;
use OCA\CAFEVDB\Common\UndoableFileRemove;
use OCA\CAFEVDB\Common\UndoableFileRename;
use OCA\CAFEVDB\Constants;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipantFieldDataType as FieldDataType;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipantFieldMultiplicity as FieldMultiplicity;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipationContext as ParticipationContext;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumProjectTemporalType as ProjectType;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities;
use OCA\CAFEVDB\Database\Doctrine\ORM\Repositories;
use OCA\CAFEVDB\Database\EntityManager;
use OCA\CAFEVDB\Service\AuthorizationService;
use OCA\CAFEVDB\Service\ConfigService;
use OCA\CAFEVDB\Service\MusicianService;
use OCA\CAFEVDB\Service\ParticipantFieldUploadConflictService;
use OCA\CAFEVDB\Service\ProjectService;
use OCA\CAFEVDB\Settings\ConfigConstants;
use OCA\CAFEVDB\Storage\UserStorage;

/**
 * Listen to changes to the configured participant-field cloud-folder
 * directories and update the DB contents accordingly.
 *
 * Currently performed tasks:
 * - disallow removal of sub-directories tied to CLOUD_FOLDER fields
 * - disallow removal of sub-directories tied to CLOUD_FILE fields if a
 *   field-value (file) is set for the respective musician
 * - update of fiels-values when a file with the correct name is added or removed
 * - disallow tweaking the README.md which is taken from the field's tooltip
 */
class ParticipantFieldCloudFolderListener implements IEventListener
{
  use \OCA\CAFEVDB\Traits\ConfigTrait;
  use \OCA\CAFEVDB\Traits\EntityManagerTrait;
  use \OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Traits\UserRootFolderTrait;
  use ParticipantFieldNodeEventsTrait;

  private const NODE_PARTIAL_PATH = 'path';
  private const NODE_BASE_NAME = 'baseName';

  /** @var IUser */
  private $user;

  /**
   * @var string
   *
   * Must remain untyped.
   */
  protected $appName;

  /** @var Repositories\ProjectParticipantFieldsRepository */
  private $fieldsRepository;

  /** @var Repositories\ProjectParticipantFieldDataRepository */
  private $fieldDataRepository;

  /** @var Repositories\MusiciansRepository */
  private $musiciansRepository;

  /**
   * @var array<string, Entities\ProjectParticipantField>
   * Per request cache for the Before... and ... events
   */
  private $fields = [];

  /**
   * @var array<string, null|Entities\ProjectParticipantFieldDatum>
   * Per request cache for the Before... and ... events
   */
  private $fieldData = [];

  /**
   * @var array<int, array<string, Entities\ProjectParticipantFieldDataOption> >
   * Per request cache for field-options by file-name.
   */
  private $fieldOptionsByFileName = [];

  /**
   * @var array<string, Entities\Musician>
   * Cache of musicians by userid
   */
  private $musicians = [];

  // phpcs:disable Squiz.Commenting.FunctionComment.Missing
  public function __construct(
    protected ContainerInterface $appContainer,
  ) {
  }
  // phpcs:enable

  /** {@inheritdoc} */
  public function handle(Event $event):void
  {
    $change = $this->describeNodeEvent($event);
    if ($change === null) {
      return;
    }
    [$nodes, $checkOnly, $createdNode] = $change;
    $eventClass = get_class($event);

    if (!$this->initialize()) {
      return; // something went wrong
    }

    $userFolder = Constants::PATH_SEPARATOR . $this->getUserFolderPath($this->user->getUID());
    $sharedFolderPath = $this->getSharedFolderPath();
    $projectsPath = $this->getProjectsFolderPath();
    if (empty($sharedFolderPath) || empty($projectsPath)) {
      return;
    }

    // strip the user-folder and match with the projects path
    foreach ($nodes as $key => &$nodeInfo) {
      if ($nodeInfo[self::NODE_FULL_PATH] == $userFolder) {
        unset($nodes[$key]);
        continue;
      }
      $nodePath = self::matchPrefixDirectory($nodeInfo[self::NODE_FULL_PATH], $userFolder);
      if (self::matchPrefixDirectory($nodePath, $sharedFolderPath) === null) {
        unset($nodes[$key]);
        continue;
      }
      $postFixPath = self::matchPrefixDirectory($nodePath, $projectsPath);
      if ($postFixPath === null) {
        unset($nodes[$key]);
        continue;
      }
      $nodeInfo[self::NODE_FULL_PATH] = $nodePath;
      $nodeInfo[self::NODE_PARTIAL_PATH] = $postFixPath;
    }
    if (empty($nodes)) {
      return;
    }
    unset($nodeInfo); // break reference

    // Both role roots are handled here; business-contact paths include an
    // organization component between the root and musician slug.
    $participantsFolder = self::normalizeConfiguredFolderRoot(
      $this->getConfigValue(ConfigConstants::PROJECT_PARTICIPANTS_FOLDER),
    );
    $businessContactsFolder = self::normalizeConfiguredFolderRoot(
      $this->configService->getProjectBusinessContactsFolder(),
    );
    foreach ($nodes as $key => &$nodeInfo) {
      $parts = explode(Constants::PATH_SEP, trim($nodeInfo[self::NODE_PARTIAL_PATH], Constants::PATH_SEP));
      $folderIndex = self::findRoleFolderIndex(
        $parts,
        $participantsFolder,
        $businessContactsFolder,
        $this->appL10n()->t('templates'),
      );
      if ($folderIndex === null) {
        unset($nodes[$key]);
        continue;
      }
      $nodeInfo['pathParts'] = $parts;
      $nodeInfo['folderIndex'] = $folderIndex;
      $nodeInfo['folderType'] = $parts[$folderIndex];
    }
    unset($nodeInfo);
    if (empty($nodes)) {
      return;
    }

    $this->initializeDatabaseAccess();
    if (!$this->entityManager->connected()) {
      return;
    }
    if ($this->entityManager->isOwnTransactionActive() || Common\UndoableBusinessContactMigration::isMoving()) {
      return;
    }

    $criteria = [];
    $flatCriteria = [];
    foreach ($nodes as $key => &$nodeInfo) {
      $parts = $nodeInfo['pathParts'];
      $projectParts = array_slice($parts, 0, $nodeInfo['folderIndex']);
      $firstProjectPart = $projectParts[0] ?? '';
      if (ctype_digit($firstProjectPart) && (int)$firstProjectPart >= 1000 && (int)$firstProjectPart <= 9999) {
        $projectYear = (int)$firstProjectPart;
        $projectName = $projectParts[1] ?? '';
        $projectType = [ ProjectType::TEMPORARY, ProjectType::TEMPLATE ];
      } elseif (count($projectParts) > 1) {
        $projectYear = null;
        $projectName = end($projectParts);
        $projectType = ProjectType::TEMPLATE;
      } else {
        $projectYear = null;
        $projectName = $firstProjectPart;
        $projectType = ProjectType::PERMANENT;
      }

      $relative = array_slice($parts, $nodeInfo['folderIndex'] + 1);
      if ($nodeInfo['folderType'] === $businessContactsFolder) {
        $userIdSlug = $this->businessContactSlug($relative);
        if ($userIdSlug === null) {
          unset($nodes[$key]);
          continue;
        }
        $relative = array_slice($relative, 2);
      } else {
        $userIdSlug = $relative[0] ?? '';
        $relative = array_slice($relative, 1);
      }
      if ($userIdSlug === '') {
        unset($nodes[$key]);
        continue;
      }
      if (!self::isDirectCloudFieldChildPath($relative)) {
        unset($nodes[$key]);
        continue;
      }
      $fieldName = $relative[0] ?? null;
      $baseName = $relative[1] ?? null;
      if ($baseName === null && !empty($fieldName) && MusicianService::isSlugifiedFileName($fieldName, $userIdSlug)) {
        $baseName = $fieldName;
        $fieldName = MusicianService::unSlugifyFileName($fieldName, $userIdSlug, keepExtension: false);
      }

      $nodeInfo[self::NODE_BASE_NAME] = $baseName;

      $criteria[$key] = [
        'context' => $nodeInfo['folderType'] === $businessContactsFolder
          ? ParticipationContext::ASSOCIATES
          : ParticipationContext::PARTICIPANTS,
        'field.name' => $fieldName,
        'project.year' => $projectYear,
        'project.type' => $projectType,
        'project.name' => $projectName,
        'musician.userIdSlug' => $userIdSlug,
      ];
      $flatCriteria[$key] = $this->flattenCriterion($criteria[$key]);
    }
    unset($nodeInfo); // break reference
    if (empty($criteria)) {
      return;
    }

    $throw = null;
    $rollBack = false;
    if (!$checkOnly) {
      $this->entityManager->beginTransaction();
    }
    try {
      $softDeleteableState = $this->disableFilter(EntityManager::SOFT_DELETEABLE_FILTER);

      $key = self::ADD_KEY;
      if (isset($nodes[$key])) {
        $node = $nodes[$key];
        $baseName = $node[self::NODE_BASE_NAME];
        $criterion = $criteria[$key];
        $userIdSlug = $criterion['musician.userIdSlug'];
        /** @var Entities\ProjectParticipantField $field */
        $field = $this->getField($criterion);

        if (!empty($field)) { // can only do something if the field exists
          $fieldType = $field->getDataType();
          $fieldMultiplicity = $field->getMultiplicity();
          if ($checkOnly) {
            if ($baseName === null) {
              if ($node[self::NODE_TYPE] == Files\FileInfo::TYPE_FILE) {
                // disallow creating files with a conflicting name
                $message = $this->l->t('"%1$s" belongs to the participant-field "%2$s" and must be a folder, your are trying to create a file (%3$s).', [
                  $node[self::NODE_FULL_PATH],
                  $field->getName(),
                  $eventClass,
                ]);
                $hint = $message; // perhaps we want to change this ...
                // only HintException and \OC\ServerNotAvailableException can cancel the operation.
                throw new HintException($message, $hint);
              }
            } elseif ($baseName !== Constants::README_NAME) { // baseName given
              if ($fieldType == FieldDataType::CLOUD_FILE && $fieldMultiplicity != FieldMultiplicity::SIMPLE) {
                // check if the name matches one of the registered options
                if (null == $this->getOptionFromFileName($baseName, $userIdSlug, $field)) {
                  $message = $this->l->t('The current folder "%1$s" belongs to the participant-field "%2$s", but "%3$s" is not one of the registered allowed file-names.', [
                    dirname($node[self::NODE_FULL_PATH]),
                    $field->getName(),
                    $node[self::NODE_FULL_PATH],
                  ]);
                  $hint = $message;
                  throw new HintException($message, $hint);
                }
              }
            }
          }

          if (!$checkOnly && $baseName === null && $createdNode instanceof File) {
            $this->appContainer->get(ParticipantFieldUploadConflictService::class)->schedule($this->user->getUID(), $createdNode);
          }

          if (!$checkOnly && $baseName === null && $node[self::NODE_TYPE] === FileInfo::TYPE_FOLDER) {
            // created the README if the field has a tooltip
            $readMe = Common\Util::htmlToMarkDown($field->getTooltip());
            $path = $node[self::NODE_FULL_PATH] . Constants::PATH_SEP . Constants::README_NAME;
            $readMeGenerator = new Common\UndoableTextFileUpdate($path, $readMe, gracefully: true, mkdir: false);
            $readMeGenerator->initialize($this->appContainer);
            $readMeGenerator->do();
          }

          if (!$checkOnly && $baseName !== null && $baseName !== Constants::README_NAME) { // work only on the folder-contents, not the folder itself
            if ($fieldType == FieldDataType::CLOUD_FOLDER) {
              /** @var Entities\ProjectParticipantFieldDatum $fieldDatum */
              $fieldDatum = $this->getFieldDatum($criterion);
              if (empty($fieldDatum)) {
                $musician = $this->getMusician($criterion);
                $project = $field->getProject();
                $dataOption = $field->getDataOption();
                $fieldDatum = (new Entities\ProjectParticipantFieldDatum)
                  ->setProject($project)
                  ->setMusician($musician)
                  ->setField($field)
                  ->setDataOption($dataOption);
              }
              $files = json_decode($fieldDatum->getOptionValue(), true);
              $files[] = $baseName;
              sort($files);
              $fieldDatum->setOptionValue(json_encode($files));
              $fieldDatum->setDeleted(null);
              $this->persist($fieldDatum);
            } else { // CLOUD_FILE
              $musician = $this->getMusician($criterion);
              $folderName = dirname($node[self::NODE_FULL_PATH]);
              if ($fieldMultiplicity == FieldMultiplicity::SIMPLE) {
                $fieldData = $field->getMusicianFieldData($musician);
                $fieldOption = $field->getDataOption(); // only one

                $finalFileName = MusicianService::slugifyFileName($field->getName(), $userIdSlug);
                $finalBaseName = $finalFileName . '.' . pathinfo($baseName, PATHINFO_EXTENSION);
              } else {
                $fieldOption = $this->getOptionFromFileName($baseName, $userIdSlug, $field);
                $fieldData = $fieldOption->getMusicianFieldData($musician);

                $finalFileName = MusicianService::slugifyFileName($fieldOption->getLabel(), $userIdSlug);
                $finalBaseName = $finalFileName . '.' . pathinfo($baseName, PATHINFO_EXTENSION);
              }

              /** @var Entities\ProjectParticipantFieldDatum $fieldDatum */
              foreach ($fieldData as $fieldDatum) {
                // handle the case where just the extension changes
                $oldBaseName = $fieldDatum->getOptionValue();
                if ($oldBaseName !== $baseName) {
                  $this->entityManager->registerPreCommitAction(
                    new UndoableFileRemove($folderName . Constants::PATH_SEP . $oldBaseName, gracefully: true)
                  );
                }
              }
              if ($fieldData->count() !== 1) {
                foreach ($fieldData as $fieldDatum) {
                  $this->remove($fieldDatum, hard: true);
                }
                $project = $field->getProject();
                $fieldDatum = new Entities\ProjectParticipantFieldDatum;
                $fieldDatum->setField($field)
                  ->setDataOption($fieldOption)
                  ->setMusician($musician)
                  ->setProject($project);
                $field->getFieldData()->add($fieldDatum);
                $fieldOption->getFieldData()->set($musician->getId(), $fieldDatum);
                $project->getParticipantFieldsData()->add($fieldDatum);
                $musician->getProjectParticipantFieldsData()->set($fieldDatum->getOptionKey()->getBytes(), $fieldDatum);
              } else {
                $fieldDatum = $fieldData->first();
              }
              $fieldDatum->setOptionValue($finalBaseName);
              $fieldDatum->setDeleted(null);
              $this->persist($fieldDatum);
              if ($finalBaseName != $baseName) { // THIS CANNOT HAPPEN?
                $this->entityManager->registerPreCommitAction(
                  new UndoableFileRename(
                    $folderName . Constants::PATH_SEP . $baseName,
                    $folderName . Constants::PATH_SEP . $finalBaseName,
                    gracefully: true
                  )
                );
              }
            }
          }
        }
      }

      $key = self::DEL_KEY;
      if (isset($nodes[$key])) {
        $node = $nodes[$key];
        $baseName = $node[self::NODE_BASE_NAME];
        $criterion = $criteria[$key];
        /** @var Entities\ProjectParticipantField $field */
        $field = $this->getField($criterion);
        if (!empty($field)) { // can only do something if the field exists
          $fieldType = $field->getDataType();
          $fieldMultiplicity = $field->getMultiplicity();
          if ($checkOnly) {
            if ($baseName === null && $node[self::NODE_TYPE] == Files\FileInfo::TYPE_FOLDER) {
              // the folder itself must not be deleted except if the field is
              // deleted. But then the folder is deleted from the pre-commit
              // hook and thus we are inside the current commit which already
              // has deleted the field. So: if the field still exists at this
              // point the folder must not be deleted (safe it is a file)
              //
              // However, if the folder belongs to a multi-value CLOUD_FILE
              // field then it may be deleted if there is no related field-data.
              $preventDeletion = true;
              if ($fieldType == FieldDataType::CLOUD_FILE) {
                $musician = $this->getMusician($criterion);
                $fieldData = $field->getMusicianFieldData($musician);
                if ($fieldData->count() == 0) {
                  $preventDeletion = false;
                }
              }
              if ($preventDeletion) {
                $message = $this->l->t('The folder "%1$s" belongs to the participant-field "%2$s" and must not be deleted (%3$s).', [
                  $node[self::NODE_PARTIAL_PATH],
                  $field->getName(),
                  $eventClass,
                ]);
                $hint = $message;
                // only HintException and \OC\ServerNotAvailableException can cancel the operation.
                throw new HintException($message, $hint);
              }
            }
          }

          if (!$checkOnly && $baseName !== null && $baseName !== Constants::README_NAME) {
            // work only on the relevant folder-contents, not the folder itself
            if ($fieldType == FieldDataType::CLOUD_FOLDER) {
              /** @var Entities\ProjectParticipantFieldDatum $fieldDatum */
              $fieldDatum = $this->getFieldDatum($criterion);
              if (!empty($fieldDatum)) {
                $files = json_decode($fieldDatum->getOptionValue(), true);
                Common\Util::unsetValue($files, $baseName);
                if (empty($files)) {
                  $this->remove($fieldDatum, hard: true);
                } else {
                  $fieldDatum->setOptionValue(json_encode(array_values($files)));
                  $fieldDatum->setDeleted(null);
                }
              }
            } else { // CLOUD_FILE
              $musician = $this->getMusician($criterion);
              if ($fieldMultiplicity == FieldMultiplicity::SIMPLE) {
                $fieldData = $field->getMusicianFieldData($musician);
                $fieldOption = $field->getDataOption();
              } else {
                $fieldOption = $this->getOptionFromFileName($baseName, $userIdSlug, $field);
                $fieldData = $fieldOption->getMusicianFieldData($musician);
              }
              // just delete all field-data pointing to this option ...
              foreach ($fieldData as $fieldDatum) {
                $this->remove($fieldDatum, hard: true);
                $fieldOption->getFieldData()->removeElement($fieldDatum);
                $field->getFieldData()->removeElement($fieldDatum);
              }
            }
          }
        }
      }
      if (!$checkOnly) {
        $this->flush();
        $this->entityManager->commit();
      }
    } catch (HintException $e) {
      $throw = $this->eventVeto($event, $e);
      $rollBack = !$checkOnly;
    } catch (Throwable $t) {
      $rollBack = !$checkOnly;
      if ($rollBack) {
        $this->entityManager->pushTransactionException($t);
      } else {
        $this->logException($t, 'Unable to update field-data for ' . print_r($flatCriteria, true) . '.');
      }
    } finally {
      $this->enableFilter(EntityManager::SOFT_DELETEABLE_FILTER, $softDeleteableState);
      if ($rollBack) {
        $this->entityManager->rollback();
      }
      !empty($throw) && throw $throw;
    }
  }

  /**
   * @param null|string $path The path to match.
   *
   * @param string $folderPrefix The folder-prefix to compare the
   * first part of the string to.
   *
   * @return null|string The sub-string after removing the $folderPrefix
   * or null if $folderPrefix is not the first part of the string.
   */
  private static function matchPrefixDirectory(?string $path, string $folderPrefix)
  {
    $path = ltrim((string)$path, Constants::PATH_SEP);
    $folderPrefix = trim($folderPrefix, Constants::PATH_SEP) . Constants::PATH_SEP;
    $prefixLen = strlen($folderPrefix);
    if (substr($path, 0, $prefixLen) == $folderPrefix) {
      return substr($path, $prefixLen);
    }
    return null;
  }

  /**
   * @param array $criterion
   *
   * @return null|Entities\Musician
   */
  private function getMusician(array $criterion):?Entities\Musician
  {
    $userIdSlug = $criterion['musician.userIdSlug'];
    if (empty($this->musicians[$userIdSlug])) {
      $this->musicians[$userIdSlug] = $this->musiciansRepository->findOneBy([
        'userIdSlug' => $userIdSlug,
      ]);
    }
    return $this->musicians[$userIdSlug];
  }

  /**
   * @param array $relative Path components after the business-contact root.
   *
   * @return null|string
   */
  private function businessContactSlug(array $relative):?string
  {
    $slug = $relative[1] ?? null;
    $musician = $slug === null ? null : $this->getMusician([ 'musician.userIdSlug' => $slug ]);
    if ($musician === null) {
      return null;
    }
    $organization = $musician->getOrganization();
    try {
      $folder = ProjectService::businessContactOrganizationFolderName(
        $organization === null || $organization === '' ? null : $this->transliterate($organization),
      );
    } catch (InvalidArgumentException) {
      return null;
    }
    return $folder === ($relative[0] ?? null) ? $slug : null;
  }

  /**
   * @param array $relative
   *
   * @return bool
   */
  private static function isDirectCloudFieldChildPath(array $relative):bool
  {
    return count($relative) <= 2;
  }

  /**
   * @param null|string $root
   *
   * @return string
   */
  private static function normalizeConfiguredFolderRoot(?string $root):string
  {
    return trim(UserStorage::normalizePath($root), UserStorage::PATH_SEP);
  }

  /**
   * @param array<string> $parts
   * @param string $participantsFolder
   * @param string $businessContactsFolder
   * @param string $templatesFolder
   *
   * @return null|int
   */
  private static function findRoleFolderIndex(
    array $parts,
    string $participantsFolder,
    string $businessContactsFolder,
    string $templatesFolder,
  ):?int {
    $first = $parts[0] ?? '';
    if (ctype_digit($first) && (int)$first >= 1000 && (int)$first <= 9999) {
      $roleFolder = $parts[2] ?? null;
      return $roleFolder === $participantsFolder || $roleFolder === $businessContactsFolder
        ? 2
        : null;
    } elseif (($parts[0] ?? null) === $templatesFolder) {
      $start = 2;
    } else {
      $start = 1;
    }
    $partsCount = count($parts);
    for ($index = $start; $index < $partsCount; ++$index) {
      if ($parts[$index] === $participantsFolder || $parts[$index] === $businessContactsFolder) {
        return $index;
      }
    }
    return null;
  }

  /**
   * @param array $criterion
   *
   * @return string
   */
  private static function flattenCriterion(array $criterion):string
  {
    return json_encode($criterion);
  }

  /**
   * @param array $criterion
   *
   * @return null|Entities\ProjectParticipantFieldDatum
   */
  private function getFieldDatum(array $criterion):?Entities\ProjectParticipantFieldDatum
  {
    $flatCriterion = self::flattenCriterion($criterion);
    if (!isset($this->fieldData[$flatCriterion])) {
      $context = $criterion['context'];
      unset($criterion['context']);
      $criterion = array_filter($criterion, fn($x) => $x !== null);
      $this->fieldData[$flatCriterion] = null;
      foreach ($this->fieldDataRepository->findBy($criterion) as $fieldDatum) {
        $field = $fieldDatum->getField();
        $fieldContext = $field->getParticipationContext() === ParticipationContext::ASSOCIATES
          ? ParticipationContext::ASSOCIATES : ParticipationContext::PARTICIPANTS;
        if (self::isCloudFileField($field) && $fieldContext === $context) {
          $this->fieldData[$flatCriterion] = $fieldDatum;
          break;
        }
      }
    }
    return $this->fieldData[$flatCriterion];
  }

  /**
   * @param Entities\ProjectParticipantField $field
   *
   * @return bool
   */
  private static function isCloudFileField(Entities\ProjectParticipantField $field):bool
  {
    return $field->getDataType() == FieldDataType::CLOUD_FOLDER || $field->getDataType() == FieldDataType::CLOUD_FILE;
  }

  /**
   * @param array $criterion
   *
   * @return null|Entities\ProjectParticipantField
   */
  private function getField(array $criterion):?Entities\ProjectParticipantField
  {
    $fieldCriterion = [
      'name' => $criterion['field.name'],
      'project.type' => $criterion['project.type'],
      'project.name' => $criterion['project.name'],
    ];
    if ($criterion['project.year'] !== null) {
      $fieldCriterion['project.year'] = $criterion['project.year'];
    }
    $flatFieldCriterion = self::flattenCriterion($fieldCriterion + ['context' => $criterion['context']]);
    if (!isset($this->fields[$flatFieldCriterion])) { // isset() as the actual value may be null
      $fieldDatum = $this->getFieldDatum($criterion);
      /** @var Entities\ProjectParticipantField $field */
      if (empty($fieldDatum)) {
        $field = null;
        foreach ($this->fieldsRepository->findBy($fieldCriterion) as $candidate) {
          $fieldContext = $candidate->getParticipationContext() === ParticipationContext::ASSOCIATES
            ? ParticipationContext::ASSOCIATES : ParticipationContext::PARTICIPANTS;
          if (self::isCloudFileField($candidate) && $fieldContext === $criterion['context']) {
            $field = $candidate;
            break;
          }
        }
        $this->fields[$flatFieldCriterion] = $field;
      } else {
        $field = $this->fields[$flatFieldCriterion] = $fieldDatum->getField();
      }
    }
    return $this->fields[$flatFieldCriterion];
  }

  /**
   * Do some lazy initialization in order to have a leight-weight constructor.
   *
   * Bail out if the user does not belong to the orchestra group.
   *
   * @return bool Success status. The parent should just terminate execution
   * if \false is returned.
   */
  private function initialize():bool
  {
    // initialize only now in order to keep the overhead for unhandled events small
    $this->user = $this->appContainer->get(IUserSession::class)->getUser();
    if (empty($this->user)) {
      return false;
    }

    /** @var AuthorizationService $authorizationService */
    $authorizationService = $this->appContainer->get(AuthorizationService::class);
    if (!$authorizationService->authorized($this->user->getUID(), AuthorizationService::PERMISSION_FILESYSTEM)) {
      return false;
    }

    $this->appName = $this->appContainer->get('appName');
    $this->logger = $this->appContainer->get(ILogger::class);
    $this->l = $this->appContainer->get(IL10N::class);

    $this->configService = $this->appContainer->get(ConfigService::class);
    if (empty($this->configService)) {
      return false;
    }

    if (!$this->encryptionService()->bound()) {
      // until we decide to handle this in another way
      return false;
    }

    /** @var IRootFolder $rootFolder */
    $this->rootFolder = $this->appContainer->get(IRootFolder::class);
    if (empty($this->rootFolder)) {
      return false;
    }
    return true;
  }

  /**
   * @see ParticipantFieldCloudFolderListener::initialize()
   *
   * @return void
   */
  private function initializeDatabaseAccess():void
  {
    if (!empty($this->entityManager)) {
      return;
    }
    $this->entityManager = $this->appContainer->get(EntityManager::class);
    if (!$this->entityManager->connected()) {
      return;
    }
    $this->fieldsRepository = $this->getDatabaseRepository(Entities\ProjectParticipantField::class);
    $this->fieldDataRepository = $this->getDatabaseRepository(Entities\ProjectParticipantFieldDatum::class);
    $this->musiciansRepository = $this->getDatabaseRepository(Entities\Musician::class);
  }

  /**
   * Reconstruct the field from the label, assuming the file-name has the
   * format LABEL-JohnDoe.EXT.
   *
   * @param string $path
   *
   * @param string $userIdSlug
   *
   * @param Entities\ProjectParticipantField $field
   *
   * @return null|Entities\ProjectParticipantFieldDataOption
   */
  private function getOptionFromFileName(
    string $path,
    string $userIdSlug,
    Entities\ProjectParticipantField $field,
  ):?Entities\ProjectParticipantFieldDataOption {
    $pathInfo = pathinfo($path);
    $fileName = $pathInfo['filename'];
    if (empty($this->fieldOptionsByFileName[$field->getId()][$fileName])) {
      $musicianPostfix = MusicianService::slugifyFileName('', $userIdSlug);
      $labelPrefix = substr($fileName, 0, strpos($fileName, $musicianPostfix));
      $option = $field->getOptionByLabel($labelPrefix);
      $this->fieldOptionsByFileName[$field->getId()][$fileName] = $option;
    }
    return $this->fieldOptionsByFileName[$field->getId()][$fileName];
  }
}
