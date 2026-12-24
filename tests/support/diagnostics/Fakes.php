<?php

declare(strict_types=1);

namespace Xoops\Diagnostics\Tests;

use Xoops\Diagnostics\Context;
use Xoops\Diagnostics\Probe\DatabaseProbe;
use Xoops\Diagnostics\Probe\FilesystemProbe;
use Xoops\Diagnostics\Probe\PhpProbe;
use Xoops\Diagnostics\RequestInfo;

final class FakeFilesystem implements FilesystemProbe
{
    /**
     * @param list<string>                $writable
     * @param array<string, list<string>> $globs    pattern => directories
     * @param list<string>                $files
     */
    public function __construct(public array $writable = [], public array $globs = [], public array $files = [])
    {
    }

    public function isDir(string $path): bool
    {
        return true;
    }

    public function isFile(string $path): bool
    {
        return in_array($path, $this->files, true);
    }

    public function isWritable(string $path): bool
    {
        return in_array($path, $this->writable, true);
    }

    public function directoriesMatching(string $pattern): array
    {
        return $this->globs[$pattern] ?? [];
    }

    /** @var array<string, array{bytes: int, files: int, complete: bool}> */
    public array $trees = [];

    /** @var array{free: float, total: float}|null */
    public ?array $disk = null;

    public function tree(string $path, int $maxEntries = 20000): ?array
    {
        return $this->trees[$path] ?? null;
    }

    public function diskSpace(string $path): ?array
    {
        return $this->disk;
    }
}

final class FakeDatabase implements DatabaseProbe
{
    /**
     * @param array<string, list<list<string|null>>|null> $answers keyed by a fragment of the SQL
     */
    public function __construct(public array $answers = [], public string $prefix = 'x1a_')
    {
    }

    public function scalar(string $sql): ?string
    {
        return $this->rows($sql)[0][0] ?? null;
    }

    public function rows(string $sql): ?array
    {
        foreach ($this->answers as $fragment => $rows) {
            if (str_contains($sql, $fragment)) {
                return $rows;
            }
        }

        return null;
    }

    public function tablePrefix(): string
    {
        return $this->prefix;
    }
}

final class FakePhp implements PhpProbe
{
    /**
     * @param array<string, string> $ini
     * @param list<string>          $extensions
     * @param list<string>|null     $symbols    null: every symbol exists
     */
    public function __construct(public string $version = '8.4.2', public array $ini = [], public array $extensions = [], public ?array $symbols = null)
    {
    }

    public function symbolAvailable(string $name): bool
    {
        return $this->symbols === null || in_array($name, $this->symbols, true);
    }

    public function version(): string
    {
        return $this->version;
    }

    public function sapi(): string
    {
        return 'apache2handler';
    }

    public function osFamily(): string
    {
        return 'Linux';
    }

    public function timezone(): string
    {
        return 'UTC';
    }

    public function ini(string $name): ?string
    {
        return $this->ini[$name] ?? null;
    }

    public function extensionLoaded(string $name): bool
    {
        return in_array($name, $this->extensions, true);
    }
}

final class Contexts
{
    public const ROOT = '/srv/site/htdocs';

    /**
     * @param array<string, mixed> $with constructor arguments to override, by name
     */
    public static function make(array $with = []): Context
    {
        $defaults = [
            'runtime'      => Context::RUNTIME_WEB,
            'xoopsVersion' => 'XOOPS 2.8.0-Alpha3',
            'rootPath'     => self::ROOT,
            'libPath'      => '/srv/site/xoops_lib',
            'varPath'      => '/srv/site/xoops_data',
            'siteUrl'      => 'https://example.org',
            'cookieDomain' => '',
            'request'      => new RequestInfo('https', 'example.org', self::ROOT),
            'config'       => [],
            'files'        => new FakeFilesystem(),
            'db'           => new FakeDatabase(),
            'php'          => new FakePhp(),
            'modules'      => [],
            'libraries'    => [],
            'now'          => 1798000000,
        ];
        $args = array_merge($defaults, $with);
        if (($with['runtime'] ?? null) === Context::RUNTIME_CLI && !array_key_exists('request', $with)) {
            $args['request'] = null;
        }

        return new Context(...$args);
    }
}
