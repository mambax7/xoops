<?php
/**
 * LanguageManifestFetcher — retrieves and caches remote language manifests.
 *
 * Responsibilities:
 *  - Fetch the master index from XoopsLanguages/index
 *  - Fetch individual language manifests
 *  - Cache both locally (filesystem) for 24 h to avoid hammering GitHub CDN
 *  - Return decoded PHP arrays; never return raw JSON to callers
 *
 * @category  Language
 * @package   XoopsCore27
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/**
 * Fetches and caches language manifests from the XoopsLanguages GitHub org.
 */
class LanguageManifestFetcher
{
    private const INDEX_URL      = 'https://raw.githubusercontent.com/XoopsLanguages/index/master/languages.json';
    private const CACHE_TTL      = 86400;   // 24 hours in seconds
    private const CACHE_FILENAME = 'xoops_lang_index.json';
    private const MAX_JSON_BYTES = 2_000_000;

    private string $cacheDir;
    private LanguageRemoteClient $remoteClient;

    /**
     * @param string $cacheDir Writable directory for JSON cache files
     */
    public function __construct(
        string $cacheDir = '',
        ?LanguagePackSecurityPolicy $policy = null,
        ?LanguageRemoteClient $remoteClient = null,
    ) {
        $this->cacheDir = $cacheDir !== ''
            ? $cacheDir
            : XOOPS_VAR_PATH . '/caches/language_manager';
        $policy ??= new LanguagePackSecurityPolicy();
        $this->remoteClient = $remoteClient ?? new LanguageRemoteClient($policy, 15);
    }

    // ── Public API ─────────────────────────────────────────────────────────

    /**
     * Return the master index of all available languages.
     *
     * @return array<int,array<string,mixed>>  Array of language index entries
     * @throws RuntimeException on network/parse failure with no cached fallback
     */
    public function fetchIndex(): array
    {
        $cached = $this->loadCache(self::CACHE_FILENAME);
        if ($cached !== null) {
            return $cached['languages'] ?? [];
        }

        $raw = $this->httpGet(self::INDEX_URL);
        if ($raw === null) {
            throw new RuntimeException(
                'Could not fetch language index from ' . self::INDEX_URL
                . '. ' . $this->remoteClient->lastError()
            );
        }

        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $this->saveCache(self::CACHE_FILENAME, $decoded);

        return $decoded['languages'] ?? [];
    }

    /**
     * Return a single language manifest.
     *
     * @param string $language Folder name (e.g. 'german')
     * @param string $manifestUrl Full URL to the manifest.json
     * @return array<string,mixed>
     * @throws RuntimeException on fetch/parse failure with no cached fallback
     */
    public function fetchManifest(string $language, string $manifestUrl): array
    {
        if (!LanguagePackSecurityPolicy::isOfficialUrl($manifestUrl, $language, true)) {
            throw new InvalidArgumentException('Language manifest must belong to its official XoopsLanguages repository.');
        }
        $cacheFile = 'lang_manifest_' . $language . '_' . hash('sha256', $manifestUrl) . '.json';
        $cached    = $this->loadCache($cacheFile);
        if ($cached !== null) {
            return $cached;
        }

        $raw = $this->httpGet($manifestUrl);
        if ($raw === null) {
            throw new RuntimeException(
                "Could not fetch manifest for language '{$language}' from {$manifestUrl}. " . $this->remoteClient->lastError()
            );
        }

        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $this->saveCache($cacheFile, $decoded);

        return $decoded;
    }

    /**
     * Force-clear the local cache (call before checking for updates).
     */
    public function clearCache(): void
    {
        foreach (glob($this->cacheDir . '/*.json') ?: [] as $file) {
            if (is_file($file) && !is_link($file)) {
                unlink($file);
            }
        }
    }

    // ── Internal helpers ───────────────────────────────────────────────────

    /**
     * @return array<string,mixed>|null  Null when cache is missing or expired
     */
    private function loadCache(string $filename): ?array
    {
        $path = $this->cacheDir . '/' . $filename;
        if (!is_file($path)) {
            return null;
        }
        if ((time() - filemtime($path)) > self::CACHE_TTL) {
            return null;
        }
        $content = file_get_contents($path);
        if ($content === false) {
            return null;
        }
        try {
            return json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
    }

    /**
     * @param array<string,mixed> $data
     */
    private function saveCache(string $filename, array $data): void
    {
        if (!is_dir($this->cacheDir)) {
            mkdir($this->cacheDir, 0750, true);
        }
        $target = $this->cacheDir . '/' . $filename;
        $temporary = $this->cacheDir . '/.' . $filename . '-' . bin2hex(random_bytes(8)) . '.tmp';
        $json = json_encode(
            $data,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
        if (false === file_put_contents($temporary, $json, LOCK_EX)) {
            throw new RuntimeException('Could not write the language-manifest cache.');
        }
        if (is_file($target) && !unlink($target)) {
            unlink($temporary);
            throw new RuntimeException('Could not replace the language-manifest cache.');
        }
        if (!rename($temporary, $target)) {
            if (is_file($temporary)) {
                unlink($temporary);
            }
            throw new RuntimeException('Could not activate the language-manifest cache.');
        }
    }

    private function httpGet(string $url): ?string
    {
        return $this->remoteClient->fetch($url, self::MAX_JSON_BYTES);
    }
}
