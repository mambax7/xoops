<?php
/*
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

namespace Xoops\Upgrade;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

use Xmf\Assert;
use FilesystemIterator;
use InvalidArgumentException;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * XOOPS Upgrade ScannerWalker
 *
 * Scan for files in specified directories with one of the specified file extensions.
 * For each matching file, invoke $this->process->inspectFile()
 *
 * @category  Xoops\Upgrade
 * @package   Xoops
 * @author    Richard Griffith <richard@geekwright.com>
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
/**
 * Scan for files with one of the specified file extensions in the specified directories.
 * For each matching file, invoke $this->process->inspectFile()
 */

class ScannerWalker
{
    /**
     * @var string[] $directories
     */
    protected $directories = [];

    /**
     * @var string[] $directories
     */

    protected $extList = [];

    /**
     * Path fragments (slash-delimited) whose presence excludes a file from the
     * scan: generated/compiled output and third-party trees that ship Smarty
     * demo syntax (e.g. `%Y` date_format, `<{php}>`) and would otherwise produce
     * false positives. Each entry is matched as a path segment, e.g. `/vendor/`.
     *
     * @var string[]
     */
    protected $skipSegments = [
        '/vendor/',
        '/node_modules/',
        '/.git/',
        '/templates_c/',
        '/caches/smarty_compile/',
    ];

    /** Files until the time limit starts again */
    private const FILES_PER_LIMIT = 200;

    private const SECONDS_PER_LIMIT = 60;

    /**
     * The files that were found, by directory: one page can check the same templates several times.
     *
     * @var array<string, list<string>>
     */
    private static $found = [];

    /** @var int files until now */
    private $files = 0;

    /**
     * @var ScannerProcess
     */
    private $process;

    /**
     * @var ScannerOutput
     */
    private $output;

    /**
     * ScannerWalker
     *
     * @param ScannerProcess $process used to examine or manipulate matching files
     * @param ScannerOutput  $output  handle output from the scanning process
     */
    public function __construct(ScannerProcess $process, ScannerOutput $output)
    {
        $this->output = $output;
        $this->output->outputStart();
        $this->process = $process;
    }

    /**
     * Add a directory to be scanned
     *
     * @param string $directory
     * @return void
     * @throws InvalidArgumentException
     */
    public function addDirectory($directory)
    {
        Assert::stringNotEmpty($directory, 'Directory must be a string value');
        Assert::directory($directory, 'Directory must be a directory');
        $this->directories[] = $directory;
    }

    /**
     * Add the folder of the modules
     *
     * Only modules are scanned. Other folders in it, such as copies that somebody
     * keeps there, are never loaded, so their templates cannot stop the upgrade.
     * Links are not followed: a repair must not write outside of the site.
     *
     * @param string $directory
     * @return list<string> names of the folders that are left out
     * @throws InvalidArgumentException
     */
    public function addModules($directory)
    {
        Assert::directory($directory, 'Directory must be a directory');
        $leftOut = [];
        foreach (new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS) as $folder) {
            if (!$folder->isDir()) {
                continue;
            }
            if (!$folder->isLink() && is_file($folder->getPathname() . '/xoops_version.php')) {
                $this->addDirectory($folder->getPathname());
            } else {
                $leftOut[] = $folder->getFilename();
            }
        }
        sort($leftOut);

        return $leftOut;
    }

    /**
     * Add a file extension to be scanned
     *
     * @param string $ext
     * @return void
     * @throws InvalidArgumentException
     */
    public function addExtension($ext)
    {
        Assert::stringNotEmpty($ext, 'Extension must be a nonempty string');
        $this->extList[] = $ext;
    }

    /**
     * Exclude any file whose path contains the given directory name.
     *
     * @param string $directory directory name to skip (e.g. 'cache')
     *
     * @return void
     * @throws InvalidArgumentException
     */
    public function addSkipDirectory($directory)
    {
        Assert::stringNotEmpty($directory, 'Skip directory must be a nonempty string');
        $this->skipSegments[] = '/' . trim(str_replace('\\', '/', $directory), '/') . '/';
    }

    /**
     * Determine whether a file path falls inside a skipped directory.
     *
     * @param string $pathname absolute file path
     *
     * @return bool
     */
    protected function isSkipped($pathname)
    {
        $normalized = str_replace('\\', '/', $pathname);
        foreach ($this->skipSegments as $segment) {
            if (str_contains($normalized, $segment)) {
                return true;
            }
        }

        return false;
    }

    /**
     * ScannerWalker::runScan() walks the directories looking for matching extensions.
     * Any matching files will be passed to the ScannerProcess specified for this instance.
     */
    public function runScan()
    {
        foreach ($this->directories as $workingDirectory) {
            foreach ($this->findFiles($workingDirectory) as $pathname) {
                $this->allowMoreTime();
                $fileInfo = new SplFileInfo($pathname);
                $this->output->addToCount('checked');
                if ($fileInfo->getSize() > 0) {
                    $this->process->inspectFile($fileInfo);
                }
            }
        }
        $this->output->outputWrapUp();
    }

    /** A site with many modules needs longer than one time limit allows. */
    private function allowMoreTime(): void
    {
        if (0 === $this->files++ % self::FILES_PER_LIMIT && function_exists('set_time_limit')) {
            @set_time_limit(self::SECONDS_PER_LIMIT);
        }
    }

    /**
     * The readable files with one of the extensions, without those in skipped directories.
     *
     * The name decides first. Whether a file is readable is a question for the
     * templates only: on Windows it takes about a millisecond, and a site can
     * have more than 100,000 images and scripts.
     *
     * @param string $directory
     * @return list<string>
     */
    private function findFiles($directory)
    {
        $key = implode('|', [$directory, implode(',', $this->extList), implode(',', $this->skipSegments)]);
        if (!isset(self::$found[$key])) {
            $filter = new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
                function (SplFileInfo $entry, $path, RecursiveDirectoryIterator $iterator): bool {
                    $this->allowMoreTime(); // for images and scripts too

                    return $iterator->hasChildren()
                        ? !$this->isSkipped($entry->getPathname() . '/')
                        : in_array($entry->getExtension(), $this->extList, true) && !$this->isSkipped($entry->getPathname());
                }
            );
            $files = [];
            foreach (new RecursiveIteratorIterator($filter) as $fileInfo) {
                if (!$fileInfo->isDir() && $fileInfo->isReadable()) {
                    $files[] = $fileInfo->getPathname();
                }
            }
            self::$found[$key] = $files;
        }

        return self::$found[$key];
    }
}
