<?php
/**
 * Orchestra member, musician and project management application.
 *
 * CAFEVDB -- Camerata Academica Freiburg e.V. DataBase.
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @copyright 2023-2025 Claus-Justus Heine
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

use OCA\CAFEVDB\Wrapped\Doctrine\ORM\Event as ORMEvent;

use Psr\Log\LoggerInterface as ILogger;
use Psr\Container\ContainerInterface;
use OCP\IL10N;

use OCA\CAFEVDB\Database\EntityManager;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipantFieldDataType as DataType;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipantFieldMultiplicity as Multiplicity;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types\EnumParticipationContext as ParticipationContext;
use OCA\CAFEVDB\Exceptions\EnduserNotificationException;
use OCA\CAFEVDB\Service\ParticipantFieldContextAudit;
use OCA\CAFEVDB\Service\ProjectParticipantFieldsService;

/**
 * Perform infra-structure update on changes of a defined extra column in the
 * instrumentation table.
 */
class ProjectParticipantFieldEntityListener
{
  use \OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\Traits\LoggerTrait;

  /** @var EventsService */
  protected $eventsService;

  // phpcs:disable Squiz.Commenting.FunctionComment.Missing
  public function __construct(
    protected ILogger $logger,
    protected ContainerInterface $appContainer,
    protected EntityManager $entityManager,
  ) {
  }
  // phpcs:enable

  /** {@inheritdoc} */
  public function prePersist(Entities\ProjectParticipantField $entity, ORMEvent\PrePersistEventArgs $event)
  {
    $this->validateCloudFieldContext($entity, true);

    // make sure that the field is publicly readable if it has an associated
    // ProjectEvent
    if ($entity->getParticipantAccess() == Types\EnumAccessPermission::NONE && !empty($entity->getProjectEvent())) {
      $this->setParticipantAccess(Types\EnumAccessPermission::READ);
    }
    $this->getFieldsService()->handlePersistField($entity);
  }

  /** {@inheritdoc} */
  public function preRemove(Entities\ProjectParticipantField $entity, ORMEvent\PreRemoveEventArgs $event)
  {
    if (!$entity->isExpired()) {
      return;
    }
    $this->getFieldsService()->handleRemoveField($entity);
  }

  /** {@inheritdoc} */
  public function preUpdate(Entities\ProjectParticipantField $entity, ORMEvent\PreUpdateEventArgs $event)
  {
    $this->validateCloudFieldContext(
      $entity,
      $event->hasChangedField('participationContext') || $event->hasChangedField('dataType'),
    );

    if ($event->hasChangedField('participationContext')) {
      $oldContext = ParticipationContext::get($event->getOldValue('participationContext'));
      $newContext = ParticipationContext::get($event->getNewValue('participationContext'));
      $oldRoot = $oldContext === ParticipationContext::ASSOCIATES
        ? ParticipationContext::ASSOCIATES : ParticipationContext::PARTICIPANTS;
      $newRoot = $newContext === ParticipationContext::ASSOCIATES
        ? ParticipationContext::ASSOCIATES : ParticipationContext::PARTICIPANTS;
      $cloudTypes = [DataType::CLOUD_FILE, DataType::CLOUD_FOLDER];
      $oldType = $event->hasChangedField('dataType') ? DataType::get($event->getOldValue('dataType')) : $entity->getDataType();
      if ($oldRoot !== $newRoot
          && (in_array($entity->getDataType(), $cloudTypes, true) || in_array($oldType, $cloudTypes, true))) {
        if ($event->hasChangedField('dataType') || $event->hasChangedField('multiplicity')
            || $this->getTranslationChangeSet($entity, $event, 'name') !== null) {
          throw new EnduserNotificationException(
            $this->appContainer->get(IL10N::class)->t(
              'Change the cloud field context separately from its name, type, or multiplicity.',
            ),
          );
        }
        $this->getFieldsService()->handleChangeCloudFieldContext($entity, $oldRoot, $newRoot);
      }
    }

    // make sure that the field is publicly readable if it has an associated
    // ProjectEvent
    if ($entity->getParticipantAccess() == Types\EnumAccessPermission::NONE && !empty($entity->getProjectEvent())) {
      $this->setParticipantAccess(Types\EnumAccessPermission::READ);
    }

    $field = 'name';
    $changeSet = $this->getTranslationChangeSet($entity, $event, $field);
    if ($changeSet) {
      $this->getFieldsService()->handleRenameField($entity, $changeSet[0], $changeSet[1]);
    }

    $field = 'tooltip';
    $changeSet = $this->getTranslationChangeSet($entity, $event, $field);
    if ($changeSet) {
      $this->getFieldsService()->handleChangeFieldTooltip($entity, $changeSet[0], $changeSet[1]);
    }

    $field = 'dataType';
    if ($event->hasChangedField($field)) {
      $this->getFieldsService()->handleChangeFieldType(
        $entity,
        DataType::get($event->getOldValue($field)),
        DataType::get($event->getNewValue($field)),
      );
    }

    $field = 'multiplicity';
    if ($event->hasChangedField($field)) {
      $this->getFieldsService()->handleChangeFieldMultiplicity(
        $entity,
        Multiplicity::get($event->getOldValue($field)),
        Multiplicity::get($event->getNewValue($field)),
      );
    }
  }

  /**
   * @param Entities\ProjectParticipantField $field
   * @param ParticipationContext $newContext
   *
   * @return void
   */
  private function validateFieldContextChange(Entities\ProjectParticipantField $field, ParticipationContext $newContext):void
  {
    if ($newContext === ParticipationContext::UNRESTRICTED) {
      return;
    }
    if ($field->getId() === null) {
      $conflicts = $this->appContainer->get(ParticipantFieldContextAudit::class)
        ->incompatibleData($field, $newContext, $field->getFieldData());
    } else {
      $state = $this->entityManager->setFilterEnabled(EntityManager::SOFT_DELETEABLE_FILTER, false);
      try {
        $data = $this->entityManager->getRepository(Entities\ProjectParticipantFieldDatum::class)->findBy(['field' => $field]);
        $conflicts = $this->appContainer->get(ParticipantFieldContextAudit::class)->incompatibleData($field, $newContext, $data);
      } finally {
        $this->entityManager->setFilterEnabled(EntityManager::SOFT_DELETEABLE_FILTER, $state);
      }
    }
    if (!empty($conflicts)) {
      throw new EnduserNotificationException(
        $this->appContainer->get(IL10N::class)->t(
          'The field context cannot be changed because recorded participant data would no longer be accessible.',
        ),
      );
    }
  }

  /**
   * @param Entities\ProjectParticipantField $field
   * @param bool $contextChanged
   *
   * @return void
   */
  private function validateCloudFieldContext(Entities\ProjectParticipantField $field, bool $contextChanged):void
  {
    if (!$contextChanged) {
      return;
    }
    if (!in_array($field->getDataType(), [DataType::CLOUD_FILE, DataType::CLOUD_FOLDER], true)) {
      return;
    }
    $context = $field->getParticipationContext();
    if ($context === ParticipationContext::UNRESTRICTED) {
      throw new EnduserNotificationException(
        $this->appContainer->get(IL10N::class)->t('Cloud fields must be restricted to participants or associates.'),
      );
    }
    $this->validateFieldContextChange($field, $context);
  }

  /** @return ProjectParticipantFieldsService */
  private function getFieldsService():ProjectParticipantFieldsService
  {
    return $this->appContainer->get(ProjectParticipantFieldsService::class);
  }

  /**
   * Gedmo\Translatable hack-around: the actual change set sometimes
   * has to be cleared. The work around is to provide the translated
   * changeset in an extra field which is populated on request by
   * Gedmo\Translatable\TranslatableListener.
   *
   * If the field is not present in the translation changeset, then
   * fallback to the changes provided by the ORM event, so
   * this function can also be used for non-translatable fields at the
   * cost of a failing array lookup.
   *
   * @param Entities\ProjectParticipantField $entity
   *
   * @param ORMEvent\PreUpdateEventArgs $event
   *
   * @param string $field
   *
   * @return null|array
   */
  private function getTranslationChangeSet(
    Entities\ProjectParticipantField $entity,
    ORMEvent\PreUpdateEventArgs $event,
    string $field,
  ):?array {
    return $entity->getTranslationChangeSet($field)
      ?? ($event->hasChangedField($field) ? [ $event->getOldValue($field), $event->getNewValue($field) ] : null);
  }
}
