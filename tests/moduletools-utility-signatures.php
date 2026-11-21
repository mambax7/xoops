<?php

declare(strict_types=1);

// Compile the real class declarations against ModuleTools, without executing module startup code.
// Requires the development install (composer install at the repository root): nikic/php-parser is a dev dependency.
define('XOOPS_ROOT_PATH', dirname(__DIR__) . '/htdocs');
require XOOPS_ROOT_PATH . '/xoops_lib/vendor/autoload.php';
require XOOPS_ROOT_PATH . '/kernel/object.php';
$parser = (new PhpParser\ParserFactory())->createForNewestSupportedVersion();
$printer = new PhpParser\PrettyPrinter\Standard();
$finder = new PhpParser\NodeFinder();
$modules = json_decode(file_get_contents(__DIR__ . '/fixtures/moduletools-consumers.json'), true, 512, JSON_THROW_ON_ERROR);
$count = 0;
foreach ($modules as $dirname) {
    $path = XOOPS_ROOT_PATH . '/modules/' . $dirname . '/class/Utility.php';
    if (!is_file($path)) {
        continue;
    }
    foreach ($parser->parse(file_get_contents($path)) as $node) {
        if (!$node instanceof PhpParser\Node\Stmt\Namespace_) {
            continue;
        }
        $classes = $finder->findInstanceOf($node->stmts, PhpParser\Node\Stmt\Class_::class);
        $imports = array_values(array_filter($node->stmts, static fn ($statement): bool =>
            $statement instanceof PhpParser\Node\Stmt\Use_
            || $statement instanceof PhpParser\Node\Stmt\GroupUse
        ));
        $node->stmts = array_merge($imports, array_values(array_filter($classes,
            static fn ($class): bool => $class->name?->toString() === 'Utility',
        )));
        eval($printer->prettyPrint([$node]));
        $class = $node->name->toString() . '\\Utility';
        if (!class_exists($class, false)) {
            throw new RuntimeException('Utility declaration missing: ' . $dirname);
        }
        if (in_array($dirname, ['alumni', 'uhqradio'], true)) {
            $methods = ['checkVerXoops', 'checkVerPhp'];
            if ($dirname === 'alumni') {
                $methods[] = 'checkVerModule';
            }
            foreach ($methods as $method) {
                if (!method_exists($class, $method)) {
                    throw new RuntimeException("Public method missing: $class::$method");
                }
            }
        }
        ++$count;
    }
}
$helper = new class extends Xmf\Module\Helper {
    public function __construct() {}
    public function getModule()
    {
        return false;
    }
};
if (XoopsModules\Alumni\Utility::checkVerModule($helper, 'unsupported') !== null) {
    throw new RuntimeException('Alumni updater must preserve its nullable result contract.');
}
echo $count, " consumer Utility classes have compatible inherited signatures\n";
