<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Common;

use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\ModuleTools\Internal\PathContainment;

/** The upload directories declared by a module, with the shared admin actions. */
final class ConfiguredUploadFolders
{
    /** @var list<string> */
    private array $paths = [];

    public function __construct(string $moduleRoot)
    {
        if (!is_file($moduleRoot . '/config/config.php')) {
            return;
        }
        $root = rtrim(XOOPS_UPLOAD_PATH, '/\\');
        $canonicalRoot = realpath(XOOPS_UPLOAD_PATH);
        if ($canonicalRoot === false) {
            return;
        }

        foreach ((new Configurator($moduleRoot))->uploadFolders as $path) {
            if (
                !is_string($path)
                || !PathContainment::isInside($path, $root)
                || !PathContainment::isAllowedPath($path, $root)
            ) {
                continue;
            }

            $resolved = realpath($path);
            // Containment already passed, so the reverse check identifies aliases of the root.
            if ($resolved === false || !PathContainment::isInside($canonicalRoot, $resolved)) {
                $this->paths[] = $path;
            }
        }
    }

    public function handle(): void
    {
        $op = $_POST['op'] ?? null;
        if (!in_array($op, ['mtools_createdir', 'mtools_setdirperm'], true)) {
            return;
        }

        // DirectoryChecker uses the raw POST fields, so validate those same values.
        $path = $_POST['path'] ?? null;
        $mode = $_POST['mode'] ?? null;
        if (!in_array($path, $this->paths, true) || !is_string($mode) || PathContainment::normalizeMode($mode) !== self::mode()) {
            redirect_header('index.php', 2, _NOPERM);
            return;
        }

        DirectoryChecker::handleRequest('index.php', XOOPS_UPLOAD_PATH);
    }

    public function render(): string
    {
        if ($this->paths === []) {
            return '';
        }

        $html = '<fieldset class="xo-admin-upload-folders"><legend>'
            . HtmlBuilder::escape(defined('_AM_SYSTEM_UPLOAD_PATH') ? (string) constant('_AM_SYSTEM_UPLOAD_PATH') : 'Upload folders')
            . '</legend><ul>';
        foreach (array_unique($this->paths) as $path) {
            $html .= '<li>' . DirectoryChecker::getDirectoryStatus($path, self::mode(), 'index.php') . '</li>';
        }

        return $html . '</ul></fieldset>';
    }

    private static function mode(): int
    {
        // PHP exposes writable or read-only attributes on Windows, with no POSIX group/mode split.
        return PHP_OS_FAMILY === 'Windows' ? 0777 : 0755;
    }
}
