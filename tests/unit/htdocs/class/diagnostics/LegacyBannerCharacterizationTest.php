<?php

declare(strict_types=1);

namespace Xoops\Diagnostics\Tests;

require_once dirname(__DIR__, 4) . '/support/diagnostics/bootstrap.php';

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Xoops\Diagnostics\CheckRegistry;
use Xoops\Diagnostics\Collector;
use Xoops\Diagnostics\Context;
use Xoops\Diagnostics\Render\LegacyBannerRenderer;
use Xoops\Diagnostics\RequestInfo;

/**
 * Proves that the dashboard warnings rendered from findings are byte-identical
 * to what admin.php printed before the checks moved into the collector.
 *
 * legacy() is the old block from admin.php, line for line. The only edits are
 * the ones needed to run it against a fake server: constants and
 * $_SERVER['DOCUMENT_ROOT'] come from the Context, and is_writable()/glob() go
 * through the probe. Delete this test and legacy() one release after the switch.
 */
final class LegacyBannerCharacterizationTest extends TestCase
{
    private static function legacy(Context $c): string
    {
        $XOOPS_ROOT_PATH    = $c->rootPath;
        $XOOPS_PATH         = $c->libPath;
        $XOOPS_VAR_PATH     = $c->varPath;
        $XOOPS_CACHE_PATH   = $c->varPath . '/caches/xoops_cache';
        $XOOPS_UPLOAD_PATH  = $c->rootPath . '/uploads';
        $XOOPS_COMPILE_PATH = $c->varPath . '/caches/smarty_compile';
        $DOCUMENT_ROOT      = $c->request->documentRoot;
        $PHP_VERSION        = $c->php->version();

        ob_start();
        // recommend the lowest security supported version at time of XOOPS release
        // The one intended difference to the block admin.php had: it said 8.2.0,
        // the minimum of XOOPS 2.7. XOOPS 2.8 requires PHP 8.4.
        $minRecommendedPHP = '8.4.0';
        if (version_compare($PHP_VERSION, $minRecommendedPHP) < 0) {
            xoops_error(sprintf(_AD_WARNING_OLD_PHP, $minRecommendedPHP));
            echo '<br>';
        }

        $installDirs = $c->files->directoriesMatching($XOOPS_ROOT_PATH . '/install*');
        if (!empty($installDirs)) {
            foreach ($installDirs as $installDir) {
                xoops_error(sprintf(_AD_WARNINGINSTALL, $installDir));
                echo '<br>';
            }
        }

        if ($c->files->isWritable($XOOPS_ROOT_PATH . '/mainfile.php')) {
            xoops_error(sprintf(_AD_WARNINGWRITEABLE, $XOOPS_ROOT_PATH . '/mainfile.php'));
            echo '<br>';
        }
        // ###### Output warn messages for correct functionality  ######
        if (!$c->files->isWritable($XOOPS_CACHE_PATH)) {
            xoops_error(sprintf(_AD_WARNINGNOTWRITEABLE, $XOOPS_CACHE_PATH));
            echo '<br>';
        }
        if (!$c->files->isWritable($XOOPS_UPLOAD_PATH)) {
            xoops_error(sprintf(_AD_WARNINGNOTWRITEABLE, $XOOPS_UPLOAD_PATH));
            echo '<br>';
        }
        if (!$c->files->isWritable($XOOPS_COMPILE_PATH)) {
            xoops_error(sprintf(_AD_WARNINGNOTWRITEABLE, $XOOPS_COMPILE_PATH));
            echo '<br>';
        }

        //www fits inside www_private, lets add a trailing slash to make sure it doesn't
        if (strpos($XOOPS_PATH . '/', $XOOPS_ROOT_PATH . '/') !== false || strpos($XOOPS_PATH . '/', $DOCUMENT_ROOT . '/') !== false) {
            xoops_error(sprintf(_AD_WARNINGXOOPSLIBINSIDE, $XOOPS_PATH));
            echo '<br>';
        }

        if (strpos($XOOPS_VAR_PATH . '/', $XOOPS_ROOT_PATH . '/') !== false || strpos($XOOPS_VAR_PATH . '/', $DOCUMENT_ROOT . '/') !== false) {
            xoops_error(sprintf(_AD_WARNINGXOOPSLIBINSIDE, $XOOPS_VAR_PATH));
            echo '<br>';
        }

        return (string) ob_get_clean();
    }

    private static function fromFindings(Context $context): string
    {
        return (new LegacyBannerRenderer())->render(
            (new Collector())->run($context, CheckRegistry::legacyBannerChecks($context))
        );
    }

    /** @return iterable<string, array{Context}> */
    public static function servers(): iterable
    {
        $root  = Contexts::ROOT;
        $paths = [
            'outside'         => '/srv/site/private',
            'inside root'     => $root . '/private',
            'inside docroot'  => '/var/www/private',
            // The legacy strpos() matches anywhere in the string, not only at its start.
            'docroot mid-path' => '/mnt/backup/var/www/private',
        ];
        foreach (['8.3.30', '8.4.0', '8.5.2'] as $php) {
            foreach ([[], [$root . '/install'], [$root . '/install', $root . '/install_old']] as $installDirs) {
                for ($bits = 0; $bits < 16; ++$bits) {
                    foreach ($paths as $libCase => $libBase) {
                        foreach ($paths as $dataCase => $dataBase) {
                            $data     = $dataBase . '/xoops_data';
                            $lib      = $libBase . '/xoops_lib';
                            $writable = array_keys(array_filter([
                                $root . '/mainfile.php'          => (bool) ($bits & 1),
                                $data . '/caches/xoops_cache'    => (bool) ($bits & 2),
                                $root . '/uploads'               => (bool) ($bits & 4),
                                $data . '/caches/smarty_compile' => (bool) ($bits & 8),
                            ]));
                            $name = sprintf('php %s, %d install, bits %d, lib %s, data %s', $php, count($installDirs), $bits, $libCase, $dataCase);
                            yield $name => [Contexts::make([
                                'libPath' => $lib,
                                'varPath' => $data,
                                'request' => new RequestInfo('https', 'example.org', '/var/www'),
                                'php'     => new FakePhp($php),
                                'files'   => new FakeFilesystem($writable, [$root . '/install*' => $installDirs]),
                            ])];
                        }
                    }
                }
            }
        }
    }

    #[DataProvider('servers')]
    public function testBannersAreUnchanged(Context $context): void
    {
        self::assertSame(self::legacy($context), self::fromFindings($context));
    }

    public function testEverythingWrongKeepsTheOriginalOrder(): void
    {
        $root    = Contexts::ROOT;
        $context = Contexts::make([
            'libPath' => $root . '/xoops_lib',
            'varPath' => $root . '/xoops_data',
            'php'     => new FakePhp('7.4.33'),
            'files'   => new FakeFilesystem([$root . '/mainfile.php'], [$root . '/install*' => [$root . '/install']]),
        ]);
        $html = self::fromFindings($context);

        self::assertSame(self::legacy($context), $html);
        self::assertSame(8, substr_count($html, '<div class="errorMsg">'));
        self::assertLessThan(strpos($html, 'Directory'), strpos($html, 'newer version of PHP'));
        self::assertLessThan(strpos($html, 'DocumentRoot'), strpos($html, 'not writeable'));
    }

    public function testACleanServerPrintsNothing(): void
    {
        $writable = [
            '/srv/site/xoops_data/caches/xoops_cache',
            Contexts::ROOT . '/uploads',
            '/srv/site/xoops_data/caches/smarty_compile',
        ];
        $context = Contexts::make(['files' => new FakeFilesystem($writable), 'request' => new RequestInfo('https', 'example.org', '/var/www')]);

        self::assertSame('', self::legacy($context));
        self::assertSame('', self::fromFindings($context));
    }
}
