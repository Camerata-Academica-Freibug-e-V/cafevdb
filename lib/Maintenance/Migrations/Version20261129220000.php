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

use OCA\CAFEVDB\Database\Doctrine\Migrations\AbstractStructuralMigration;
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
    $this->addSql(
      'ALTER TABLE FileData DROP PRIMARY KEY, DROP INDEX IDX_969FA96893CB796C, '
      . 'DROP lazy_file_data_dummy, ADD id INT AUTO_INCREMENT NOT NULL, '
      . 'ADD PRIMARY KEY (id), ADD UNIQUE INDEX UNIQ_969FA96893CB796C (file_id)',
    );
  }

  /** {@inheritdoc} */
  public function down(Schema $schema): void
  {
    $this->addSql(
      'ALTER TABLE FileData DROP PRIMARY KEY, DROP INDEX UNIQ_969FA96893CB796C, DROP id, '
      . 'ADD lazy_file_data_dummy TINYINT DEFAULT 1 NOT NULL, '
      . 'ADD PRIMARY KEY (file_id, lazy_file_data_dummy), ADD INDEX IDX_969FA96893CB796C (file_id)',
    );
  }
}
