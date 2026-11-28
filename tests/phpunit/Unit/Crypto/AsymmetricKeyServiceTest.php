<?php
/**
 * Orchestra member, musician and project management application.
 *
 * CAFEVDB -- Camerata Academica Freiburg e.V. DataBase.
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @copyright 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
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

namespace OCA\CAFEVDB\Tests\Unit\Crypto;

use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

use OCP\Authentication\Exceptions\CredentialsUnavailableException;
use OCP\Authentication\LoginCredentials\IStore as ICredentialsStore;
use OCP\Config\IUserConfig;
use OCP\Config\ValueType;
use OCP\Notification\IManager as NotificationManager;
use OCP\Notification\INotification;
use Psr\Container\ContainerInterface;

use OCA\CAFEVDB\Crypto;
use OCA\CAFEVDB\Crypto\AsymmetricKeyService;
use OCA\CAFEVDB\Controller\DTO\RecryptionRequest;
use OCA\CAFEVDB\Events;
use OCA\CAFEVDB\Exceptions\RecryptionRequestNotFoundException;
use OCA\CAFEVDB\Notifications\Notifier;
use OCA\CAFEVDB\Tests\MockProvider;
use OCA\RotDrop\Tests\DeprecationException;

/** Test aspects of the EncryptionController. */
#[Attributes\CoversClass(Crypto\AsymmetricKeyService::class)]
#[Attributes\CoversClass(Crypto\CloudAsymmetricKeyStorage::class)]
#[Attributes\CoversClass(Crypto\HaliteAsymmetricCryptor::class)]
#[Attributes\CoversClass(Crypto\HaliteAsymmetricKeyStorage::class)]
#[Attributes\CoversClass(Crypto\HaliteCryptoFactory::class)]
#[Attributes\CoversClass(Crypto\HaliteSymmetricStreamCryptor::class)]
#[Attributes\CoversClass(Crypto\Registration::class)]
#[Attributes\CoversClass(Events\AfterEncryptionKeyPairChanged::class)]
#[Attributes\CoversClass(Events\BeforeEncryptionKeyPairChanged::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\AppInfo\AbstractApplication::class)]
#[Attributes\UsesClass(\OCA\CAFEVDB\Wrapped\OCA\RotDrop\Toolkit\DTO\AbstractDTO::class)]
#[Attributes\UsesClass(RecryptionRequest::class)]
class AsymmetricKeyServiceTest extends TestCase
{
  private MockProvider $mockProvider;

  private AsymmetricKeyService $service;

  /** {@inheritdoc} */
  public function setup(): void
  {
    DeprecationException::throwOnDeprecations();

    $this->mockProvider = $mockProvider = $this->mockProvider ?? MockProvider::create($this);

    $appContainer = $this->mockProvider->getAppContainer();

    $this->service = new AsymmetricKeyService(
      appName: $this->mockProvider->appName,
      appContainer: $appContainer,
      userSession: $mockProvider->getUserSession(),
      credentialsStore: $mockProvider->getCredentialsStore(),
      cloudUserConfig: $mockProvider->getCloudUserConfig(),
      eventDispatcher: $mockProvider->getEventDispatcher(),
      l: $mockProvider->getL10N(),
      logger: $mockProvider->getLoggerInterface(),
      keyStorage: $appContainer->get(Crypto\AsymmetricKeyStorageInterface::class),
      cryptorPrototype: $appContainer->get(Crypto\AsymmetricCryptorInterface::class),
    );
  }

  /** @return void */
  public function tearDown(): void
  {
    restore_error_handler();
  }

  /** @return void */
  public function testSetup(): void
  {
  }

  /** @return void */
  public function testSharedPrivateValues(): void
  {
    $ownerId = MockProvider::CLOUD_USER_UID;
    $key = 'aKey';
    $value = 'aValue';
    $this->service->setSharedPrivateValue(
      ownerId: $ownerId,
      key: $key,
      value: $value,
    );

    $result = $this->service->getSharedPrivateValue(
      ownerId: $ownerId,
      key: $key,
    );
    $this->assertEquals($value, $result);

    $result = $this->service->getSharedPrivateData(ownerId: $ownerId);
    $this->assertEquals([ $key => $value ], $result);

    $key2 = 'aSecondKey';
    $value2 = 'aSecondValue';
    $this->service->setSharedPrivateValue(
      ownerId: $ownerId,
      key: $key2,
      value: $value2,
    );
    $result = $this->service->getSharedPrivateValue(
      ownerId: $ownerId,
      key: $key2
    );
    $this->assertEquals($value2, $result);

    $this->service->deleteSharedPrivateValue(
      ownerId: $ownerId,
      key: $key,
    );

    $result = $this->service->getSharedPrivateData(ownerId: $ownerId);
    $this->assertEquals([ $key2 => $value2 ], $result);

    $this->service->removeSharedPrivateData(ownerId: $ownerId);

    $result = $this->service->getSharedPrivateData(ownerId: $ownerId);
    $this->assertEmpty($result);
  }

  /** @return void */
  public function testGenerateKeyPairWithoutStoredLoginCredentials(): void
  {
    $appContainer = $this->mockProvider->getAppContainer();
    $credentialsStore = $this->createStub(ICredentialsStore::class);
    $credentialsStore->method('getLoginCredentials')->willThrowException(new CredentialsUnavailableException());

    $service = new AsymmetricKeyService(
      appName: $this->mockProvider->appName,
      appContainer: $appContainer,
      userSession: $this->mockProvider->getUserSession(),
      credentialsStore: $credentialsStore,
      cloudUserConfig: $this->mockProvider->getCloudUserConfig(),
      eventDispatcher: $this->mockProvider->getEventDispatcher(),
      l: $this->mockProvider->getL10N(),
      logger: $this->mockProvider->getLoggerInterface(),
      keyStorage: $appContainer->get(Crypto\AsymmetricKeyStorageInterface::class),
      cryptorPrototype: $appContainer->get(Crypto\AsymmetricCryptorInterface::class),
    );

    $keyPair = $service->initEncryptionKeyPair(
      ownerId: MockProvider::CLOUD_USER_UID,
      keyPassphrase: 'ci-user-password',
      forceNewKeyPair: true,
    );

    $this->assertArrayHasKey(Crypto\AsymmetricKeyService::PRIVATE_ENCRYPTION_KEY_CONFIG, $keyPair);
    $this->assertArrayHasKey(Crypto\AsymmetricKeyService::PUBLIC_ENCRYPTION_KEY_CONFIG, $keyPair);
  }

  /** @return void */
  public function testHandledNotificationUsesPendingRequestTimestamp(): void
  {
    $notification = $this->createMock(INotification::class);
    $notification->method('setApp')->willReturnSelf();
    $notification->method('setUser')->willReturnSelf();
    $notification->method('setDateTime')->willReturnSelf();
    $notification->method('setObject')->willReturnSelf();
    $notification->expects(self::once())->method('setSubject')
      ->with(Notifier::RECRYPT_USER_HANDLED_SUBJECT, ['timestamp' => 123])
      ->willReturnSelf();
    $manager = $this->createMock(NotificationManager::class);
    $manager->expects(self::once())->method('createNotification')->willReturn($notification);
    $manager->expects(self::once())->method('notify')->with($notification);

    self::assertSame($notification, $this->requestNotificationService(123, $manager)
      ->pushRecryptionRequestHandledNotification('member'));
  }

  /** @return void */
  public function testHandledNotificationRequiresPendingRequest(): void
  {
    $manager = $this->createMock(NotificationManager::class);
    $manager->expects(self::never())->method('createNotification');
    $this->expectException(RecryptionRequestNotFoundException::class);
    $this->requestNotificationService(0, $manager)->pushRecryptionRequestHandledNotification('member');
  }

  /** @return void */
  public function testRecryptionRequestsAreSortedDtos(): void
  {
    $config = $this->createMock(IUserConfig::class);
    $config->expects(self::once())->method('getValuesByUsers')
      ->with($this->mockProvider->appName, AsymmetricKeyService::RECRYPTION_REQUEST_KEY)
      ->willReturn(['older' => '42', 'newer' => '123', 'missing' => '']);
    $service = $this->serviceWithConfig($config, $this->createStub(ContainerInterface::class));
    self::assertEquals(
      [new RecryptionRequest('newer', 123), new RecryptionRequest('older', 42)],
      $service->getRecryptionRequests(),
    );
  }

  /** @return void */
  public function testSingleRecryptionRequestAndMissingRequest(): void
  {
    $config = $this->createStub(IUserConfig::class);
    $config->method('getValueType')->willReturn(ValueType::INT);
    $config->method('getValueInt')->willReturnCallback(
      static fn(string $userId) => $userId === 'member' ? 123 : 0,
    );
    $service = $this->serviceWithConfig($config, $this->createStub(ContainerInterface::class));
    self::assertEquals([new RecryptionRequest('member', 123)], $service->getRecryptionRequests('member'));
    self::assertSame([], $service->getRecryptionRequests('missing'));
  }

  /**
   * @param int $timestamp
   *
   * @param NotificationManager $manager
   *
   * @return AsymmetricKeyService
   */
  private function requestNotificationService(int $timestamp, NotificationManager $manager): AsymmetricKeyService
  {
    $config = $this->createMock(IUserConfig::class);
    $config->method('getValueType')->willReturn(ValueType::INT);
    $config->expects(self::once())->method('getValueInt')
      ->with('member', $this->mockProvider->appName, AsymmetricKeyService::RECRYPTION_REQUEST_KEY, 0)
      ->willReturn($timestamp);
    $container = $this->createStub(ContainerInterface::class);
    $container->method('get')->willReturnCallback(static function(string $service) use ($manager) {
      self::assertSame(NotificationManager::class, $service);
      return $manager;
    });
    return $this->serviceWithConfig($config, $container);
  }

  /**
   * @param IUserConfig $config
   *
   * @param ContainerInterface $container
   *
   * @return AsymmetricKeyService
   */
  private function serviceWithConfig(IUserConfig $config, ContainerInterface $container): AsymmetricKeyService
  {
    $appContainer = $this->mockProvider->getAppContainer();
    return new AsymmetricKeyService(
      appName: $this->mockProvider->appName,
      appContainer: $container,
      userSession: $this->mockProvider->getUserSession(),
      credentialsStore: $this->mockProvider->getCredentialsStore(),
      cloudUserConfig: $config,
      eventDispatcher: $this->mockProvider->getEventDispatcher(),
      l: $this->mockProvider->getL10N(),
      logger: $this->mockProvider->getLoggerInterface(),
      keyStorage: $appContainer->get(Crypto\AsymmetricKeyStorageInterface::class),
      cryptorPrototype: $appContainer->get(Crypto\AsymmetricCryptorInterface::class),
    );
  }
}
