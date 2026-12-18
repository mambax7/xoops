<?php
/**
 * Shared trait for static source file analysis tests.
 *
 * Provides file resolution and content loading for tests that
 * read source files as strings rather than executing them.
 *
 * @copyright    2000-2026 XOOPS Project (https://xoops.org)
 * @license      GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package      Tests\Unit\System
 */

declare(strict_types=1);

namespace Tests\Unit\System;

trait SourceFileTestTrait
{
    /**
     * @var string The source content of the file under test
     */
    protected string $sourceContent = '';

    /**
     * @var string Resolved path to the file under test
     */
    protected string $filePath = '';

    /**
     * Read a file relative to the project containing this test suite.
     */
    protected function loadSourceFile(string $relativePath, string $skipMessage = ''): void
    {
        if ($skipMessage === '') {
            $skipMessage = basename($relativePath) . ' not found in expected locations';
        }

        $repoRoot = dirname(__DIR__, 5);
        if (!is_dir($repoRoot . '/tests') || !is_dir($repoRoot . '/htdocs')) {
            $this->fail('Expected sibling tests/ and htdocs/ directories at the project root');
        }
        $real = realpath($repoRoot . '/' . $relativePath);
        if ($real === false || !is_file($real) || !str_starts_with($real, $repoRoot . DIRECTORY_SEPARATOR)) {
            $this->fail($skipMessage);
        }
        $this->filePath = $real;

        $content = file_get_contents($this->filePath);
        $this->assertNotFalse($content, 'Failed to read source file: ' . basename($this->filePath));
        $this->sourceContent = $content;
        $this->assertNotEmpty($this->sourceContent, 'Source file should not be empty');
    }
}
