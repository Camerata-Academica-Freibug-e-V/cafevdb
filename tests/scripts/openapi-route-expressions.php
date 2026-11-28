<?php

require __DIR__ . '/../../vendor-bin/openapi-extractor/vendor/autoload.php';

use OpenAPIExtractor\ClassResolver;
use OpenAPIExtractor\LoggerException;
use OpenAPIExtractor\RouteExpressionResolver;
use OpenAPIExtractor\UnsupportedExprException;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

$parser = (new ParserFactory())->createForNewestSupportedVersion();
$traverser = new NodeTraverser();
$traverser->addVisitor(new NameResolver());
$finder = new NodeFinder();
$classes = new ClassResolver($parser, $traverser, $finder, [
  'OCA\\CAFEVDB' => __DIR__ . '/../../lib',
  'OCA\\CAFEVDB\\Wrapped' => __DIR__ . '/fixtures/openapi/Wrapped',
]);

function routeArg(ClassResolver $classes, string $controller, string $method, string $argument): mixed
{
  $class = $classes->resolve('OCA\\CAFEVDB\\Controller\\' . $controller . 'Controller');
  if (!$class instanceof Class_) {
    throw new RuntimeException("Missing controller $controller");
  }
  $methodNode = $class->getMethod($method);
  foreach ($methodNode->attrGroups as $group) {
    foreach ($group->attrs as $attribute) {
      foreach ($attribute->args as $arg) {
        if ($arg->name?->toString() === $argument) {
          return (new RouteExpressionResolver($classes, $class))->evaluate($controller . '#' . $method, $arg->value);
        }
      }
    }
  }
  throw new RuntimeException("Missing $argument in $controller#$method");
}

function expectSame(mixed $expected, mixed $actual): void
{
  if ($expected !== $actual) {
    throw new RuntimeException('Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
  }
}

expectSame('/accounting/autocomplete/gnucash-accounts/{project}', routeArg($classes, 'Accounting', 'autocompleteGnuCashAccounts', 'url'));
foreach ([
  'getRecryptRequests' => '/api/v1/maintenance/encryption/recrypt/{userId}',
  'putRecryptRequest' => '/api/v1/maintenance/encryption/recrypt/{userId}',
  'deleteRecryptRequest' => '/api/v1/maintenance/encryption/recrypt/{userId}',
  'handleRecryptRequest' => '/api/v1/maintenance/encryption/recrypt/{userId}',
  'revokeCloudAccess' => '/api/v1/maintenance/encryption/revoke/{userId}',
  'bulkRecryptionRequest' => '/api/v1/maintenance/encryption/bulk-recryption',
] as $method => $url) {
  expectSame($url, routeArg($classes, 'Encryption', $method, 'url'));
}
expectSame('/upload/move/cloud', routeArg($classes, 'Uploads', 'move', 'url'));
expectSame(['source' => 'upload'], routeArg($classes, 'EmailForm', 'attachment', 'defaults'));
$admin = routeArg($classes, 'AdminSettings', 'postAdminOnly', 'requirements')['parameter'];
$delegated = routeArg($classes, 'AdminSettings', 'postDelegated', 'requirements')['parameter'];
expectSame('^(?!' . substr($delegated, 1, -1) . ').*$', $admin);

$source = <<<'PHP'
<?php
namespace Test;
class Controller {
  const A = self::B;
  const B = self::A;
  #[Route(url: '/' . self::A)]
  function cycle() {}
  #[Route(defaults: ['key' => self::MISSING])]
  function missing() {}
  #[Route(url: someFunction())]
  function unsupported() {}
}
PHP;
$tree = $traverser->traverse($parser->parse($source));
$class = $finder->findFirstInstanceOf($tree, Class_::class);
$resolver = new RouteExpressionResolver($classes, $class);
foreach (['cycle' => LoggerException::class, 'missing' => LoggerException::class, 'unsupported' => UnsupportedExprException::class] as $method => $exception) {
  $expr = $class->getMethod($method)->attrGroups[0]->attrs[0]->args[0]->value;
  try {
    $resolver->evaluate('Test#' . $method, $expr);
  } catch (Throwable $error) {
    if ($error instanceof $exception) {
      continue;
    }
    throw $error;
  }
  throw new RuntimeException("Expected $exception for $method");
}

$outputDir = sys_get_temp_dir() . '/cafevdb-openapi-' . bin2hex(random_bytes(8));
if (!mkdir($outputDir)) {
  throw new RuntimeException('Unable to create output directory');
}
try {
  $command = escapeshellarg(PHP_BINARY)
    . ' ' . escapeshellarg(__DIR__ . '/../../vendor-bin/openapi-extractor/vendor/bin/generate-spec')
    . ' ' . escapeshellarg(__DIR__ . '/fixtures/openapi/app')
    . ' ' . escapeshellarg($outputDir . '/openapi.json')
    . ' 2>&1';
  exec($command, $output, $status);
  if ($status !== 0) {
    throw new RuntimeException("Extractor failed:\n" . implode("\n", $output));
  }
  $spec = json_decode(file_get_contents($outputDir . '/openapi.json'), true, flags: JSON_THROW_ON_ERROR);
  $operation = $spec['paths']['/ocs/v2.php/apps/example/api/v1/things/{id}']['get'];
  expectSame('^[a-z]+$', $operation['parameters'][0]['schema']['pattern']);
} finally {
  foreach (glob($outputDir . '/openapi*.json') as $file) {
    unlink($file);
  }
  rmdir($outputDir);
}

echo "Route expression tests passed\n";
