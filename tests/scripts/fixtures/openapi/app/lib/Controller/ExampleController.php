<?php

namespace OCA\Example\Controller;

use OCP\AppFramework\OCSController;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\OpenAPI;

class ExampleController extends OCSController
{
  public const PREFIX = 'api/' . self::VERSION;
  public const VERSION = 'v1';
  public const ENDPOINT = 'things';

  /**
   * Retrieve a thing
   *
   * 200: Thing retrieved
   *
   * @param string $id The thing identifier
   * @return DataResponse<Http::STATUS_OK, string, array{}>
   */
  #[OpenAPI]
  #[ApiRoute(verb: 'GET', url: '/' . self::PREFIX . '/' . self::ENDPOINT . '/{id}', requirements: ['id' => '[a-z]+'])]
  public function show(string $id): void
  {
  }
}
