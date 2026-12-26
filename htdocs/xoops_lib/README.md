# XOOPS Libraries (`xoops_lib`)

Third-party PHP libraries for XOOPS 2.8, installed by [Composer](https://getcomposer.org/) into `vendor/`. The folder also holds Protector and the back ends of some modules.

> ## Security Notice:
> For production deployments, move this folder outside the document root. The included `.htaccess` and `index.php` block direct web access on Apache, but placing it outside the web root is the strongest protection. For Nginx and IIS see `docs/server-denial.md` in the source tree.

## For XOOPS Users

You do **not** need Composer to run XOOPS. The release package ships with all libraries pre-built in the `vendor/` directory.

### Adding your own libraries

The release package has `composer.dist.json` and `composer.dist.lock` in this folder. Copy them to `composer.json` and `composer.lock`, add your libraries there and run Composer here. An upgrade replaces only the `.dist` files, so your own `composer.json` stays. A `composer.json` from XOOPS 2.7 asks for Smarty 4: start again from the new `.dist` files and add your libraries to it. Composer then also copies the fonts for PDF files from `pdf-fonts` into `vendor`, because the package does not bring them. If your `composer.json` is older than XOOPS 2.8.0 Beta 1, take over the `scripts` part of the new `.dist` file, or run `php pdf-fonts/install.php` after an update.

### Upgrading

When you upgrade, replace the `vendor` folder with the one from the new release package. Do not copy the new folder over the old one: files that a library removed would stay behind. Leave the rest of `xoops_lib` in place; it holds Protector and module back ends that are not part of `vendor`. If you moved `xoops_lib` out of the document root, the folder to update is the moved one (`XOOPS_PATH`), not a new `xoops_lib` inside the web root.

## For Developers

In the Git repository the libraries are not included, and the manifest is not in this folder: it is `composer.dist.json` in the root of the source tree, with `composer.dist.lock` next to it. It installs into `htdocs/xoops_lib/vendor`. Copy both once; your copies are yours, Git ignores them.

From the root of the source tree:

```
cp composer.dist.json composer.json
cp composer.dist.lock composer.lock
composer install
```

installs the locked libraries and the shared development tools. For the runtime libraries only, as in a release package:

```
composer install --no-dev
```

A source checkout without `vendor/` cannot be installed in the browser: the installer's path page reports that the libraries are not installed until one of the two commands has run.

See [Development tools](DEVELOPMENT.md) for the tools, the module commands, how to work on the packages under `packages/`, and how to try an extra library without touching the tracked manifest.

### Managed Libraries

All runtime dependencies are in the `require` block of the root `composer.dist.json`. Key packages include:

| Package | Purpose |
|---|---|
| [xoops/xmf](https://github.com/XOOPS/xmf) | XOOPS Module Framework |
| [xoops/moduletools](https://github.com/XOOPS/moduletools) | Module install, update and admin tools |
| [xoops/smartyextensions](https://github.com/XOOPS/smartyextensions) | Template plugins |
| [xoops/helpers](https://github.com/XOOPS/helpers) | String, array, file and date utilities |
| [xoops/regdom](https://github.com/XOOPS/RegDom) | Registered domain detection (PSL) |
| [erusev/parsedown](https://github.com/erusev/parsedown) | Markdown parser |
| [ezyang/htmlpurifier](https://github.com/ezyang/htmlpurifier) | HTML sanitization |
| [firebase/php-jwt](https://github.com/firebase/php-jwt) | JWT authentication |
| [monolog/monolog](https://github.com/Seldaek/monolog) | Logging (PSR-3) |
| [php-debugbar/php-debugbar](https://github.com/maximebf/php-debugbar) | Debug toolbar |
| [phpmailer/phpmailer](https://github.com/PHPMailer/PHPMailer) | Email sending |
| [psr/log](https://github.com/php-fig/log) | PSR-3 logger interface |
| [punic/punic](https://github.com/punic/punic) | Unicode/CLDR utilities |
| [smarty/smarty](https://github.com/smarty-php/smarty) | Template engine (v5) |
| [tecnickcom/tcpdf](https://github.com/tecnickcom/TCPDF) | PDF generation |

See the root `composer.dist.json` for the full dependency list.
