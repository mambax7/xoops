<?php

declare(strict_types=1);

define('XOOPS_ROOT_PATH', dirname(__DIR__) . '/htdocs');
define('XOOPS_VERSION', 'XOOPS 2.8.0-Alpha1');
require XOOPS_ROOT_PATH . '/xoops_lib/vendor/autoload.php';
require XOOPS_ROOT_PATH . '/kernel/object.php';
$GLOBALS['xoopsModule'] = null;
require XOOPS_ROOT_PATH . '/modules/article/language/english/main.php';
require XOOPS_ROOT_PATH . '/modules/planet/language/english/main.php';
$smarty = new Smarty\Smarty();
$smarty->setLeftDelimiter('<{');
$smarty->setRightDelimiter('}>');
$smarty->setCompileDir(sys_get_temp_dir());
$files = json_decode(file_get_contents(__DIR__ . '/fixtures/article-planet-template-files.json'), true, 512, JSON_THROW_ON_ERROR);
$keys = [];
foreach ($files as $file) {
    preg_match_all('/\$smarty\.const\.((?:ARTICLE|PLANET)_MD_[A-Z0-9_]+)/', file_get_contents(dirname(__DIR__) . '/' . $file), $matches);
    foreach ($matches[1] as $key) {
        if (!defined($key)) {
            throw new RuntimeException('Missing translated template label: ' . $key);
        }
        $actual = $smarty->fetch('string:<{$smarty.const.' . $key . '}>');
        if ($actual !== (string) constant($key)) {
            throw new RuntimeException('Translated label did not render: ' . $key);
        }
        $keys[$key] = true;
    }
}
$source = file_get_contents(XOOPS_ROOT_PATH . '/modules/article/templates/article_article.tpl');
preg_match('/<\{for \$rating=10.*?<\{\/for\}>/s', $source, $matches);
$rating = $smarty->fetch('string:' . $matches[0]);
preg_match_all('/name="rate" id="rate(\d+)"/', $rating, $matches);
if ($matches[1] !== array_map('strval', range(10, 1))) {
    throw new RuntimeException('The rating control must retain all ten descending choices.');
}
echo count($keys), " translated labels and the ten-choice rating control render correctly\n";
