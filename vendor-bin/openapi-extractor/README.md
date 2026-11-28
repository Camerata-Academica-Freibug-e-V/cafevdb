# OpenAPI extractor

The bin project pins version 1.9.1 so its Composer patch applies reliably.
The patch evaluates route attribute concatenations, class constants and backed
enum values from parsed source, including inherited constants in the scoped
vendor tree. It does not execute the application classes. Unsupported or
unresolvable expressions fail rather than producing incomplete route data.

After changing the patch, reinstall the extractor to apply the updated file:

```sh
composer --working-dir=vendor-bin/openapi-extractor reinstall nextcloud/openapi-extractor
```

Run the regression checks after installing the bin project:

```sh
php tests/scripts/openapi-route-expressions.php
```
