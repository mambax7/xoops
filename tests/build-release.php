<?php

declare(strict_types=1);

// Checks of tools/build-release.php that need no build: the tag mapping and the archive checks.
require dirname(__DIR__) . '/tools/build-release.php';

$failures = 0;
$check = static function (bool $ok, string $what) use (&$failures): void {
    if (!$ok) {
        $failures++;
        echo "FAIL: $what", PHP_EOL;
    }
};

// A tag is accepted only when it is the one XOOPS_VERSION maps to.
$tags = [
    ['XOOPS 2.8.0-Alpha1', 'v2.8.0-alpha1', true],
    ['XOOPS 2.8.0-Alpha1', 'v2.8.0', false],
    ['XOOPS 2.8.0-Alpha1', 'v2.8.0-Alpha1', false],
    ['XOOPS 2.8.0', 'v2.8.0', true],
    ['XOOPS 2.8.1-RC2', 'v2.8.1-rc2', true],
];
foreach ($tags as [$version, $tag, $matches]) {
    $check((expectedTag($version) === $tag) === $matches, "'$version' against tag $tag");
}

// An archive with everything required passes; each planted entry is reported.
$makeZip = static function (array $extra): string {
    $path = tempnam(sys_get_temp_dir(), 'xrel');
    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::OVERWRITE);
    $required = array_map(
        static fn (string $entry): string => str_ends_with($entry, '/') ? $entry . 'index.php' : $entry,
        REQUIRED_ENTRIES
    );
    foreach ([...$required, ...$extra] as $name) {
        $zip->addFromString($name, 'x');
    }
    $zip->close();

    return $path;
};
$clean = $makeZip(['htdocs/index.php', 'htdocs/mainfile.dist.php', 'CREDITS.txt']);
$check(checkArchive($clean, ['phpunit/phpunit']) === [], 'a complete archive has no problems');
unlink($clean);

$planted = [
    'htdocs/mainfile.php',
    'htdocs/xoops_data/data/secure.php',
    'composer.json',
    'composer.lock',
    'htdocs/xoops_lib/composer.json',
    'packages/pdf-fonts/install.php',
    VENDOR . '/phpmailer/phpmailer/get_oauth_token.php',
    VENDOR . '/phpunit/phpunit/src/Framework/TestCase.php',
    VENDOR . '/xoops/xmf/tests/bootstrap.php',
    VENDOR . '/xoops/moduletools/vendor/autoload.php',
];
foreach ($planted as $entry) {
    $zip = $makeZip([$entry]);
    $problems = checkArchive($zip, ['phpunit/phpunit']);
    unlink($zip);
    $check(count($problems) === 1 && str_contains($problems[0], $entry), "planted $entry is reported");
}

// A required file that is missing is reported by name.
$path = tempnam(sys_get_temp_dir(), 'xrel');
$zip = new ZipArchive();
$zip->open($path, ZipArchive::OVERWRITE);
$zip->addFromString('htdocs/index.php', 'x');
$zip->close();
$check(count(checkArchive($path, [])) === count(REQUIRED_ENTRIES), 'every missing required entry is reported');
unlink($path);

echo count($tags), ' tag cases, ', count($planted) + 2, " archive cases; $failures failures", PHP_EOL;
exit($failures === 0 ? 0 : 1);
