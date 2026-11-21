# XOOPS Libraries (`xoops_lib`)

Third-party PHP libraries for XOOPS 2.8, installed by [Composer](https://getcomposer.org/) into `vendor/`. The folder also holds Protector and the back ends of some modules.

> ## Security Notice:
> For production deployments, move this folder outside the document root. The included `.htaccess` and `index.php` block direct web access on Apache, but placing it outside the web root is the strongest protection. For Nginx and IIS see `docs/server-denial.md` in the source tree.

## For XOOPS Users

You do **not** need Composer to run XOOPS. The release package ships with all libraries pre-built in the `vendor/` directory.

When you upgrade, replace the `vendor` folder with the one from the new release package. Do not copy the new folder over the old one: files that a library removed would stay behind. Leave the rest of `xoops_lib` in place; it holds Protector and module back ends that are not part of `vendor`. If you moved `xoops_lib` out of the document root, the folder to update is the moved one (`XOOPS_PATH`), not a new `xoops_lib` inside the web root.

## For Developers

There is no Composer manifest in this folder. The manifest is `composer.json` in the root of the source tree, with `composer.lock` next to it, and it installs into `htdocs/xoops_lib/vendor`.

From the root of the source tree:

```
composer install
```

installs the locked libraries and the shared development tools. For the runtime libraries only, as in a release package:

```
composer install --no-dev
```

A source checkout without `vendor/` cannot be installed in the browser: the installer's path page reports that the libraries are not installed until one of the two commands has run.

See [Development tools](DEVELOPMENT.md) for the tools, the module commands, how to work on the packages under `packages/`, and how to try an extra library without touching the tracked manifest.

### Managed Libraries

All runtime dependencies are in the `require` block of the root `composer.json`. Key packages include:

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

See the root `composer.json` for the full dependency list.
