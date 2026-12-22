<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * GATE: every Xmf\I18n\* class under src/I18n must be present in the
 * optimized, authoritative composer classmap. This is the P1 autoload-refresh
 * seam (spec §4.1/§4.2) — a missed `composer dump-autoload
 * --classmap-authoritative` after adding a new engine class would otherwise
 * only surface as a class-not-found error deep in production, not here.
 */
final class ClassmapCompletenessTest extends TestCase
{
    #[Test]
    public function everyI18nSourceFileIsInTheAuthoritativeClassmap(): void
    {
        $srcRoot      = dirname(__DIR__, 5) . '/htdocs/xoops_lib/vendor/xoops/xmf/src/I18n';
        $classmapPath = dirname(__DIR__, 5) . '/htdocs/xoops_lib/vendor/composer/autoload_classmap.php';

        self::assertDirectoryExists($srcRoot);
        self::assertFileExists($classmapPath);

        $classmap = require $classmapPath;
        self::assertIsArray($classmap);

        $fqcns = $this->collectFqcns($srcRoot);
        self::assertNotEmpty($fqcns, 'Expected at least one Xmf\I18n class to scan.');

        $missing = [];
        foreach ($fqcns as $fqcn) {
            if (!array_key_exists($fqcn, $classmap)) {
                $missing[] = $fqcn;
            }
        }

        self::assertSame(
            [],
            $missing,
            "Classes missing from autoload_classmap.php (run composer dump-autoload --optimize --classmap-authoritative): "
            . implode(', ', $missing)
        );
    }

    /** @return list<string> every Xmf\I18n\... FQCN (class/interface/enum) declared under src/I18n */
    private function collectFqcns(string $srcRoot): array
    {
        $fqcns    = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($srcRoot, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ('php' !== strtolower($file->getExtension())) {
                continue;
            }

            $code = file_get_contents($file->getPathname());
            if (!is_string($code)) {
                continue;
            }

            $namespace = 'Xmf\\I18n';
            if (1 === preg_match('/^\s*namespace\s+([^;]+);/m', $code, $nsMatch)) {
                $namespace = trim($nsMatch[1]);
            }

            if (preg_match_all('/^\s*(?:final\s+|abstract\s+|readonly\s+)*(?:class|interface|enum)\s+([A-Za-z_]\w*)/m', $code, $matches)) {
                foreach ($matches[1] as $shortName) {
                    $fqcns[] = $namespace . '\\' . $shortName;
                }
            }
        }

        return $fqcns;
    }
}
