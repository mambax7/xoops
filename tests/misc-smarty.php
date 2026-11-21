<?php

declare(strict_types=1);

require dirname(__DIR__) . '/htdocs/xoops_lib/vendor/autoload.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$smarty = new Smarty\Smarty();
$smarty->setLeftDelimiter('<{');
$smarty->setRightDelimiter('}>');
$compileDirectory = sys_get_temp_dir() . '/xoops-misc-smarty-' . bin2hex(random_bytes(8));
mkdir($compileDirectory, 0700);
$smarty->setCompileDir($compileDirectory);
$smarty->registerPlugin('function', 'securityToken', static fn(): string => '<input name="token" value="test">');
$root = dirname(__DIR__) . '/htdocs/modules/';

set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

try {
    $membership = $root . 'membership/templates/membership_item_xpayment.tpl';
    preg_match_all('/\$smarty\.const\.([A-Z_]+)/', file_get_contents($membership), $constants);
    foreach (array_unique($constants[1]) as $constant) {
        define($constant, $constant);
    }
    $smarty->assign([
        'xoops_url' => 'https://example.test',
        'xoops_site_name' => 'Example',
        'lid' => 1,
        'package' => [
            'pid' => 3, 'currency' => 'USD', 'title' => 'Membership', 'price' => '10.00',
            'period_text' => 'One month', 'user' => ['email' => 'member@example.test', 'uname' => 'Member', 'uid' => 7],
        ],
    ]);
    $smarty->assign('xoops_isuser', true);
    $html = $smarty->fetch('file:' . $membership);
    check(str_contains($html, 'name="key" value="3|7"'), 'Authenticated purchases must retain the user ID.');
    check(!str_contains($html, 'type="text" name="drawto"'), 'Members must use their existing account details.');
    $smarty->assign('xoops_isuser', false);
    $html = $smarty->fetch('file:' . $membership);
    check(str_contains($html, 'name="key" value="3|0"'), 'Guest purchases must retain user ID zero.');
    check(str_contains($html, 'type="text" name="drawto"'), 'Guests must be able to enter billing details.');

    $smarty->assign([
        'module_title' => '', 'localize_bar' => '', 'lang_for' => '', 'lang_desc' => '',
        'lang_url' => '', 'lang_moreimgs' => '', 'portfolio_footer' => '', 'storedir' => '/images/',
        'work' => ['titulo' => 'Work', 'cliente' => '', 'desc' => '', 'url' => '', 'comentario' => '', 'imagen' => 'main.jpg'],
        'images' => ['one.jpg', 'two.jpg', 'three.jpg', 'four.jpg', 'five.jpg', 'six.jpg', 'seven.jpg', 'eight.jpg'],
    ]);
    $html = $smarty->fetch('file:' . $root . 'portfolio/templates/portfolio_view.tpl');
    check(substr_count($html, '<align="center">') === 2, 'Portfolio markers must occur every fourth image.');
    check(substr_count($html, 'rel="lightbox[roadtrip]"') === 9, 'The main image and all additional images must render.');
    $smarty->assign('images', []);
    $html = $smarty->fetch('file:' . $root . 'portfolio/templates/portfolio_view.tpl');
    check(!str_contains($html, '<align="center">'), 'An empty gallery must not emit a marker.');

    $smarty->assign(['block' => [], 'treemenu_id' => 'treemenu1234']);
    $html = $smarty->fetch('file:' . $root . 'mymenus/skins/treemenu/templates/template.tpl');
    check(substr_count($html, 'treemenu1234') === 3, 'Both tree initializers must target the rendered list ID.');

    foreach (['xpayment', 'xomnipay'] as $module) {
        $source = file_get_contents($root . $module . '/templates/xpayment_invoice.tpl');
        preg_match('/<input type="hidden" name="key"[^\r\n]+/', $source, $matches);
        $before = time();
        $html = $smarty->fetch('string:' . $matches[0]);
        preg_match('/value="(\d+)"/', $html, $key);
        check(isset($key[1]) && (int) $key[1] >= $before && (int) $key[1] <= time(), 'Invoice keys must remain timestamps.');
        check(substr_count(file_get_contents($root . $module . '/templates/xpayment_help.tpl'), md5('example')) === 2, 'Both examples must retain the original example key.');
    }

    foreach (['xaddresses_imagemanager.tpl', 'xaddresses_imagemanager2.tpl'] as $file) {
        $source = file_get_contents($root . 'xaddresses/templates/' . $file);
        preg_match('/<\{if \$language_stylesheet_url.*?<\{\/if\}>/s', $source, $matches);
        $smarty->assign('language_stylesheet_url', 'https://example.test/language/english/style.css?x=1&y=2');
        $html = $smarty->fetch('string:' . $matches[0]);
        check(str_contains($html, 'style.css?x=1&amp;y=2'), 'Language stylesheets must retain the URL and escape attributes.');
        $smarty->clearAssign('language_stylesheet_url');
        check(trim($smarty->fetch('string:' . $matches[0])) === '', 'A missing language stylesheet must emit no link.');
    }
    echo "PASS: membership, portfolio, tree menu, invoice keys, example keys, language stylesheets\n";
} finally {
    restore_error_handler();
    foreach (glob($compileDirectory . '/*') as $file) {
        unlink($file);
    }
    rmdir($compileDirectory);
}
