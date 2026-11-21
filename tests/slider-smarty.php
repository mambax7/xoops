<?php

declare(strict_types=1);

namespace XoopsModules\Publisher {
    class Helper
    {
        public static array $items = [];
        public static array $query = [];

        public static function getInstance(): self
        {
            return new self();
        }

        public function getHandler(string $name): self
        {
            return $this;
        }

        public function getItems(...$arguments): array
        {
            self::$query = $arguments;
            return self::$items;
        }
    }
}

namespace {
    require dirname(__DIR__) . '/htdocs/xoops_lib/vendor/autoload.php';
    require dirname(__DIR__) . '/htdocs/modules/publisher/class/Constants.php';
    require dirname(__DIR__) . '/htdocs/class/smarty5/XoopsLegacyCompilerExtension.php';
    require dirname(__DIR__) . '/htdocs/class/smarty3_plugins/compiler.xoAppUrl.php';

    function slider_mtools_dependency_error(): string
    {
        return '';
    }

    function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    $temporary = sys_get_temp_dir() . '/xoops-slider-smarty-' . bin2hex(random_bytes(8));
    mkdir($temporary . '/modules/publisher/include', 0777, true);
    mkdir($temporary . '/compile');
    file_put_contents($temporary . '/modules/publisher/include/common.php', '<?php');
    define('XOOPS_ROOT_PATH', $temporary);
    define('XOOPS_URL', 'https://example.test');

    set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });

    try {
        require dirname(__DIR__) . '/htdocs/modules/slider/blocks/slider.php';
        check(slideshow_list_show([]) === ['items' => []], 'Empty Publisher results must remain empty.');

        for ($id = 1; $id <= 6; ++$id) {
            \XoopsModules\Publisher\Helper::$items[$id + 20] = new class ($id) {
                public function __construct(private int $id)
                {
                }

                public function getVar(string $name, string $format = 's'): mixed
                {
                    return match ($name) {
                        'itemid' => $this->id,
                        'title' => 'Title' . $this->id . ' "<&',
                        'body' => '<strong>Body' . $this->id . '</strong>',
                        'votes' => 0,
                    };
                }

                public function getImages(): array
                {
                    return $this->id === 1 ? ['main' => new class {
                        public function getVar(string $name): string
                        {
                            return 'article".png';
                        }
                    }] : [];
                }
            };
        }
        $block = slideshow_list_show([]);
        check(count($block['items']) === 6, 'The provider must prepare six slides.');
        check(\XoopsModules\Publisher\Helper::$query === [6, 0, [2], -1, 'datesub', 'DESC'], 'Query must select latest published articles.');
        check($block['items'][0]['image'] === XOOPS_URL . '/uploads/article".png', 'Publisher image missing.');
        check($block['items'][1]['image'] === XOOPS_URL . '/uploads/blank.gif', 'Missing image must use the blank fallback.');

        $smarty = new \Smarty\Smarty();
        $smarty->setCompileDir($temporary . '/compile');
        $smarty->setLeftDelimiter('<{');
        $smarty->setRightDelimiter('}>');
        $GLOBALS['xoops'] = new class {
            public function url(string $path): string
            {
                return XOOPS_URL . '/' . $path;
            }
        };
        $smarty->addExtension(new \Xoops\Core\Smarty\XoopsLegacyCompilerExtension(['xoappurl' => 'smarty_compiler_xoAppUrl']));
        $smarty->assign('xoops_url', XOOPS_URL);

        for ($number = 1; $number <= 10; ++$number) {
            $template = dirname(__DIR__) . '/htdocs/modules/slider/templates/blocks/slider' . $number . '.tpl';
            $smarty->assign('block', $block);
            $html = $smarty->fetch($template);
            check(str_contains($html, 'Title1'), 'Missing slide in slider' . $number);
            check(str_contains($html, 'article&quot;.png'), 'Image attribute must be escaped in slider' . $number);
            check(!str_contains($html, 'Title1 "<&'), 'Title must be escaped in slider' . $number);
            check(str_contains($html, 'Title3'), 'Third slide missing in slider' . $number);
            check(str_contains($html, 'Title6') === ($number !== 3), 'Incorrect slide limit in slider' . $number);
            check(str_contains($html, '/modules/publisher/item.php?itemid=1'), 'Article URL missing in slider' . $number);
            $smarty->assign('block', ['items' => []]);
            check(!str_contains($smarty->fetch($template), 'Title1'), 'Empty results leaked slides in slider' . $number);
        }

        echo "PASS: Slider provider and ten Smarty 5 templates (empty/populated, limits, URLs, image fallback, escaping).\n";
    } finally {
        restore_error_handler();
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temporary, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($temporary);
    }
}
