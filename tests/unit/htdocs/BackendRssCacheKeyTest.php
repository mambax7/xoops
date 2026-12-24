<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BackendRssCacheKeyTest extends TestCase
{
    #[Test]
    public function feedUsesTheSameLocaleKeyForCacheLookupAndRendering(): void
    {
        $source = file_get_contents(XOOPS_ROOT_PATH . '/backend.php');
        self::assertStringContainsString("->context()->tag", $source);
        self::assertStringContainsString("isCached('db:system_rss.tpl', \$rssCacheId)", $source);
        self::assertStringContainsString("display('db:system_rss.tpl', \$rssCacheId)", $source);
        self::assertStringContainsString('Vary: Accept-Language, Cookie', $source);
    }

    #[Test]
    public function actualFeedReadsSeparateCachedResponsesForEachEffectiveLocale(): void
    {
        // Execute the actual entry point with only its bootstrap/template boundary stubbed.
        // Cached responses avoid loading News or touching a live XOOPS database.
        $directory = sys_get_temp_dir() . '/xoops-rss-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($directory, 0700));
        $bootstrap = <<<'PHP'
<?php
namespace Xmf\I18n {
    final class Translation {
        public static function isInitialized(): bool { return 'engine' === $GLOBALS['argv'][2]; }
        public static function getInstance(): self { return new self(); }
        public function context(): object { return (object) ['tag' => $GLOBALS['argv'][1]]; }
    }
}
namespace {
    $GLOBALS['xoopsLogger'] = (object) ['activated' => true];
    $GLOBALS['xoops'] = new class {
        public function path(string $path): string { return __DIR__ . '/template.php'; }
    };
    const XOOPS_GROUP_ANONYMOUS = 3;
    function xoops_isActiveModule(string $dirname): bool { return $dirname === getenv('RSS_TEST_ACTIVE'); }
    $xoopsConfig = ['language' => 'engine' === $argv[2] ? 'english' : $argv[1]];
    if (isset($argv[3])) {
        $GLOBALS['xoopsUser'] = new class {
            public function getGroups(): array { return explode(',', $GLOBALS['argv'][3]); }
        };
    }
}
PHP;
        $template = <<<'PHP'
<?php
class XoopsTpl {
    public int $caching = 0;
    public int $cache_lifetime = 0;
    private ?string $lookup = null;
    public function isCached(string $name, ?string $id = null): bool {
        $this->lookup = $id;
        return true;
    }
    public function display(string $name, ?string $id = null): void {
        $cache = json_decode(file_get_contents(__DIR__ . '/responses.json'), true);
        echo json_encode(['lookup' => $this->lookup, 'display' => $id, 'body' => $cache[$id] ?? 'CACHE MISS']);
    }
}
PHP;
        $responses = [];
        foreach (['en_US', 'ar', 'custom:a', 'custom_a'] as $locale) {
            $responses['rss-' . hash('sha256', $locale . '|3|')] = 'Cached XML for ' . $locale;
        }
        try {
            file_put_contents($directory . '/backend.php', file_get_contents(XOOPS_ROOT_PATH . '/backend.php'));
            file_put_contents($directory . '/mainfile.php', $bootstrap);
            file_put_contents($directory . '/template.php', $template);
            file_put_contents($directory . '/responses.json', json_encode($responses, JSON_THROW_ON_ERROR));
            $ids = [];
            foreach (['en_US' => 'engine', 'ar' => 'engine', 'custom:a' => 'legacy', 'custom_a' => 'legacy'] as $locale => $mode) {
                $process = proc_open([PHP_BINARY, '-n', $directory . '/backend.php', $locale, $mode], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                self::assertIsResource($process);
                $output = stream_get_contents($pipes[1]);
                $errors = stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                self::assertSame(0, proc_close($process), $errors);
                self::assertSame('', $errors);
                $result = json_decode($output, true, 16, JSON_THROW_ON_ERROR);
                self::assertSame($result['lookup'], $result['display']);
                self::assertSame('Cached XML for ' . $locale, $result['body']);
                $ids[] = $result['display'];
            }
            self::assertCount(4, array_unique($ids), 'Sanitization must not collapse distinct legacy locales.');
            exec(escapeshellarg(PHP_BINARY) . ' -n ' . escapeshellarg($directory . '/backend.php') . ' en_US engine 2,1', $member);
            $member = json_decode(implode('', $member), true, 16, JSON_THROW_ON_ERROR);
            self::assertSame('rss-' . hash('sha256', 'en_US|1,2|'), $member['display'], 'Members never share the copy of guests.');
            putenv('RSS_TEST_ACTIVE=publisher');
            exec(escapeshellarg(PHP_BINARY) . ' -n ' . escapeshellarg($directory . '/backend.php') . ' en_US engine 2,1', $active);
            $active = json_decode(implode('', $active), true, 16, JSON_THROW_ON_ERROR);
            self::assertSame('rss-' . hash('sha256', 'en_US|1,2|publisher'), $active['display'], 'A copy does not outlive a module that is switched off.');
        } finally {
            putenv('RSS_TEST_ACTIVE');
            foreach (['backend.php', 'mainfile.php', 'template.php', 'responses.json'] as $file) {
                if (is_file($directory . '/' . $file)) {
                    unlink($directory . '/' . $file);
                }
            }
            rmdir($directory);
        }
    }
}
