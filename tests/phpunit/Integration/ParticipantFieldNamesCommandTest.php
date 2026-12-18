<?php
/**
 * CAFEVDB -- Orchestra Management App.
 *
 * @author Copilot <223556219+Copilot@users.noreply.github.com>
 * @copyright 2026 Claus-Justus Heine
 * @license AGPL-3.0-or-later
 */

namespace OCA\CAFEVDB\Tests\Integration;

use DateTimeImmutable;

use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

use OCA\CAFEVDB\Command\ParticipantFieldNames;
use OCA\CAFEVDB\Database\Doctrine\DBAL\Types;
use OCA\CAFEVDB\Database\Doctrine\ORM\Entities;
use OCA\CAFEVDB\Database\EntityManager;
use OCA\CAFEVDB\Maintenance\ParticipantFieldNameAudit;
use OCA\CAFEVDB\PageRenderer\DatabaseTables;
use OCA\CAFEVDB\Service\ConfigService;
use OCA\CAFEVDB\Service\ProjectParticipantFieldsService;
use OCA\CAFEVDB\Tests\Unit\Database\Doctrine\ORM\Entities\EntityGeneratorTrait;
use OCA\CAFEVDB\Tests\Unit\Maintenance\Migrations\SetupMigrationTrait;
use OCA\CAFEVDB\Tests\Unit\Service\SetupCalendarBackendTrait;

/** Run the field-name audit and its command against the migrated MariaDB schema. */
#[CoversNothing]
class ParticipantFieldNamesCommandTest extends TestCase
{
  use EntityGeneratorTrait;
  use SetupMigrationTrait;
  use SetupCalendarBackendTrait;

  private const LOCALE = 'de_DE';

  /** @return void */
  public function testTranslatedNamesAreFoundForTheGivenLocaleOnly(): void
  {
    $this->withProject(function(): void {
      $files = $this->generateDbFileField('files');
      $same = $this->generateDbFileField('Same');
      $other = $this->generateDbFileField('Other');
      $empty = $this->generateDbFileField('Empty');
      $yesNo = $this->generateYesNoField(persist: true);
      $this->translate($files, 'Dateien');
      $this->translate($same, 'Same');
      $this->translate($other, 'Autre', 'fr_FR');
      $this->translate($empty, '');
      $this->translate($yesNo, 'Ja/Nein');

      $found = ParticipantFieldNameAudit::findTranslatedDatabaseFileNames(
        $this->entityManager->getConnection(),
        self::LOCALE,
      );
      self::assertSame(
        [[ 'project' => $this->project->getName(), 'field_id' => $files->getId(), 'field' => 'files', 'translation' => 'Dateien' ]],
        $found,
      );
    });
  }

  /** @return void */
  public function testFixRenamesFieldToTranslatedName(): void
  {
    $this->withProject(function(): void {
      $field = $this->generateDbFileField('files');
      $this->translate($field, 'Dateien');

      $tester = $this->tester();
      self::assertSame(0, $this->runCommand($tester, []), $tester->getDisplay());
      self::assertStringContainsString('Dateien', $tester->getDisplay());
      self::assertSame('files', $this->storedName($field));

      self::assertSame(0, $this->runCommand($tester, [ '--fix' => true, '--dry-run' => true ]), $tester->getDisplay());
      self::assertSame('files', $this->storedName($field));

      self::assertSame(0, $this->runCommand($tester, [ '--fix' => true ]), $tester->getDisplay());
      self::assertSame('Dateien', $this->storedName($field));
    });
  }

  /** @return void */
  public function testFixDoesNotRenameOnCollisionOrInvalidName(): void
  {
    $this->withProject(function(): void {
      $field = $this->generateDbFileField('files');
      $this->generateDbFileField('Dateien');
      $invalid = $this->generateDbFileField('docs');
      $this->translate($field, 'Dateien');
      $this->translate($invalid, 'a/b');

      $tester = $this->tester();
      self::assertSame(1, $this->runCommand($tester, [ '--fix' => true ]));
      self::assertSame('files', $this->storedName($field));
      self::assertSame('docs', $this->storedName($invalid));
    });
  }

  /**
   * @param callable $test
   *
   * @return void
   */
  private function withProject(callable $test): void
  {
    $this->generateCalendarBackend();
    $this->applyMigrations('latest');
    try {
      $this->generateProjectParticipant(persist: true, now: new DateTimeImmutable('2099-01-01'), delete: false);
      $test();
    } finally {
      $this->unapplyMigrations();
    }
  }

  /**
   * @param string $name
   *
   * @return Entities\ProjectParticipantField
   */
  private function generateDbFileField(string $name): Entities\ProjectParticipantField
  {
    $field = new Entities\ProjectParticipantField()
      ->setProject($this->project)
      ->setDataType(Types\EnumParticipantFieldDataType::DB_FILE)
      ->setMultiplicity(Types\EnumParticipantFieldMultiplicity::SIMPLE)
      ->setName($name)
      ->setParticipationContext(Types\EnumParticipationContext::PARTICIPANTS);
    $this->entityManager->beginTransaction();
    $this->entityManager->persist($field);
    $this->entityManager->flush();
    $this->entityManager->commit();
    return $field;
  }

  /**
   * @param Entities\ProjectParticipantField $field
   *
   * @param string $content
   *
   * @param string $locale
   *
   * @return void
   */
  private function translate(Entities\ProjectParticipantField $field, string $content, string $locale = self::LOCALE): void
  {
    $connection = $this->entityManager->getConnection();
    $key = [
      'locale' => $locale,
      'object_class' => Entities\ProjectParticipantField::class,
      'field' => 'name',
      'foreign_key' => (string)$field->getId(),
    ];
    // persisting the entity may already have recorded a translation
    $connection->delete(DatabaseTables::FIELD_TRANSLATIONS_TABLE, $key);
    $connection->insert(DatabaseTables::FIELD_TRANSLATIONS_TABLE, $key + [ 'content' => $content ]);
  }

  /**
   * @param Entities\ProjectParticipantField $field
   *
   * @return string
   */
  private function storedName(Entities\ProjectParticipantField $field): string
  {
    return $this->entityManager->getConnection()->fetchOne(
      'SELECT name FROM ' . DatabaseTables::PROJECT_PARTICIPANT_FIELDS_TABLE . ' WHERE id = ?',
      [ $field->getId() ],
    );
  }

  /** @return CommandTester */
  private function tester(): CommandTester
  {
    $config = $this->createStub(ConfigService::class);
    $config->method('getAppLocale')->willReturn(self::LOCALE . '.UTF-8');
    $container = $this->createStub(ContainerInterface::class);
    $container->method('get')->willReturnMap([
      [EntityManager::class, $this->entityManager],
      [ConfigService::class, $config],
      [ProjectParticipantFieldsService::class, $this->appContainer->get(ProjectParticipantFieldsService::class)],
    ]);
    $users = $this->createStub(IUserManager::class);
    $user = $this->createStub(IUser::class);
    $user->method('getLastLogin')->willReturn(1);
    $users->method('get')->willReturn($user);
    $session = $this->createStub(IUserSession::class);
    $session->method('login')->willReturn(true);
    $l10n = $this->createStub(IL10N::class);
    $l10n->method('t')->willReturnCallback(static fn(string $text, $parameters = []) => vsprintf($text, (array)$parameters));
    $command = new ParticipantFieldNames('cafevdb', $l10n, new NullLogger, $users, $session, $container);
    (new Application)->add($command);
    return new CommandTester($command);
  }

  /**
   * @param CommandTester $tester
   *
   * @param array $options
   *
   * @return int
   */
  private function runCommand(CommandTester $tester, array $options): int
  {
    $tester->setInputs(['operator', 'password']);
    return $tester->execute($options + [ '--locale' => self::LOCALE ]);
  }
}
