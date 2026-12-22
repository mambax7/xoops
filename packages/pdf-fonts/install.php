<?php

declare(strict_types=1);

/**
 * Copies the generated PDF fonts into the installed tc-lib-pdf-font package.
 *
 * The package ships without font data, and TCPDF 7 cannot write text without it. XOOPS 2.7 keeps
 * the generated files in its tracked vendor folder; from 2.8 on that folder is built by Composer,
 * so they live here and Composer runs this script after every install or update.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

$source  = __DIR__ . '/fonts';
$package = dirname(__DIR__, 2) . '/htdocs/xoops_lib/vendor/tecnickcom/tc-lib-pdf-font';

if (!is_dir($package)) {
    fwrite(STDERR, "tecnickcom/tc-lib-pdf-font is not installed, PDF fonts not copied.\n");
    exit(1);
}

$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
$count = 0;
foreach ($files as $file) {
    $target = $package . '/target/fonts/' . str_replace('\\', '/', substr($file->getPathname(), strlen($source) + 1));
    if ((!is_dir(dirname($target)) && !mkdir(dirname($target), 0755, true)) || !copy($file->getPathname(), $target)) {
        fwrite(STDERR, "Could not copy {$file->getFilename()}.\n");
        exit(1);
    }
    ++$count;
}
echo "Copied $count PDF font files.\n";
