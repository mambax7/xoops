<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics;

use Xoops\Diagnostics\Probe\DatabaseProbe;
use Xoops\Diagnostics\Probe\FilesystemProbe;
use Xoops\Diagnostics\Probe\PhpProbe;

/**
 * Everything a check may read. Checks touch no globals, constants or superglobals.
 */
final readonly class Context
{
    public const RUNTIME_WEB = 'web';
    public const RUNTIME_CLI = 'cli';

    /**
     * @param array<string, string|int|float|bool|null> $config    allowlisted configuration values
     * @param list<ModuleInfo>                          $modules
     * @param list<LibraryInfo>                         $libraries
     */
    public function __construct(
        public string $runtime,
        public string $xoopsVersion,
        public string $rootPath,
        public string $libPath,
        public string $varPath,
        public string $siteUrl,
        public string $cookieDomain,
        public ?RequestInfo $request,
        public array $config,
        public FilesystemProbe $files,
        public DatabaseProbe $db,
        public PhpProbe $php,
        public array $modules,
        public array $libraries,
        public int $now,
    ) {
    }

    /**
     * True when the site declares itself a development site (XOOPS_ENV).
     * Production-only checks then report Not applicable instead of a warning.
     */
    public function isDevelopment(): bool
    {
        return in_array(strtolower((string) $this->config('environment')), ['development', 'dev', 'local', 'testing', 'test'], true);
    }

    public function isCli(): bool
    {
        return $this->runtime === self::RUNTIME_CLI;
    }

    public function config(string $name): string|int|float|bool|null
    {
        return $this->config[$name] ?? null;
    }

    public function hasConfig(string $name): bool
    {
        return array_key_exists($name, $this->config);
    }

    /** "XOOPS 2.8.0-Alpha3" becomes "2.8.0-alpha3". */
    public function xoopsVersionNumber(): string
    {
        return strtolower(trim((string) preg_replace('/^XOOPS\s+/i', '', $this->xoopsVersion)));
    }
}
