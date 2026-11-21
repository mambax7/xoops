# Shared development tools

Install PHP testing and quality tools once in `xoops_lib/vendor`. Modules keep
their own test suites and tool configurations, and run the shared executables
from their module directory.

## Manifest and installation

- There is one manifest: `composer.json` in the root of the source tree, with
  `composer.lock` next to it. `require` holds the runtime libraries,
  `require-dev` the shared tools. Nothing in `htdocs/xoops_lib` is a manifest.
- Both install into `htdocs/xoops_lib/vendor`.

From the root of the source tree, run `composer install` to install the locked
libraries and tools. Use a supported, patched PHP CLI with the required
extensions. Security advisories can reject vulnerable PHP patch releases as well
as vulnerable packages; update the CLI rather than disabling those checks.

Change a dependency with a targeted command, for example
`composer update vendor/package`, and read the lock diff before keeping it. Do
not run a bare `composer update`: it moves every package at once.

The WAMP CLI at `C:/wamp64/bin/php/php8.4.0/php.exe` now runs PHP 8.4.27;
shared dependency platform checks and the xStyles test suite pass with it.
The directory name is historical. Ensure this directory precedes older PHP
installations on PATH when running Composer or shared tools.

## Packages maintained in this tree

`packages/xmf` is the source of the XMF library. Composer copies it into
`vendor/xoops/`; it does not link it. After editing a file under `packages/xmf`,
run this at the root to refresh the copy that XOOPS loads:

```text
composer reinstall xoops/xmf
```

`composer dump-autoload` does not refresh the copy. Run the package's own tests
from its directory: `composer test` in `packages/xmf`.

## Included tools

| Tools | Purpose |
| --- | --- |
| PHPUnit | Unit tests |
| PHPStan with strict and deprecation rules | Static analysis |
| PHP-CS-Fixer | Formatting and coding standards |
| Rector with XOOPS rules | Preview and apply code migrations |
| Roave Security Advisories | Block known vulnerable dependency versions |

Mockery, Faker, Codeception, Psalm and PHP_CodeSniffer are no longer installed
here. A module whose tests need one of them requires it in its own manifest.
Browser JavaScript suites can use an existing Playwright installation; Composer
does not install browser tooling.

## Module commands

For xStyles, run these from `htdocs/modules/xstyles`:

```text
php ../../xoops_lib/vendor/bin/phpunit --configuration=phpunit.xml.dist
php ../../xoops_lib/vendor/bin/phpstan analyse --configuration=phpstan.neon.dist --memory-limit=512M
php ../../xoops_lib/vendor/bin/php-cs-fixer fix --dry-run --diff --config=.php-cs-fixer.dist.php
php ../../xoops_lib/vendor/bin/rector process --dry-run
```

Set `XSTYLES_CORE` to a compatible XOOPS document root to include the isolated
core integration tests. For detached checkouts or a relocated `xoops_lib`, use
the full path to each executable and keep the module as the working directory.
Run each module's suite separately to avoid collisions between test bootstraps.

## Local experiments

To try a library or a tool without changing the tracked manifest, work on a
private copy of the pair. At the root of the source tree:

```text
cp composer.json composer.local.json
cp composer.lock composer.local.lock
COMPOSER=composer.local.json composer require --dev vendor/package
```

Composer names the lock after the manifest, so only the two `composer.local.*`
files change; keep them out of version control. The package lands in the same
`vendor` directory. A plain `composer install` returns `vendor` to the tracked
set.

After a XOOPS update that changed `composer.json`, copy the pair again and
repeat the `require` commands. Do not merge the two files by hand.

## Dependency ownership

Module-local Composer manifests and vendor directories are for packages that the
module actually needs and the core does not provide: a unique runtime library,
or a test library that is not in the shared set. Do not duplicate PHPUnit, the
analysis tools, or core-provided libraries such as XMF and Smarty. Modules
without such needs, including xStyles, need no Composer manifest.

Keep module test bootstraps explicit about loading their source and test helpers;
the shared autoloader does not automatically register every module's test namespace.
Standalone packages intended for independent distribution can retain their own
development requirements, but need not install another vendor tree for local work.

Release packages are built in a clean directory with `composer install --no-dev`
from the committed lock. The development tools are never shipped.
