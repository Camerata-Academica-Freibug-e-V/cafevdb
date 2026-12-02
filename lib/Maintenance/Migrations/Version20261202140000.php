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
use OCA\CAFEVDB\PageRenderer\DatabaseTables;
use OCA\CAFEVDB\Wrapped\Doctrine\DBAL\Schema\Schema;

/** Create the project organizer association. */
final class Version20261202140000 extends AbstractStructuralMigration
{
  /** {@inheritdoc} */
  public function getDescription(): string
  {
    return $this->l->t('Create project organizers association.');
  }

  /** {@inheritdoc} */
  public function up(Schema $schema): void
  {
    $this->addSql(
      'CREATE TABLE ' . DatabaseTables::PROJECT_ORGANIZERS_TABLE . ' (
        project_id INT NOT NULL,
        musician_id INT NOT NULL,
        PRIMARY KEY (project_id, musician_id),
        INDEX IDX_PROJECT_ORGANIZERS_MUSICIAN (musician_id),
        CONSTRAINT FK_PROJECT_ORGANIZERS_PROJECT FOREIGN KEY (project_id) REFERENCES '
      . DatabaseTables::PROJECTS_TABLE . ' (id) ON DELETE CASCADE,
        CONSTRAINT FK_PROJECT_ORGANIZERS_MUSICIAN FOREIGN KEY (musician_id) REFERENCES '
      . DatabaseTables::MUSICIANS_TABLE . ' (id) ON DELETE CASCADE
      ) ENGINE=InnoDB',
    );
  }

  /** {@inheritdoc} */
  public function down(Schema $schema): void
  {
    $this->addSql('DROP TABLE ' . DatabaseTables::PROJECT_ORGANIZERS_TABLE);
  }
}
