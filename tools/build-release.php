<?php

declare(strict_types=1);

/**
 * Builds the XOOPS release archives from a Git ref and the committed composer.dist.lock.
 *
 *   php tools/build-release.php --out=<empty or new directory> [--ref=<tree-ish>] [--tag=<tag>]
 *
 * --ref  what to build (default HEAD). The source is always "git archive" of this ref,
 *        never the working tree, so uncommitted and ignored files cannot reach a ZIP.
 * --tag  when given, must be the tag that XOOPS_VERSION maps to (see expectedTag()).
 *
 * Writes into --out: xoops-<version>.zip, the same files as xoops-<version>.tar.gz,
 * xoops-<version>-upgrade.zip, composer.dist.json, composer.dist.lock, PACKAGES.txt, BUILD-MANIFEST.json and SHA256SUMS.
 * Any failed step or check exits with status 1. The script never publishes anything.
 */

const VENDOR = 'htdocs/xoops_lib/vendor';

/** Files that must never be in an archive (exact entry names). */
const FORBIDDEN_FILES = [
    'htdocs/mainfile.php',
    'htdocs/cache/index.html',
    'htdocs/xoops_data/data/secure.php',
    'composer.json',
    'composer.lock',
    'htdocs/xoops_lib/composer.json',
    'htdocs/xoops_lib/composer.lock',
];

/**
 * Parts of libraries that no site needs. The upgrade wizard removes the last two from a site
 * (upgrade/upd_2.7.4-to-2.7.5/retired-vendor.php), so a new site must not bring them.
 */
const UNUSED_VENDOR = [
    'smottt/wideimage/demo',
    'smottt/wideimage/test',
    'phpmailer/phpmailer/get_oauth_token.php',
    'dflydev/apache-mime-types/tests',
    'erusev/parsedown/.github',
];

/** Files and folders (trailing slash) the runtime looks up by path. Vendor alone is not the library tree. */
const REQUIRED_ENTRIES = [
    'htdocs/Frameworks/moduleclasses/moduleadmin/moduleadmin.php',
    VENDOR . '/autoload.php',
    'htdocs/xoops_lib/composer.dist.json',
    'htdocs/xoops_lib/composer.dist.lock',
    'htdocs/xoops_lib/pdf-fonts/install.php',
    'htdocs/xoops_lib/pdf-fonts/fonts/core/helvetica.json',
    'htdocs/xoops_lib/pdf-fonts/fonts/dejavu/dejavusans.json',
    VENDOR . '/xoops/xmf/src/Request.php',
    VENDOR . '/ezyang/htmlpurifier/library/HTMLPurifier.auto.php',
    VENDOR . '/smarty/smarty/LICENSE',
    VENDOR . '/tecnickcom/tc-lib-pdf-font/target/fonts/core/helvetica.json',
    VENDOR . '/tecnickcom/tc-lib-pdf-font/target/fonts/dejavu/dejavusans.json',
    'htdocs/xoops_lib/Frameworks/',
    'htdocs/xoops_lib/modules/protector/',
    'upgrade/index.php',
    'docs/',
    'README.md',
    'LICENSE',
];

/** Left out of both archives: test code has no place on a web server. */
const EXCLUDES = ['upgrade/tests/', 'docs/00/'];

/** Left out of the upgrade archive as well: an upgrade must not touch the installer, uploads or site data. */
const UPGRADE_EXCLUDES = ['htdocs/install/', 'htdocs/uploads/', 'htdocs/xoops_data/'];

/** What the ref must have before a build starts. A release without README.md or LICENSE is not built. */
const SOURCE_FILES = ['composer.dist.json', 'composer.dist.lock', 'htdocs/mainfile.dist.php', 'upgrade/index.php', 'README.md', 'LICENSE'];

/** Copied from the repository root into both archives; CHANGELOG.md only when the ref has it. */
const ROOT_FILES = ['README.md', 'LICENSE', 'CHANGELOG.md'];

function fail(string $message): never
{
    fwrite(STDERR, "BUILD FAILED: $message\n");
    exit(1);
}

function step(string $message): void
{
    echo "== $message\n";
}

/** Runs a command, returns its output, fails the build on a non-zero exit. */
function run(string $command, ?string $cwd = null): string
{
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => STDERR], $pipes, $cwd);
    if (!is_resource($process)) {
        fail("cannot start: $command");
    }
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $status = proc_close($process);
    if ($status !== 0) {
        fail("exit $status from: $command");
    }

    return (string) $output;
}

/** 'XOOPS 2.8.0-Alpha1' gives 'v2.8.0-alpha1'. */
function expectedTag(string $xoopsVersion): string
{
    return 'v' . strtolower(preg_replace('/^XOOPS\s+/', '', trim($xoopsVersion)));
}

/** True when $path is $base or inside it. Both must exist. */
function isInside(string $path, string $base): bool
{
    $path = realpath($path);
    $base = realpath($base);

    return $path !== false && $base !== false
        && ($path === $base || str_starts_with($path, $base . DIRECTORY_SEPARATOR));
}

function removeTree(string $path, string $base): void
{
    if (!file_exists($path)) {
        return;
    }
    if (!isInside($path, $base) || realpath($path) === realpath($base)) {
        fail("refusing to delete outside the build directory: $path");
    }
    if (is_file($path) || is_link($path)) {
        unlink($path) || fail("cannot delete $path");

        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $ok = ($item->isDir() && !$item->isLink()) ? rmdir($item->getPathname()) : unlink($item->getPathname());
        $ok || fail('cannot delete ' . $item->getPathname());
    }
    rmdir($path) || fail("cannot delete $path");
}

/**
 * Entry names (forward slashes, relative to $staging) of every file under $staging/$dir.
 * A symlink fails the build: ZipArchive would store a copy of its target, which may lie
 * outside the tree, and the archives must unpack the same on hosts without symlinks.
 *
 * @return list<string>
 */
function listFiles(string $staging, string $dir): array
{
    $names = [];
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator("$staging/$dir", FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($items as $item) {
        $name = str_replace('\\', '/', substr($item->getPathname(), strlen($staging) + 1));
        if ($item->isLink()) {
            fail("symlink in the release tree: $name");
        }
        if ($item->isFile()) {
            $names[] = $name;
        }
    }
    sort($names);

    return $names;
}

/**
 * The manifest for site owners who add their own libraries: the production packages of this
 * release, for use inside xoops_lib. Copied to composer.json there, an upgrade never touches it.
 */
function writeSiteManifest(string $staging): void
{
    $manifest = json_decode((string) file_get_contents("$staging/composer.json"), true, 512, JSON_THROW_ON_ERROR);
    $manifest['name'] = 'xoops/libraries';
    $manifest['description'] = 'Libraries of this XOOPS release. Copy to composer.json before you change it.';
    $helper = str_replace('htdocs/xoops_lib/', '', $manifest['scripts']['remove-phpmailer-oauth-helper']);
    $manifest['scripts'] = [
        'remove-phpmailer-oauth-helper' => $helper,
        'install-pdf-fonts' => '@php pdf-fonts/install.php',
        'post-install-cmd' => ['@remove-phpmailer-oauth-helper', '@install-pdf-fonts'],
        'post-update-cmd' => ['@remove-phpmailer-oauth-helper', '@install-pdf-fonts'],
    ];
    unset($manifest['require-dev'], $manifest['config']['vendor-dir'], $manifest['config']['allow-plugins']);

    // Composer on a site replaces the font package, whose own copy has no fonts.
    rename("$staging/packages/pdf-fonts", "$staging/htdocs/xoops_lib/pdf-fonts") || fail('cannot place the PDF fonts');

    $work = "$staging/site-manifest";
    mkdir($work) || fail("cannot create $work");
    $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    // Without the development packages, whose alpha versions the site manifest would refuse.
    $lock = json_decode((string) file_get_contents("$staging/composer.lock"), false, 512, JSON_THROW_ON_ERROR);
    $lock->{'packages-dev'} = [];
    $lock->{'stability-flags'} = new stdClass();
    $lockJson = json_encode($lock, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    (file_put_contents("$work/composer.json", $json . "\n") && file_put_contents("$work/composer.lock", $lockJson . "\n"))
        || fail('cannot write the site manifest');
    // Renews the hash of the lock; no version changes.
    run('composer update --lock --no-install --no-scripts --no-interaction --no-progress', $work);
    run('composer validate --strict --no-check-publish', $work);
    $versions = static function (string $file): array {
        $lock = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

        return array_column($lock['packages'], 'version', 'name');
    };
    $versions("$work/composer.lock") === $versions("$staging/composer.lock")
        || fail('the site manifest locks other versions than the release');
    foreach (['json', 'lock'] as $type) {
        rename("$work/composer.$type", "$staging/htdocs/xoops_lib/composer.dist.$type") || fail('cannot place the site manifest');
    }
    removeTree($work, $staging);
}

/** @param list<string> $names */
function writeZip(string $zipPath, string $staging, array $names): void
{
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
        fail("cannot create $zipPath");
    }
    foreach ($names as $name) {
        $zip->addFile("$staging/$name", $name) || fail("cannot add $name");
    }
    $zip->close() || fail("cannot write $zipPath");
}

/** The header of one file in a tar archive (POSIX ustar): owner root, readable for everybody. */
function tarHeader(string $name, int $size, int $time): string
{
    $prefix = '';
    $short  = $name;
    if (strlen($name) > 100) {
        // The format has 100 bytes for the end of a path and 155 for its beginning.
        $slash = strpos($name, '/', strlen($name) - 101);
        if ($slash === false || $slash > 155) {
            fail("path too long for a tar archive: $name");
        }
        $prefix = substr($name, 0, $slash);
        $short  = substr($name, $slash + 1);
    }
    $header = pack(
        'a100a8a8a8a12a12a8a1a100a6a2a32a32a8a8a155a12',
        $short,
        '0000644',
        '0000000',
        '0000000',
        sprintf('%011o', $size),
        sprintf('%011o', $time),
        '        ',
        '0',
        '',
        'ustar',
        '00',
        'root',
        'root',
        '0000000',
        '0000000',
        $prefix,
        ''
    );

    return substr_replace($header, sprintf("%06o\0 ", array_sum(unpack('C*', $header))), 148, 8);
}

/**
 * Written here and not with the tar command, so that a build on Windows and one on Linux give the
 * same archive, without the user and the rights of the build machine.
 *
 * @param list<string> $names
 */
function writeTarGz(string $tarPath, string $staging, array $names): void
{
    file_exists($tarPath) && fail("exists already: $tarPath");
    $tar = gzopen($tarPath, 'wb9') ?: fail("cannot create $tarPath");
    $put = static function (string $data) use ($tar, $tarPath): void {
        gzwrite($tar, $data) === strlen($data) || fail("cannot write $tarPath");
    };
    foreach ($names as $name) {
        $content = file_get_contents("$staging/$name");
        if ($content === false) {
            fail("cannot read $name");
        }
        $put(tarHeader($name, strlen($content), (int) filemtime("$staging/$name")));
        $content === '' || $put($content . str_repeat("\0", (512 - strlen($content) % 512) % 512));
    }
    $put(str_repeat("\0", 1024));
    gzclose($tar) || fail("cannot write $tarPath");
}

/**
 * Reads the tar archive back and compares it with the ZIP: the same names, each with the same content.
 *
 * @return list<string> problems found
 */
function compareWithZip(string $tarPath, string $zipPath): array
{
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
        return ["cannot reopen $zipPath"];
    }
    $expected = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $expected[$zip->getNameIndex($i)] = true;
    }

    $problems = [];
    $root     = 'phar://' . str_replace('\\', '/', (string) realpath($tarPath)) . '/';
    $files    = new RecursiveIteratorIterator(new PharData($tarPath));
    foreach ($files as $file) {
        $name = substr(str_replace('\\', '/', $file->getPathname()), strlen($root));
        if (!isset($expected[$name])) {
            $problems[] = "has a file that the ZIP does not have: $name";
        } elseif ($file->getContent() !== $zip->getFromName($name)) {
            $problems[] = "has other content: $name";
        }
        unset($expected[$name]);
    }
    $zip->close();
    foreach (array_keys($expected) as $name) {
        $problems[] = "lacks $name";
    }

    return array_slice($problems, 0, 20);
}

/**
 * Reads the finished archive back and checks what is really in it.
 *
 * @param list<string> $devPackages names from the lock's packages-dev
 * @return list<string> problems found
 */
function checkArchive(string $zipPath, array $devPackages): array
{
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
        return ["cannot reopen $zipPath"];
    }
    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[$zip->getNameIndex($i)] = true;
    }
    $zip->close();

    $problems = [];
    foreach (FORBIDDEN_FILES as $file) {
        isset($names[$file]) && $problems[] = "contains $file";
    }
    $devPrefixes = array_map(static fn (string $package): string => VENDOR . "/$package/", $devPackages);
    foreach (array_keys($names) as $name) {
        if (str_starts_with($name, 'packages/') || str_starts_with($name, 'htdocs/xoops_lib/packages/')) {
            $problems[] = "contains a package source: $name";
        } elseif (basename($name) === 'get_oauth_token.php') {
            $problems[] = "contains $name";
        } elseif (preg_match('~^' . VENDOR . '/xoops/[^/]+/(tests|vendor)/~', $name)) {
            $problems[] = "contains a package's tests or its own vendor: $name";
        } elseif (array_filter(UNUSED_VENDOR, static fn (string $path): bool => str_starts_with("$name/", VENDOR . "/$path/"))) {
            $problems[] = "contains a part of a library that no site needs: $name";
        } else {
            foreach ($devPrefixes as $prefix) {
                str_starts_with($name, $prefix) && $problems[] = "contains a development package: $name";
            }
        }
    }
    foreach (REQUIRED_ENTRIES as $entry) {
        $found = str_ends_with($entry, '/')
            ? (bool) array_filter(array_keys($names), static fn (string $name): bool => str_starts_with($name, $entry))
            : isset($names[$entry]);
        $found || $problems[] = "lacks $entry";
    }

    // Every font that the release brings must also be installed.
    foreach (array_keys($names) as $name) {
        $font = 'htdocs/xoops_lib/pdf-fonts/fonts/';
        if (str_starts_with($name, $font) && !isset($names[VENDOR . '/tecnickcom/tc-lib-pdf-font/target/fonts/' . substr($name, strlen($font))])) {
            $problems[] = "does not install $name";
        }
    }

    // The first twenty are enough to see what went wrong.
    return array_slice($problems, 0, 20);
}

function main(): void
{
    $options = getopt('', ['out:', 'ref:', 'tag:']);
    $out = $options['out'] ?? fail('usage: php tools/build-release.php --out=<dir> [--ref=<tree-ish>] [--tag=<tag>]');
    $ref = $options['ref'] ?? 'HEAD';
    $tag = $options['tag'] ?? null;
    $root = dirname(__DIR__);
    foreach (['zip', 'zlib', 'Phar'] as $extension) {
        extension_loaded($extension) || fail("the PHP extension $extension is required");
    }

    step("Version gate ($ref)");
    // Resolved once: a branch name can move while the build runs, and the version gate, the archive
    // and the manifest must describe one snapshot. A bare tree (for example "git write-tree" of the
    // index) has no commit to record.
    $commit = trim((string) shell_exec('git -C ' . escapeshellarg($root) . ' rev-parse --verify --quiet '
        . escapeshellarg($ref . '^{commit}')));
    $object = $commit !== '' ? $commit : trim(run('git rev-parse --verify ' . escapeshellarg($ref . '^{tree}'), $root));
    $refArg = escapeshellarg($object);
    $versionFile = run('git show ' . escapeshellarg("$object:htdocs/include/version.php"), $root);
    preg_match("/define\\('XOOPS_VERSION',\\s*'([^']+)'\\)/", $versionFile, $match)
        || fail('XOOPS_VERSION not found in htdocs/include/version.php');
    $expected = expectedTag($match[1]);
    if ($tag !== null && $tag !== $expected) {
        fail("tag $tag does not match XOOPS_VERSION '{$match[1]}', which maps to $expected");
    }
    $version = substr($expected, 1);
    // Without its list of texts, this version refuses every language pack.
    $number    = preg_replace('/^XOOPS\s+/', '', $match[1]);
    $contracts = 'htdocs/class/language/contracts/';
    $folder    = json_decode(run('git show ' . escapeshellarg("$object:{$contracts}versions.json"), $root), true)[$number] ?? $number;
    '' !== trim(run('git ls-tree ' . $refArg . ' ' . escapeshellarg("$contracts$folder/required-constants.json"), $root))
        || fail("no list of texts for $number: add it to {$contracts}versions.json");
    echo "   {$match[1]} -> $expected\n";

    step('Staging from git archive');
    if (is_dir($out) && (new FilesystemIterator($out))->valid()) {
        fail("output directory is not empty: $out");
    }
    is_dir($out) || mkdir($out, 0777, true) || fail("cannot create $out");
    $out = realpath($out);
    $staging = $out . DIRECTORY_SEPARATOR . 'staging';
    mkdir($staging) || fail("cannot create $staging");
    // ZipArchive::extractTo() would write a symbolic link as a regular file that holds the target path.
    if (preg_match('/^120000 /m', run("git ls-tree -r $refArg", $root))) {
        fail('the ref tracks a symbolic link; a release archive cannot carry one');
    }
    $sourceZip = $out . DIRECTORY_SEPARATOR . 'source.zip';
    // autocrlf off: a build on Windows must not turn the line endings of every text file into CRLF.
    run('git -c core.autocrlf=false archive --format=zip -0 -o ' . escapeshellarg($sourceZip) . " $refArg", $root);
    $source = new ZipArchive();
    ($source->open($sourceZip, ZipArchive::RDONLY) === true && $source->extractTo($staging))
        || fail('cannot unpack the git archive');
    $source->close();
    unlink($sourceZip);
    foreach (SOURCE_FILES as $needed) {
        is_file("$staging/$needed") || fail("the ref has no $needed (check .gitattributes export-ignore)");
    }
    if (file_exists("$staging/" . VENDOR)) {
        fail(VENDOR . ' is tracked in this ref. Untrack it; Composer does not delete files it does not own.');
    }

    foreach (['json', 'lock'] as $type) {
        copy("$staging/composer.dist.$type", "$staging/composer.$type") || fail("cannot copy composer.dist.$type");
    }
    putenv('COMPOSER'); // the build has its own copy

    step('Composer install from the lock, production packages only');
    run('composer install --no-dev --prefer-dist --optimize-autoloader --classmap-authoritative'
        . ' --no-interaction --no-progress', $staging);
    run('composer check-platform-reqs --no-dev', $staging);
    run('composer audit --no-dev', $staging);

    step('Manifest for site owners');
    writeSiteManifest($staging);

    step('Cleanup of files no site needs');
    foreach (UNUSED_VENDOR as $path) {
        removeTree("$staging/" . VENDOR . "/$path", $staging);
    }

    step('Autoload smoke');
    $smoke = run(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg(
        "require 'htdocs/xoops_lib/vendor/autoload.php'; new Smarty\\Smarty();"
        . " echo class_exists('Xmf\\\\Request') ? 'ok' : 'missing';"
    ), $staging);
    trim($smoke) === 'ok' || fail("autoload smoke printed '$smoke'");

    step('Credits and provenance');
    $licenses = json_decode(run('composer licenses --no-dev --format=json', $staging), true, 512, JSON_THROW_ON_ERROR);
    $credits = "XOOPS $version includes the following third-party packages.\n\n";
    foreach ($licenses['dependencies'] as $name => $package) {
        $credits .= sprintf("%-45s %-12s %s\n", $name, $package['version'], implode(', ', $package['license']));
    }
    file_put_contents("$staging/CREDITS.txt", $credits) || fail('cannot write CREDITS.txt');
    file_put_contents("$out/PACKAGES.txt", run('composer show --locked --no-dev', $staging))
        || fail('cannot write PACKAGES.txt');
    copy("$staging/composer.dist.json", "$out/composer.dist.json") || fail('cannot copy composer.dist.json');
    copy("$staging/composer.dist.lock", "$out/composer.dist.lock") || fail('cannot copy composer.dist.lock');
    $lock = json_decode((string) file_get_contents("$staging/composer.lock"), true, 512, JSON_THROW_ON_ERROR);
    $devPackages = array_column($lock['packages-dev'] ?? [], 'name');
    file_put_contents("$out/BUILD-MANIFEST.json", json_encode([
        'version' => $version,
        'tag' => $tag,
        'ref' => $ref,
        'commit' => $commit !== '' ? $commit : null,
        'composer_lock_sha256' => hash_file('sha256', "$staging/composer.lock"),
        'composer' => trim(run('composer --version --no-ansi', $staging)),
        'php' => PHP_VERSION,
        'built' => gmdate('c'),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n") || fail('cannot write BUILD-MANIFEST.json');

    step('Packaging');
    $rootFiles = array_values(array_filter(ROOT_FILES, static fn (string $file): bool => is_file("$staging/$file")));
    /** @var callable(list<string>, list<string>): list<string> $without names not under any of the prefixes */
    $without = static fn (array $names, array $prefixes): array => array_values(array_filter(
        $names,
        static fn (string $name): bool => !array_filter(
            $prefixes,
            static fn (string $prefix): bool => str_starts_with($name, $prefix)
        )
    ));
    $full = $without(
        array_merge(listFiles($staging, 'htdocs'), listFiles($staging, 'upgrade'), listFiles($staging, 'docs'), $rootFiles, ['CREDITS.txt']),
        EXCLUDES
    );
    $upgrade = $without($full, UPGRADE_EXCLUDES);
    $archives = ["xoops-$version.zip" => $full, "xoops-$version-upgrade.zip" => $upgrade];
    foreach ($archives as $file => $names) {
        writeZip("$out/$file", $staging, $names);
        printf("   %s: %d files, %.1f MB\n", $file, count($names), filesize("$out/$file") / 1048576);
    }
    $tarFile = "xoops-$version.tar.gz";
    writeTarGz("$out/$tarFile", $staging, $full);
    printf("   %s: %d files, %.1f MB\n", $tarFile, count($full), filesize("$out/$tarFile") / 1048576);

    step('Archive checks');
    foreach (array_keys($archives) as $file) {
        if ($problems = checkArchive("$out/$file", $devPackages)) {
            fail("$file: " . implode("\n   ", $problems));
        }
    }
    if ($problems = compareWithZip("$out/$tarFile", "$out/xoops-$version.zip")) {
        fail("$tarFile: " . implode("\n   ", $problems));
    }

    $sums = '';
    foreach ([...array_keys($archives), $tarFile, 'composer.dist.json', 'composer.dist.lock', 'PACKAGES.txt', 'BUILD-MANIFEST.json'] as $file) {
        $sums .= hash_file('sha256', "$out/$file") . "  $file\n";
    }
    file_put_contents("$out/SHA256SUMS", $sums) || fail('cannot write SHA256SUMS');
    removeTree($staging, $out);

    step("Done: $out");
    echo $sums;
}

// Lets tests/build-release-tag.php load the functions without starting a build: an included file
// has a caller. SCRIPT_FILENAME is no guide, a tool in auto_prepend_file can overwrite it.
if (debug_backtrace() === []) {
    main();
}
