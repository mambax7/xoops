# Module preloads with a cold cache

Run from the repository root with the same requirements and disposable
database settings as `tests/integration/auth/run.php` (see
`tests/integration/auth/README.md`, which also describes the installed site
both use). The preload runner also requires `LOCK TABLES` on the disposable
database.

```sh
XOOPS_2FA_TEST_DATABASE=xoops_twofactor_test \
XOOPS_2FA_TEST_HOST=127.0.0.1 \
XOOPS_2FA_TEST_USER=test_runner \
XOOPS_2FA_TEST_PASSWORD=test_password \
php tests/integration/preload/run.php
```

It prints SKIP and exits successfully when no database is configured, and
passes only when every `PASS:` line is printed and the exit code is 0. Each
step fails when the site logged a PHP error, warning, notice or deprecation.

## What runs

The run writes four probe modules into the copied site and registers them:
three active ones with different weights and one inactive one. An active
probe uses an uppercase `.PHP` extension. Each preload logs the events it
receives in `xoops_data`. Activating the Profile module empties the site's
cache folder.

- The first request to `/user.php` starts without the `system_modules_active`
  cache entry. The active probes receive `core.include.common.start` before the
  database layer is loaded, then the database connection event and
  `core.include.common.end`, in the order the core uses for modules (weight,
  then mid); the inactive probe receives nothing. The profile module takes over
  `user.php` (a redirect to `modules/profile/user.php`), and the cache entry
  exists afterwards.
- One probe is then moved last in the database without touching the cache.
  The second request still gives the same events in the same order, so its
  list came from the entry the first request restored.

- With the cache empty, the test makes the modules table unavailable, then
  separately holds a write lock on it. Both requests return HTTP 503 without
  delivering startup events. The test also verifies a request that already
  sent output stops without PHP header warnings.
- With Protector active and the cache empty again, a request to the advisory
  route verifies that the precheck ran before the database layer, the
  postcheck ran, the database factory selected Protector's wrapper, and
  preload discovery skipped an uppercase directory index stub.
