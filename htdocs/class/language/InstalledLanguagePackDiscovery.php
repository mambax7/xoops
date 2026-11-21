<?php

declare(strict_types=1);

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

use Xmf\I18n\Direction;
use Xmf\I18n\Locale\LegacyCodes;
use Xmf\I18n\Locale\LocaleTag;
use Xmf\I18n\Security\PathGuard;

/** Discover installed legacy, bundled-modern, and signed language packs without executing catalogs. */
final class InstalledLanguagePackDiscovery
{
    private readonly LanguagePackSecurityPolicy $policy;

    public function __construct(
        private readonly string $rootPath,
        private readonly string $varPath,
        ?LanguagePackSecurityPolicy $policy = null,
    ) {
        $this->policy = $policy ?? new LanguagePackSecurityPolicy();
    }

    /** @return list<array{tag:string,folder:string,native_name:string,english_name:string,direction:string,fallback_tag:string,pack_version:string,coverage:int}> */
    public function all(): array
    {
        $packs = $this->legacyPacks();
        foreach ($this->manifestPacks() as $pack) {
            $packs[$pack['folder']] = $pack;
        }
        foreach ($this->journalPacks() as $pack) {
            $packs[$pack['folder']] = $pack;
        }
        ksort($packs, SORT_STRING);

        return array_values($packs);
    }

    /** @return array<string,array{tag:string,folder:string,native_name:string,english_name:string,direction:string,fallback_tag:string,pack_version:string,coverage:int}> */
    private function legacyPacks(): array
    {
        $directory = rtrim($this->rootPath, '/\\') . '/language';
        if (!is_dir($directory)) {
            return [];
        }
        $packs = [];
        foreach (new DirectoryIterator($directory) as $entry) {
            if ($entry->isDot() || !$entry->isDir() || $entry->isLink()) {
                continue;
            }
            $folder = strtolower($entry->getFilename());
            if (!PathGuard::isSafeComponent($folder) || !is_file($entry->getPathname() . '/global.php')) {
                continue;
            }
            $tag = LegacyCodes::toTag($folder) ?? LegacyCodes::syntheticTag($folder);
            $packs[$folder] = $this->record($tag, $folder);
        }

        return $packs;
    }

    /** @return list<array{tag:string,folder:string,native_name:string,english_name:string,direction:string,fallback_tag:string,pack_version:string,coverage:int}> */
    private function manifestPacks(): array
    {
        $packs = [];
        foreach (glob(rtrim($this->rootPath, '/\\') . '/locale/*/manifest.json') ?: [] as $path) {
            if (is_link($path) || filesize($path) > 65_536) {
                continue;
            }
            try {
                $data = json_decode((string) file_get_contents($path), true, 16, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                continue;
            }
            if (!is_array($data)) {
                continue;
            }
            $tag = basename(dirname($path));
            $folder = strtolower((string) ($data['legacy_folder'] ?? ''));
            $fallback = (string) ($data['fallback_locale'] ?? '');
            if ($tag !== ($data['locale'] ?? null)
                || LocaleTag::normalize($tag) !== $tag
                || !PathGuard::isSafeComponent($folder)
                || LegacyCodes::toTag($folder) !== $tag
                || !in_array($data['direction'] ?? null, [Direction::LTR, Direction::RTL], true)
                || ('' !== $fallback && LocaleTag::normalize($fallback) !== $fallback)
                || [] === (glob(dirname($path) . '/*.php') ?: [])) {
                continue;
            }
            $packs[] = $this->record($tag, $folder, direction: $data['direction'], fallback: $fallback);
        }

        return $packs;
    }

    /** @return list<array{tag:string,folder:string,native_name:string,english_name:string,direction:string,fallback_tag:string,pack_version:string,coverage:int}> */
    private function journalPacks(): array
    {
        $packs = [];
        foreach (glob(rtrim($this->varPath, '/\\') . '/language_manager/files/*.json') ?: [] as $path) {
            if (is_link($path) || filesize($path) > 1_048_576) {
                continue;
            }
            try {
                $data = json_decode((string) file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                continue;
            }
            if (!is_array($data)) {
                continue;
            }
            $folder = basename($path, '.json');
            $tag = (string) ($data['locale'] ?? '');
            $files = $data['files'] ?? null;
            if ($folder !== ($data['language'] ?? null)
                || !PathGuard::isSafeComponent($folder)
                || LocaleTag::normalize($tag) !== $tag
                || !is_array($files)
                || [] === $files
                || 1 !== preg_match('/^[a-f0-9]{64}$/D', (string) ($data['archiveSha256'] ?? ''))
                || 1 !== preg_match('/^[0-9]+\.[0-9]+\.[0-9]+(?:[-.][A-Za-z0-9]+)*$/D', (string) ($data['coreVersion'] ?? ''))) {
                continue;
            }
            $hasInstalledFile = false;
            foreach ($files as $relative => $hash) {
                if (!is_string($relative)
                    || 1 !== preg_match('/^[a-f0-9]{64}$/D', (string) $hash)
                    || !$this->policy->isAllowedLivePath($relative, $folder, $tag)) {
                    continue 2;
                }
                $installedPath = rtrim($this->rootPath, '/\\') . '/' . $relative;
                $hasInstalledFile = $hasInstalledFile || (is_file($installedPath) && !is_link($installedPath));
            }
            if (!$hasInstalledFile) {
                continue;
            }
            $direction = (string) ($data['direction'] ?? Direction::dir($tag));
            if (!in_array($direction, [Direction::LTR, Direction::RTL], true)) {
                continue;
            }
            $nativeName = $this->text((string) ($data['nativeName'] ?? ''), 100);
            $englishName = $this->text((string) ($data['englishName'] ?? ''), 100);
            $packs[] = $this->record(
                $tag,
                $folder,
                $nativeName,
                $englishName,
                $direction,
                'en_US' === $tag ? '' : 'en_US',
                (string) $data['coreVersion'],
                max(0, min(100, (int) ($data['coverage'] ?? 0))),
            );
        }

        return $packs;
    }

    /** @return array{tag:string,folder:string,native_name:string,english_name:string,direction:string,fallback_tag:string,pack_version:string,coverage:int} */
    private function record(
        string $tag,
        string $folder,
        string $nativeName = '',
        string $englishName = '',
        string $direction = '',
        string $fallback = '',
        string $packVersion = '',
        int $coverage = 0,
    ): array {
        $label = match ($folder) {
            'schinese' => 'Chinese (Simplified)',
            'tchinese' => 'Chinese (Traditional)',
            default => ucwords(str_replace(['_', '-'], ' ', $folder)),
        };
        return [
            'tag' => $tag,
            'folder' => $folder,
            'native_name' => '' !== $nativeName ? $nativeName : $label,
            'english_name' => '' !== $englishName ? $englishName : $label,
            'direction' => '' !== $direction ? $direction : Direction::dir($tag),
            'fallback_tag' => $fallback,
            'pack_version' => $packVersion,
            'coverage' => $coverage,
        ];
    }

    private function text(string $value, int $maxLength): string
    {
        $value = trim($value);
        return mb_check_encoding($value, 'UTF-8')
            && mb_strlen($value, 'UTF-8') <= $maxLength
            && 1 !== preg_match('/[\x00-\x1F\x7F]/', $value)
            ? $value
            : '';
    }
}
