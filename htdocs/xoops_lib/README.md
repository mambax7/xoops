# XOOPS Libraries (`xoops_lib`)

Third-party PHP libraries for XOOPS CMS 2.7.0+, managed by [Composer](https://getcomposer.org/).

> ## Security Notice:
> For production deployments, move this folder outside the document root. The included `.htaccess` and `index.php` block direct web access, but placing it outside the web root is the strongest protection.

## For XOOPS Users

You do **not** need Composer to run XOOPS. The distribution ships with all libraries pre-built in the `vendor/` directory.

## For Developers

Power users may use Composer to manage or customize dependencies.

### Getting Started

1. Copy `composer.dist.json` to `composer.json`:
   ```
   cp composer.dist.json composer.json
   ```
2. Run Composer:
   ```
   composer install --prefer-dist --no-dev
   ```

### How It Works

- `composer.dist.json` lists all required libraries directly. Starting with XOOPS 2.7.0, the external `xoops/base-requires25` metapackage has been dropped; all dependencies are now defined inline in `composer.dist.json`.
- When XOOPS is updated, `composer.dist.json` may change, but your custom `composer.json` will not be overwritten.
- You are responsible for merging any upstream changes into your customized file.
- **After 2.7.7:** change `"xoops/xmf": "^1.5.0"` in your `composer.json` to `"xoops/xmf": "^1.5.0 <1.8"`. XMF 1.8 belongs to XOOPS 2.8 and needs PHP 8.4. Then run `composer update xoops/xmf --prefer-dist --no-dev`.

### Build Script

From `htdocs/xoops_lib` in a Git checkout, run the distribution build:

```bash
sh build
```

The script runs `COMPOSER='composer.dist.json' composer update --prefer-dist --no-dev -a`,
restores the PDF fonts, removes the WideImage demo and tests, and refreshes the public suffix list.
The Composer flags explicitly select distribution archives and an authoritative class map.

Composer can replace the font package directory and remove the generated fonts.
`sh build` checks for local font changes before running Composer. It restores the
fonts from `HEAD` when the locked `tecnickcom/tc-lib-pdf-font` package matches `HEAD`.
If you ran Composer directly and the font package is unchanged, restore the fonts
from `htdocs/xoops_lib` after saving any local changes to those files:

```bash
git restore --source=HEAD --worktree -- vendor/tecnickcom/tc-lib-pdf-font/target/fonts
```

#### After updating `tc-lib-pdf-font`: regenerate the bundled font data

If Composer changes the locked font package, `sh build` stops before restoring
fonts. Use the font mirror archive listed in the installed package's
`util/composer.json` (2.5.0 for 4.14.0). Extract its `core` and `dejavu` families
with their licence files into a temporary input directory. From `htdocs/xoops_lib`,
run the installed converter and copy the selected assets from its fresh output:

```bash
font_package=vendor/tecnickcom/tc-lib-pdf-font
generated=/path/to/generated-fonts
fonts="$font_package/target/fonts"
php "$font_package/util/bulk_convert.php" --indir=/path/to/font-input --outpath="$generated"
mkdir -p "$fonts/core" "$fonts/dejavu"
cp "$generated/core/"*.json "$generated/core/LICENSE" "$generated/core/README" "$fonts/core/"
for face in dejavusans dejavusansb dejavusansi dejavusansbi; do
    cp "$generated/dejavu/$face.json" "$generated/dejavu/$face.ctg.z" "$generated/dejavu/$face.z" "$fonts/dejavu/"
done
cp "$generated/dejavu/LICENSE" "$generated/dejavu/README" "$fonts/dejavu/"
```

Retain only the 14 standard PDF font metrics, the four DejaVu Sans styles, and
the two families' generated `LICENSE` and `README` files in `target/fonts/`.
The converter copies the DejaVu licence from the font mirror. The mirror's
licence also contains the American Mathematical Society terms for DejaVu Math
TeX Gyre, which account for the extra text after the Arev terms. Keep the
generated licence with the bundled DejaVu Sans files.

If the script stopped after updating the font package, finish the distribution
build after regenerating the fonts:

```bash
rm -rf -- vendor/smottt/wideimage/demo vendor/smottt/wideimage/test
vendor/bin/update-psl.php
```

#### After every build: stage new vendor files explicitly

`vendor/` is committed, so an upgrade that adds a class adds an **untracked** file.
`git commit -am` and `git add -u` both skip untracked files, so the regenerated
`autoload_classmap.php` would reference a class whose file is not in the commit.
With `classmap-authoritative: true` there is no PSR-4 fallback, so that class simply
fails to load on a fresh checkout — and nothing in the build output warns you.

List anything new and add it by name before committing:

```bash
git ls-files --others --exclude-standard -- htdocs/xoops_lib/vendor/
git add htdocs/xoops_lib/vendor/<each path listed above>
git add -u htdocs/xoops_lib/          # modifications and deletions
```

Do not `git add htdocs/xoops_lib/` wholesale — it also sweeps up local scratch files
(`composer0.json`, `*.travis0.yml`, and similar) that are deliberately untracked.

Verify before pushing that every mapped class resolves:

```bash
php -r '$m = include "htdocs/xoops_lib/vendor/composer/autoload_classmap.php";
        foreach ($m as $c => $p) { if (!file_exists($p)) { echo "MISSING: $c\n"; } }'
```

### Managed Libraries

All runtime dependencies are defined in `composer.dist.json`. Key packages include:

| Package | Purpose |
|---|---|
| [xoops/xmf](https://github.com/XOOPS/xmf) | XOOPS Module Framework |
| [xoops/regdom](https://github.com/XOOPS/RegDom) | Registered domain detection (PSL) |
| [erusev/parsedown](https://github.com/erusev/parsedown) | Markdown parser |
| [ezyang/htmlpurifier](https://github.com/ezyang/htmlpurifier) | HTML sanitization |
| [firebase/php-jwt](https://github.com/firebase/php-jwt) | JWT authentication |
| [monolog/monolog](https://github.com/Seldaek/monolog) | Logging (PSR-3) |
| [php-debugbar/php-debugbar](https://github.com/maximebf/php-debugbar) | Debug toolbar |
| [phpmailer/phpmailer](https://github.com/PHPMailer/PHPMailer) | Email sending |
| [psr/log](https://github.com/php-fig/log) | PSR-3 logger interface |
| [punic/punic](https://github.com/punic/punic) | Unicode/CLDR utilities |
| [smarty/smarty](https://github.com/smarty-php/smarty) | Template engine (v4) |
| [tecnickcom/tcpdf](https://github.com/tecnickcom/TCPDF) | PDF generation |

See `composer.dist.json` for the full dependency list.
