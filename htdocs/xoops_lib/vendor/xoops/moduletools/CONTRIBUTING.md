# Contributing

## Scope

XOOPS ModuleTools aims to stay small, dependency-light, and compatible with PHP 8.2 through 8.5 (XOOPS 2.7 bundles it). Do not use PHP 8.3+ syntax or functions such as typed class constants, `new Foo()->bar()` without parentheses, or `array_all()`. New helpers should be broadly reusable and justified by repeated XOOPS development needs.

## Development workflow

1. Create a feature branch from `master`.
2. Keep changes focused on one bugfix or feature.
3. Add or update tests for every behavior change.
4. Run the local checks before opening a pull request.

## Local checks

```bash
composer validate --strict
composer install
composer test
composer analyse
```

The default lock covers Helpers 1.2.1. The PHP 8.4 compatibility job applies
`.github/ci/helpers-2.patch` before installing from the lock. To refresh that
patch, use a clean checkout with the new default lock committed. Run
`composer require xoops/helpers:2.0.x-dev --no-update`, then
`composer update xoops/helpers --no-install`. Save the output of
`git diff -- composer.json composer.lock` as the patch. Keep the default
manifest and lock on the release branch.

## Coding expectations

- Use `declare(strict_types=1)` in PHP files.
- Prefer explicit types and small, composable methods.
- Keep pure utilities framework-agnostic when possible.
- Avoid breaking public APIs without documenting the change in `CHANGELOG.md`.
- Add integration tests for XOOPS- or Smarty-specific behavior.

## Pull requests

- Explain the problem, the approach, and any compatibility impact.
- Link related issues when available.
- Call out BC breaks explicitly.
