<?php

declare(strict_types=1);

use Xmf\I18n\Catalog\FallbackPolicy;
use Xmf\I18n\Locale\LocaleTag;
use Xmf\Yaml;

require dirname(__DIR__, 3) . '/xoops_lib/vendor/autoload.php';

define('XOOPS_ROOT_PATH', dirname(__DIR__, 3));
require XOOPS_ROOT_PATH . '/class/database/mysqldatabase.php';
require dirname(__DIR__) . '/class/Repository/NewsRepository.php';

final class PttnewsCapturingDatabase extends XoopsMySQLDatabase
{
    public string $lastSql = '';

    public function query(string $sql, ?int $limit = null, ?int $start = null)
    {
        $this->lastSql = $sql;

        return false;
    }

    public function quote($string)
    {
        return "'" . str_replace("'", "''", (string) $string) . "'";
    }
}

$module = dirname(__DIR__);
$languages = [
    'english' => 'en_US',
    'german'  => 'de',
    'arabic'  => 'ar',
    'french'  => 'fr',
    'spanish' => 'es',
];

$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

foreach ($languages as $folder => $locale) {
    $check(LocaleTag::normalize($folder) === $locale, "Locale mapping failed for {$folder}");
    foreach (['main.php', 'modinfo.php', 'admin.php'] as $file) {
        $check(is_file("{$module}/language/{$folder}/{$file}"), "Missing {$folder}/{$file}");
    }
}

foreach (['main.php', 'modinfo.php', 'admin.php'] as $file) {
    $catalogKeys = [];
    foreach (array_keys($languages) as $folder) {
        $source = (string) file_get_contents("{$module}/language/{$folder}/{$file}");
        preg_match_all("/define\\('([^']+)'/", $source, $matches);
        $catalogKeys[$folder] = $matches[1];
    }
    foreach (array_slice($catalogKeys, 1, null, true) as $folder => $keys) {
        sort($keys);
        $englishKeys = $catalogKeys['english'];
        sort($englishKeys);
        $check($keys === $englishKeys, "Language key mismatch in {$folder}/{$file}");
    }
}

$policy = new FallbackPolicy();
$check($policy->chain('de_AT', 'fr') === ['de_AT', 'de', 'fr', 'en_US'], 'Unexpected fallback order');

$expectedRows = [
    'pttnews_category'    => 2,
    'pttnews_category_tr' => 10,
    'pttnews_article'     => 2,
    'pttnews_article_tr'  => 10,
];
$fixtureLocales = [];
foreach ($expectedRows as $table => $expectedCount) {
    $path = "{$module}/testdata/{$table}.yml.php";
    $check(is_file($path), "Missing fixture {$table}");
    $rows = Yaml::readWrapped($path);
    $check(is_array($rows) && count($rows) === $expectedCount, "Unexpected row count for {$table}");
    foreach ($rows as $row) {
        if (isset($row['locale'])) {
            $fixtureLocales[(string) $row['locale']] = true;
        }
    }
}
$check(array_keys($fixtureLocales) === array_values($languages), 'Fixtures do not cover all locales in order');

$sql = (string) file_get_contents("{$module}/sql/mysql.sql");
$check(!str_contains(strtoupper($sql), 'FOREIGN KEY'), 'Install SQL must not contain foreign keys');
$check(!str_contains(strtoupper($sql), 'REFERENCES'), 'Install SQL must not contain references');

$manifest = (string) file_get_contents("{$module}/xoops_version.php");
$check(str_contains($manifest, "'sqlfile'"), 'Module manifest does not register mysql.sql');

$publicController = (string) file_get_contents("{$module}/class/ContentLocaleContext.php");
$check(
    str_contains($publicController, "['locale' => \$tag]"),
    'Public language links must use the module locale parameter.',
);

$db = new PttnewsCapturingDatabase();
$db->setPrefix('xoops');
$repository = new XoopsModules\Pttnews\Repository\NewsRepository($db, $policy);
$check($repository->findPublished('de_AT', 'fr') === [], 'Capturing database must return no rows');
$check(
    str_contains($db->lastSql, "FIELD(preferred.locale, 'de_AT', 'de', 'fr', 'en_US')"),
    'Repository does not preserve locale fallback priority',
);
$check(substr_count($db->lastSql, 'SELECT preferred.id') === 1, 'Repository does not select one article translation');
$check(str_contains($db->lastSql, 'WHERE a.is_published = 1'), 'Published query includes drafts');
$check(str_contains($db->lastSql, 'a.publish_at <='), 'Published query includes future articles');

echo "pttnews multilingual checks passed\n";
