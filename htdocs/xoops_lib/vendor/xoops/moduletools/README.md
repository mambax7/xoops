# XOOPS ModuleTools

ModuleTools is the XOOPS Core-bundled successor to the mTools helper-host module. It
provides reusable services under `Xoops\ModuleTools\` without requiring an
installed or active module.

The package registers lazy aliases for the stable `XoopsModules\Mtools\*` API,
allowing existing modules to run on XOOPS 2.7.5+ and 2.8 without an mTools database row.
The separately distributed mTools module is only needed on XOOPS 2.7.0–2.7.4.

Experimental `mTools\Lab\*`, module administration pages, theme assets, and the
legacy `mtools_setup` table are intentionally not part of this library.

## Documentation

- [Getting started](docs/getting-started.md) — using the library from a module
- [Migrating a module](docs/migrating-a-module.md) — replacing copied `Common` classes / the mTools module
- [Compatibility policy](docs/compatibility-policy.md) — what stays, for how long
- [Sample-data administration](docs/sample-data-consumers.md) — standard actions and helpers for custom handlers

## Sample data sets

After wiring your admin dispatcher, set $modversion['testdata_sets'] = true in
xoops_version.php. In testdata/index.php, dispatch the datasets operation to
(new \Xoops\ModuleTools\Common\TestdataSample($helper))->dataSets() before
sending the admin header, as in the generation example below. Both button
renderers then show the selector. Older dispatchers keep their original links.

Place default YAML in testdata/english/ or another language directory. Put
named sets in subdirectories. A manifest.json records label, language, UTC
creation time, module_version and rows per table. Legacy sets remain importable.
The first export creates the private receipt directory under XOOPS_VAR_PATH
if needed. The selector can list shipped sets before any export.
Deleting requires the matching export receipt under XOOPS_VAR_PATH/data and
unchanged files. A shipped folder cannot opt into deletion by naming itself
like an export. Deletion first moves the verified folder beside its receipt.
The export and XOOPS_VAR_PATH/data must support a directory rename between
them. If cleanup stops, restore access and use Retry deletion on the data sets page.
Pending sets stay out of the import selector. The retry checks its own form
token, the private receipt and all remaining files.

Pause module writes during export. Referenced uploads are copied and checked
while the database snapshot or read locks are active. A database transaction
cannot freeze independent filesystem changes.

Back up the database and upload folder first. Import rechecks the confirmed
fixtures and named uploads, then copies files before replacing rows. Deletion
waits for the same module lock. A failed copy stops the row changes. Files
already copied cannot roll back with the database. Check the reported paths
against your backup if an import fails.

Defaults use the configured copyTestFolders pairs. Named sets use their own
uploads/ and restore into the module upload folder. For example, declare
$modversion['testdata_uploads'] = ['demo_files' => ['filename' => 'files']]
to include files referenced by that column under uploads/demo/files/. Only
webmasters copy files. Keep other files and executable content out of samples.

## Generate test data

On a test site, install fakerphp/faker ^1.24 and ship a format 1 map in
your-module/config/testdata-map.yml covering every declared table. Both shared
TestdataButtons renderers use the module's testdata/index.php entry point.
After the admin bootstrap, dispatch the generate operation before output.

```php
if ('generate' === \Xmf\Request::getCmd('op', '')) {
    $html = (new \Xoops\ModuleTools\Common\TestdataSample($helper))->generateData();
    xoops_cp_header();
    echo $html;
    xoops_cp_footer();
    return;
}
```

Use integers or quoted decimal strings such as '12.50' for DECIMAL literals
and choices. Quoting preserves the exact digits when YAML is parsed.

Each generated table accepts up to 1,000 rows. Across all tables, the generator
can reserve up to 10,000 unique and email values before writing. Each such
field counts once per row, including rows in fixed-size tables.

Add asks the database which candidate values are available, in batches of up
to 64. If a field exhausts 10,000 candidates, generation stops before writing.
Run on a quiet test site. The module lock does not cover ordinary application
writes. Use unique indexes for concurrent writers. A conflict rolls back an
InnoDB-only run, but earlier MyISAM inserts may remain.

Add preserves rows. Replace requires confirmation and clears the listed tables.
For InnoDB, Replace checks incoming foreign keys before confirmation and again
under the module lock. MySQL requires global PROCESS access for the full InnoDB
catalog. If the account cannot verify all incoming keys, use Add instead.
Back up first, especially on MyISAM. The generator leaves uploads and global
grants alone. Check module-specific permission handling before enabling Replace.
The success message includes the seed. Relative dates depend on the run time.

## Requirements

- PHP 8.2+, XOOPS 2.7.5+ or 2.8.0+ (`xoops/xmf` ^1.4.2, `xoops/helpers` ^1.2 or ^2.0). Smarty is Core's; the
  library ships no templates and only drives `XoopsTpl` from PHP.

## Development

```bash
composer install
composer qa      # phpcs → phpstan (level 6, generated XOOPS stubs) → rector dry-run → package checks → phpunit
composer test    # package checks + phpunit only
```

The consumer-module tests (`*ConsumerTest`) and the XMF 1.5 pagination parity test skip
automatically unless the package sits inside a XOOPS tree (`xoops_lib/vendor/xoops/moduletools`).
`stubs/xoops-core.stub` is generated from a real XOOPS 2.8 core so PHPStan can analyse the
library standalone; regenerate it when the core API the library touches changes.
