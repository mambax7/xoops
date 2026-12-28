<?php

declare(strict_types=1);

// Checks of tools/build-release.php that need no build: the tag mapping, the archive checks and the tar archive.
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
    'htdocs/cache/index.html',
    'htdocs/xoops_data/data/secure.php',
    'composer.json',
    'composer.lock',
    'htdocs/xoops_lib/composer.json',
    'packages/pdf-fonts/install.php',
    VENDOR . '/phpmailer/phpmailer/get_oauth_token.php',
    VENDOR . '/phpunit/phpunit/src/Framework/TestCase.php',
    VENDOR . '/xoops/xmf/tests/bootstrap.php',
    VENDOR . '/xoops/moduletools/vendor/autoload.php',
    VENDOR . '/dflydev/apache-mime-types/tests/Dflydev/ApacheMimeTypes/ParserTest.php',
    VENDOR . '/erusev/parsedown/.github/workflows/unit-tests.yaml',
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

// The tar archive has the files of the ZIP: long paths, empty files and sizes around one block of 512 bytes.
$dir   = sys_get_temp_dir() . '/xrel' . bin2hex(random_bytes(4));
$long  = 'htdocs/' . str_repeat('folder-with-a-long-name/', 5) . str_repeat('n', 90) . '.php';
$files = ['htdocs/empty.php' => '', 'htdocs/block.bin' => str_repeat("\0", 512), 'htdocs/more.bin' => str_repeat('ab', 257), $long => '<?php', 'README.md' => "Gr\u{fc}\u{df}e\n"];
$zip   = new ZipArchive();
mkdir($dir);
$zip->open("$dir/a.zip", ZipArchive::CREATE);
foreach ($files as $name => $content) {
    is_dir(dirname("$dir/$name")) || mkdir(dirname("$dir/$name"), 0777, true);
    file_put_contents("$dir/$name", $content);
    $zip->addFromString($name, $content);
}
$zip->close();
writeTarGz("$dir/a.tar.gz", $dir, array_keys($files));
$check(compareWithZip("$dir/a.tar.gz", "$dir/a.zip") === [], 'the tar archive has the files of the ZIP');

file_put_contents("$dir/README.md", 'changed');
writeTarGz("$dir/b.tar.gz", $dir, array_slice(array_keys($files), 1));
$check(compareWithZip("$dir/b.tar.gz", "$dir/a.zip") === ['has other content: README.md', 'lacks htdocs/empty.php'], 'other content and a missing file are reported');
removeTree($dir, sys_get_temp_dir());

echo count($tags), ' tag cases, ', count($planted) + 2, " archive cases; $failures failures", PHP_EOL;
exit($failures === 0 ? 0 : 1);
