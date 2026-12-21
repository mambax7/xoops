<?php

declare(strict_types=1);

namespace Xoops\ModuleTools;

/**
 * Stable package and API version contract for module consumers.
 *
 * The library is part of the XOOPS runtime, so readiness no longer depends on
 * an installed or active `mtools` module row.
 */
final class Bootstrap
{
    /**
     * @var string
     */
    public const VERSION = '1.10.0';
    /**
     * @var string
     */
    public const API_VERSION = '1.6.0';
    /**
     * @var string
     */
    public const MIN_MODULE_VERSION = '1.1.0';
    /**
     * @var string
     */
    public const MODULE_DIRNAME = 'mtools';
    /**
     * @var string
     */
    public const PACKAGE = 'xoops/moduletools';

    public static function apiVersion(): string
    {
        return self::API_VERSION;
    }

    /**
     * Preserve the former mTools runtime-check result shape for old consumers.
     *
     * @return array{ok: bool, errors: list<string>, module_version: string, api_version: string}
     */
    public static function checkRuntime(
        string $minimumApiVersion = self::API_VERSION,
        string $minimumModuleVersion = self::MIN_MODULE_VERSION,
        bool $requireActive = false,
    ): array {
        unset($requireActive);
        $errors = [];

        if (version_compare(self::API_VERSION, self::normalizeVersion($minimumApiVersion), '<')) {
            $errors[] = sprintf(
                'ModuleTools API %s is required; API %s is available.',
                $minimumApiVersion,
                self::API_VERSION,
            );
        }
        if (version_compare(self::VERSION, self::normalizeVersion($minimumModuleVersion), '<')) {
            $errors[] = sprintf(
                'ModuleTools %s is required; library %s is available.',
                $minimumModuleVersion,
                self::VERSION,
            );
        }

        return [
            'ok' => [] === $errors,
            'errors' => $errors,
            'module_version' => self::VERSION,
            'api_version' => self::API_VERSION,
        ];
    }

    public static function assertRuntime(
        string $minimumApiVersion = self::API_VERSION,
        string $minimumModuleVersion = self::MIN_MODULE_VERSION,
        bool $requireActive = false,
    ): void {
        $status = self::checkRuntime($minimumApiVersion, $minimumModuleVersion, $requireActive);
        if (!$status['ok']) {
            throw new \RuntimeException(self::statusMessage($status));
        }
    }

    /** @param array{errors?: list<string>} $status */
    public static function statusMessage(array $status): string
    {
        return implode(' ', $status['errors'] ?? []);
    }

    private static function normalizeVersion(string $version): string
    {
        return Internal\VersionString::normalize($version);
    }
}
