<?php

declare(strict_types=1);

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/**
 * Central fail-closed policy for remote language-pack URLs and filesystem paths.
 *
 * The legacy LanguageManager façade, manifest fetcher, archive inspector, and installer all use
 * this policy so a value accepted at one boundary cannot be reinterpreted more loosely later.
 */
final class LanguagePackSecurityPolicy
{
    /** Initial metadata/download URLs must belong to the selected official repository. */
    public static function isOfficialUrl(string $url, string $language, bool $manifest = false): bool
    {
        if (preg_match('/^[a-z][a-z0-9_-]{0,49}$/D', $language) !== 1) {
            return false;
        }
        $base = $manifest
            ? '#^https://(?:raw\.githubusercontent\.com/XoopsLanguages/' . preg_quote($language, '#') . '/[A-Za-z0-9._-]+/manifest\.json|github\.com/XoopsLanguages/' . preg_quote($language, '#') . '/releases/download/[A-Za-z0-9._-]+/manifest\.json)$#D'
            : '#^https://github\.com/XoopsLanguages/' . preg_quote($language, '#') . '/releases/download/[A-Za-z0-9._-]+/[A-Za-z0-9._-]+\.zip$#D';
        return preg_match($base, $url) === 1;
    }

    public const MAX_ARCHIVE_BYTES = 25_000_000;
    public const MAX_EXPANDED_BYTES = 100_000_000;
    public const MAX_FILE_BYTES = 10_000_000;
    public const MAX_ENTRIES = 5_000;
    public const MAX_COMPRESSION_RATIO = 100.0;

    /** @var list<string> */
    private const DEFAULT_ALLOWED_HOSTS = [
        'api.github.com',
        'github.com',
        'objects.githubusercontent.com',
        'raw.githubusercontent.com',
        'release-assets.githubusercontent.com',
        'www.xoops.org',
        'xoops.org',
    ];

    /** TinyMCE names some files by country, where XOOPS has one language. @var array<string,list<string>> */
    private const TINYMCE_COUNTRY_FILES = [
        'es'      => ['es_ES', 'es_MX'],
        'zh_Hans' => ['zh_CN'],
        'zh_Hant' => ['zh_TW'],
    ];

    /** @var list<string> */
    private const ALLOWED_EXTENSIONS = [
        'css', 'gif', 'html', 'jpeg', 'jpg', 'js', 'json', 'md', 'php', 'png', 'svg',
        'tpl', 'ttf', 'txt', 'webp', 'woff', 'woff2',
    ];

    /** @var list<string> */
    private array $allowedHosts;

    /** @var \Closure(string): list<string> */
    private \Closure $resolver;

    /**
     * @param list<string>|null             $allowedHosts Exact host allowlist
     * @param callable(string): list<string>|null $resolver DNS resolver used by production and tests
     */
    public function __construct(?array $allowedHosts = null, ?callable $resolver = null)
    {
        $hosts = $allowedHosts ?? self::DEFAULT_ALLOWED_HOSTS;
        $this->allowedHosts = array_values(array_unique(array_map(
            static fn (string $host): string => strtolower(trim($host)),
            $hosts
        )));
        $this->resolver = null === $resolver
            ? $this->resolveHostAddresses(...)
            : \Closure::fromCallable($resolver);
    }

    /**
     * Accept only exact, credential-free HTTPS endpoints whose current DNS answers are all public.
     */
    public function isAllowedRemoteUrl(string $url): bool
    {
        return [] !== $this->publicAddressesForUrl($url);
    }

    /**
     * Return the public addresses pinned by the remote client, or an empty list on any policy failure.
     *
     * @return list<string>
     */
    public function publicAddressesForUrl(string $url): array
    {
        $decoded = html_entity_decode(trim($url), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        if ('' === $decoded || 1 === preg_match('/[\x00-\x1F\x7F]/', $decoded)) {
            return [];
        }

        $parts = parse_url($decoded);
        if (!is_array($parts)) {
            return [];
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));
        if ('https' !== $scheme || '' === $host || !in_array($host, $this->allowedHosts, true)) {
            return [];
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return [];
        }
        if (isset($parts['port']) && 443 !== (int) $parts['port']) {
            return [];
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [];
        }

        $addresses = ($this->resolver)($host);
        if ([] === $addresses) {
            return [];
        }
        foreach ($addresses as $address) {
            if (false === filter_var(
                $address,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            )) {
                return [];
            }
        }

        return array_values(array_unique($addresses));
    }

    /**
     * Resolve an HTTP Location header without permitting a protocol-relative authority swap.
     */
    public function resolveRedirectUrl(string $currentUrl, string $location): ?string
    {
        $location = trim($location);
        if ('' === $location || str_starts_with($location, '//')) {
            return null;
        }
        if (str_starts_with(strtolower($location), 'https://')) {
            return $this->isAllowedRemoteUrl($location) ? $location : null;
        }

        $current = parse_url($currentUrl);
        if (!is_array($current) || !isset($current['host'])) {
            return null;
        }
        $origin = 'https://' . $current['host'];
        if (isset($current['port']) && 443 !== (int) $current['port']) {
            return null;
        }

        if (str_starts_with($location, '/')) {
            $candidate = $origin . $location;
            return $this->isAllowedRemoteUrl($candidate) ? $candidate : null;
        }

        $basePath = (string) ($current['path'] ?? '/');
        $baseDirectory = str_replace('\\', '/', dirname($basePath));
        $candidate = $origin . rtrim('/' . trim($baseDirectory, '/'), '/') . '/' . $location;

        return $this->isAllowedRemoteUrl($candidate) ? $candidate : null;
    }

    /**
     * Components are identities, not paths: reject traversal rather than normalizing it.
     */
    public function isSafeComponent(string $component): bool
    {
        if ('' === $component || '.' === $component || '..' === $component || mb_strlen($component, 'UTF-8') > 64) {
            return false;
        }
        if (str_contains($component, '/') || str_contains($component, '\\') || str_contains($component, "\0")) {
            return false;
        }
        if (1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', $component)) {
            return false;
        }

        $device = strtoupper((string) strtok($component, '.'));
        return 1 !== preg_match('/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])$/D', $device);
    }

    /**
     * Return a canonical slash-separated relative archive path, or null on ambiguity.
     */
    public function normalizeArchivePath(string $path): ?string
    {
        if ('' === $path || str_contains($path, '\\') || 1 === preg_match('/[\x00-\x1F\x7F]/', $path)) {
            return null;
        }
        if (str_starts_with($path, '/') || str_starts_with($path, '//') || 1 === preg_match('/^[A-Za-z]:/', $path)) {
            return null;
        }

        $directory = str_ends_with($path, '/');
        $trimmed = rtrim($path, '/');
        if ('' === $trimmed) {
            return null;
        }
        $segments = explode('/', $trimmed);
        foreach ($segments as $segment) {
            if (!$this->isSafeComponent($segment)) {
                return null;
            }
        }

        return implode('/', $segments) . ($directory ? '/' : '');
    }

    /**
     * Restrict activation to the language-specific roots supported by the 2.8 pack layout.
     */
    public function isAllowedCorePath(string $relativePath, string $language, string $locale): bool
    {
        return $this->isAllowedLivePath($relativePath, $language, $locale)
            && (!str_starts_with($relativePath, 'modules/')
                || preg_match('#^modules/(?:system|profile|pm|protector|debugbar)/#', $relativePath) === 1)
            && (!str_starts_with($relativePath, 'themes/')
                || preg_match('#^themes/(?:xbootstrap5|xswatch5|xtailwind2?)/#', $relativePath) === 1);
    }

    /**
     * Files of the core that published packs also contain in the language folder of an editor: the
     * index.php that hides the folder, and the English texts. They are left out, never written.
     *
     * @param string $relativePath path below htdocs
     *
     * @return bool
     */
    public function isBundledCoreFile(string $relativePath): bool
    {
        return preg_match('#^class/xoopseditor/[A-Za-z0-9][A-Za-z0-9._-]*/language/(?:index|english)\.php$#D', $relativePath) === 1;
    }

    public function isAllowedLivePath(string $relativePath, string $language, string $locale): bool
    {
        if (!$this->isSafeComponent($language) || !$this->isSafeComponent($locale)) {
            return false;
        }
        $normalized = $this->normalizeArchivePath($relativePath);
        if (null === $normalized || str_ends_with($normalized, '/')) {
            return false;
        }

        $extension = strtolower(pathinfo($normalized, PATHINFO_EXTENSION));
        // The installer data file is inert here; no other SQL destination is allowed.
        if ($normalized === 'install/language/' . $language . '/mysql.lang.data.sql') {
            return true;
        }
        if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            return false;
        }

        $lang = preg_quote($language, '#');
        $tag = preg_quote($locale, '#');
        $tinymce = implode('|', array_map(
            static fn (string $name): string => preg_quote($name, '#'),
            [$locale, ...(self::TINYMCE_COUNTRY_FILES[$locale] ?? [])]
        ));
        $patterns = [
            "#^language/{$lang}/#D",
            "#^locale/{$tag}/#D",
            "#^modules/[A-Za-z0-9][A-Za-z0-9._-]*/language/{$lang}/#D",
            "#^modules/system/themes/[A-Za-z0-9][A-Za-z0-9._-]*/language/{$lang}/#D",
            "#^modules/system/themes/[A-Za-z0-9][A-Za-z0-9._-]*/xotpl/info/{$lang}\\.tpl$#D",
            "#^modules/[A-Za-z0-9][A-Za-z0-9._-]*/locale/{$tag}/(?:[A-Za-z0-9][A-Za-z0-9._-]*/)?[A-Za-z0-9][A-Za-z0-9._-]*\\.(?:php|json)$#D",
            "#^themes/[A-Za-z0-9][A-Za-z0-9._-]*/language/{$lang}/#D",
            "#^themes/[A-Za-z0-9][A-Za-z0-9._-]*/modules/[A-Za-z0-9][A-Za-z0-9._-]*/language/{$lang}/#D",
            "#^install/language/{$lang}/#D",
            "#^upgrade/language/{$lang}/#D",
            "#^Frameworks/moduleclasses/moduleadmin/language/{$lang}/#D",
            "#^xoops_lib/modules/protector/language/{$lang}/#D",
            "#^class/xoopseditor/[A-Za-z0-9][A-Za-z0-9._-]*/language/{$lang}\\.php$#D",
            "#^class/xoopseditor/tinymce[57]/js/tinymce/langs/(?:{$tinymce})\\.js$#D",
        ];
        foreach ($patterns as $pattern) {
            if (1 === preg_match($pattern, $normalized)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function resolveHostAddresses(string $host): array
    {
        if (!function_exists('dns_get_record')) {
            return [];
        }

        $records = dns_get_record($host, DNS_A | DNS_AAAA);
        if (false === $records) {
            return [];
        }
        $addresses = [];
        foreach ($records as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? null;
            if (is_string($address) && '' !== $address) {
                $addresses[] = $address;
            }
        }

        return array_values(array_unique($addresses));
    }
}
