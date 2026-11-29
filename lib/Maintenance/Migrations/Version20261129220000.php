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

namespace OCA\CAFEVDB\Maintenance\Migrations;

use RuntimeException;
use Throwable;

use OCA\CAFEVDB\Controller\EnumSimpleSettingsKey;
use OCA\CAFEVDB\Database\Doctrine\Migrations\AbstractStructuralMigration;
use OCA\CAFEVDB\Service\CloudUserConnectorService;
use OCA\CAFEVDB\Service\EncryptionService;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Schema\Schema;

/** Give file data its own identity while retaining one payload per file. */
final class Version20261129220000 extends AbstractStructuralMigration
{
  /** {@inheritdoc} */
  public function getDescription(): string
  {
    return $this->l->t('Replace the file-data dummy identifier with an independent identifier.');
  }

  /** {@inheritdoc} */
  public function up(Schema $schema): void
  {
    if ($this->hasSurrogateIdentity($schema)) {
      return;
    }

    $this->addSql(
      'ALTER TABLE FileData DROP PRIMARY KEY, DROP INDEX IDX_969FA96893CB796C, '
      . 'DROP lazy_file_data_dummy, ADD id INT AUTO_INCREMENT NOT NULL, '
      . 'ADD PRIMARY KEY (id), ADD UNIQUE INDEX UNIQ_969FA96893CB796C (file_id)',
    );
  }

  /** {@inheritdoc} */
  public function down(Schema $schema): void
  {
    if (!$this->hasSurrogateIdentity($schema)) {
      return;
    }

    $this->addSql(
      'ALTER TABLE FileData DROP PRIMARY KEY, DROP INDEX UNIQ_969FA96893CB796C, DROP id, '
      . 'ADD lazy_file_data_dummy TINYINT DEFAULT 1 NOT NULL, '
      . 'ADD PRIMARY KEY (file_id, lazy_file_data_dummy), ADD INDEX IDX_969FA96893CB796C (file_id)',
    );
  }

  /** {@inheritdoc} */
  public function postUp(Schema $schema): void
  {
    $this->refreshPersonalizedViews();
  }

  /** {@inheritdoc} */
  public function postDown(Schema $schema): void
  {
    $this->refreshPersonalizedViews();
  }

  /**
   * Recognize both complete schema states so a failed view refresh can be retried.
   *
   * @param Schema $schema
   *
   * @return bool
   */
  private function hasSurrogateIdentity(Schema $schema): bool
  {
    $table = $schema->getTable('FileData');
    $primaryKey = $table->getPrimaryKey();
    $columns = $primaryKey?->getColumns();
    if ($table->hasColumn('id') && !$table->hasColumn('lazy_file_data_dummy')
        && $columns === ['id'] && $table->getColumn('id')->getAutoincrement()
        && $table->hasIndex('UNIQ_969FA96893CB796C')
        && $table->getIndex('UNIQ_969FA96893CB796C')->isUnique()
        && $table->getIndex('UNIQ_969FA96893CB796C')->getColumns() === ['file_id']) {
      return true;
    }
    if (!$table->hasColumn('id') && $table->hasColumn('lazy_file_data_dummy')
        && $columns === ['file_id', 'lazy_file_data_dummy']
        && $table->hasIndex('IDX_969FA96893CB796C')
        && $table->getIndex('IDX_969FA96893CB796C')->getColumns() === ['file_id']) {
      return false;
    }
    throw new RuntimeException('Unexpected FileData schema; inspect it before retrying migration 20261129220000.');
  }

  /** @return void */
  private function refreshPersonalizedViews(): void
  {
    if ($this->dryRun) {
      return;
    }

    try {
      $config = $this->appContainer->get(EncryptionService::class);
      if ($config->getConfigValue(EnumSimpleSettingsKey::MUSICIAN_PERSONALIZED_VIEWS->value, 'off') !== 'on') {
        return;
      }

      $database = $config->getConfigValue(EnumSimpleSettingsKey::CLOUD_USER_VIEWS_DATABASE->value);
      $this->appContainer->get(CloudUserConnectorService::class)->updateMusicianPersonalizedViews($database);
    } catch (Throwable $exception) {
      throw new RuntimeException(
        'The FileData schema changed but personalized views could not be refreshed. '
        . 'Fix the connector configuration or privileges and retry migration 20261129220000.',
        previous: $exception,
      );
    }
  }
}
