<?php

declare(strict_types=1);

// Run with PHP 8.4 and 8.6: php tests/smarty-mb-replace.php.
require dirname(__DIR__) . '/htdocs/xoops_lib/vendor/autoload.php';

set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$charset = Smarty\Smarty::$_CHARSET;
try {
    Smarty\Smarty::$_CHARSET = 'UTF-8';
    $cases = [
        ['猫', '犬', '猫と猫', '犬と犬', 2],
        ['🙂', '🚀', 'Hi 🙂🙂', 'Hi 🚀🚀', 2],
        ['.', '$1\\x', 'a.b.', 'a$1\\xb$1\\x', 2],
        ['/', '#', 'a/b/', 'a#b#', 2],
        ['', '-', 'abc', 'abc', 0],
        ['a', 'b', '', '', 0],
        ['a', 'b', null, '', 0],
        ['x', 'y', 'abc', 'abc', 0],
        [['猫', '犬'], ['犬', '鳥'], '猫と犬', '鳥と鳥', 3],
        [['a', 'b'], 'x', 'abc', 'xxc', 2],
        ['猫', '犬', ['猫', '猫と猫'], ['犬', '犬と犬'], 3],
    ];
    foreach ($cases as $index => [$search, $replace, $subject, $expected, $expectedCount]) {
        $count = 0;
        $actual = smarty_mb_str_replace($search, $replace, $subject, $count);
        if ($actual !== $expected || $count !== $expectedCount) {
            throw new RuntimeException('Replacement or match count differs for case ' . $index);
        }
    }

    foreach (['ISO-8859-1', 'SJIS', 'UTF-16LE'] as $encoding) {
        Smarty\Smarty::$_CHARSET = $encoding;
        $source = $encoding === 'ISO-8859-1' ? 'café café' : '猫と猫';
        $search = $encoding === 'ISO-8859-1' ? 'é' : '猫';
        $replace = $encoding === 'ISO-8859-1' ? 'è' : '犬';
        $expected = $encoding === 'ISO-8859-1' ? 'cafè cafè' : '犬と犬';
        $count = 0;
        $actual = smarty_mb_str_replace(
            mb_convert_encoding($search, $encoding, 'UTF-8'),
            mb_convert_encoding($replace, $encoding, 'UTF-8'),
            mb_convert_encoding($source, $encoding, 'UTF-8'),
            $count,
        );
        if (mb_convert_encoding($actual, 'UTF-8', $encoding) !== $expected || $count !== 2) {
            throw new RuntimeException('Replacement must preserve the Smarty charset: ' . $encoding);
        }
    }

    Smarty\Smarty::$_CHARSET = 'UTF-8';
    $extension = new Smarty\Extension\DefaultExtension();
    if ($extension->smarty_modifier_replace('猫と猫', '猫', '犬') !== '犬と犬'
        || $extension->smarty_modifier_escape('猫@example.test', 'mail') !== '猫 [AT] example [DOT] test') {
        throw new RuntimeException('The replace and mail-escape modifiers must use the fixed helper.');
    }
    echo "Smarty replacement: 11 cases, 3 encodings, and both modifier callers passed on PHP ", PHP_VERSION, "\n";
} finally {
    Smarty\Smarty::$_CHARSET = $charset;
    restore_error_handler();
}
