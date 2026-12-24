<?php

declare(strict_types=1);

/**
 * @category  Xoops\I18n
 * @package   XoopsCore
 * @author    XOOPS Project (https://xoops.org)
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

use Xmf\I18n\Catalog\DomainMap;
use Xmf\I18n\Loader\FilesystemLoader;
use Xmf\I18n\Locale\LocaleTag;
use Xmf\I18n\Parser\LegacyDefineParser;
use Xmf\I18n\Xoops\Catalog\DbOverrideProvider;
use Xmf\I18n\Xoops\Negotiation\EnabledLocales;
use Xmf\I18n\Xoops\Negotiation\LocaleCandidate;
use Xmf\I18n\Xoops\Registry\LocaleRegistry;

/** Resolve recipient-scoped mail resources without mutating the request locale. */
final class XoopsRecipientMailResolver
{
    private readonly EnabledLocales $enabledLocales;

    private readonly FilesystemLoader $catalogLoader;

    private readonly LegacyDefineParser $legacyParser;

    /** @var array<string,array<string,string>> */
    private array $legacyCatalogs = [];

    /** @var array<string,DbOverrideProvider> */
    private array $overrideProviders = [];

    /**
     * @param string              $rootPath XOOPS document root
     * @param string              $siteLanguage configured fallback tag or legacy folder
     * @param XoopsMySQLDatabase|null $database database used only for locale-bound overrides
     * @param EnabledLocales|null $enabledLocales installed/enabled identity validator
     * @param string|null         $overrideCacheDirectory test or custom override-cache root
     * @param string              $requestLanguage active request locale used only for key inference
     */
    public function __construct(
        private readonly string $rootPath,
        private readonly string $siteLanguage,
        private readonly ?\XoopsMySQLDatabase $database = null,
        ?EnabledLocales $enabledLocales = null,
        private readonly ?string $overrideCacheDirectory = null,
        private readonly string $requestLanguage = '',
    ) {
        $this->enabledLocales = $enabledLocales
            ?? new EnabledLocales(null, new LocaleRegistry($database));
        $this->catalogLoader = new FilesystemLoader(
            rtrim($this->rootPath, '/\\'),
            rtrim($this->rootPath, '/\\') . '/modules',
        );
        $this->legacyParser = new LegacyDefineParser();
    }

    /**
     * Build from the running XOOPS environment while honoring the registry's configured default.
     *
     * @param string                  $rootPath XOOPS document root
     * @param string                  $currentLanguage fallback when no enabled registry default exists
     * @param XoopsMySQLDatabase|null $database locale registry and override database
     * @param LocaleRegistry|null      $registry injectable registry, primarily for isolated callers
     * @return self
     */
    public static function fromEnvironment(
        string $rootPath,
        string $currentLanguage,
        ?\XoopsMySQLDatabase $database = null,
        ?LocaleRegistry $registry = null,
    ): self {
        $registry ??= new LocaleRegistry($database);
        $default = $registry->defaultRow();
        $siteLanguage = null !== $default && $default->isEnabled ? $default->tag : $currentLanguage;

        return new self(
            $rootPath,
            $siteLanguage,
            $database,
            new EnabledLocales(null, $registry),
            null,
            $currentLanguage,
        );
    }

    /**
     * Locate a plain-text mail template using recipient, site, then English fallback.
     *
     * A slash-free template directory remains the legacy module-dirname shorthand.
     * An explicit directory remains supported for existing callers.
     *
     * @param string $templateDirectory logical module dirname or explicit directory
     * @param string $template basename of the mail template
     * @param string $preference recipient locale tag or legacy folder
     * @return string|false
     */
    public function templatePath(string $templateDirectory, string $template, string $preference = ''): string|false
    {
        if (basename($template) !== $template || 1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]*$/D', $template)) {
            return false;
        }

        $templateDirectory = str_replace('\\', '/', trim($templateDirectory));
        if ('' === $templateDirectory) {
            $languageRoot = rtrim($this->rootPath, '/\\') . '/language';
            $localeRoot = rtrim($this->rootPath, '/\\') . '/locale';
            $directPath = null;
        } elseif (!str_contains($templateDirectory, '/')) {
            try {
                $dirname = \Xmf\I18n\Security\PathGuard::dirname($templateDirectory);
            } catch (\Throwable) {
                return false;
            }
            $languageRoot = rtrim($this->rootPath, '/\\') . '/modules/' . $dirname . '/language';
            $localeRoot = rtrim($this->rootPath, '/\\') . '/modules/' . $dirname . '/locale';
            $directPath = null;
        } else {
            $languageRoot = rtrim($templateDirectory, '/');
            $localeRoot = null;
            $directPath = $languageRoot . '/' . $template;
        }

        foreach ($this->candidates($preference) as $candidate) {
            if (null !== $localeRoot) {
                foreach ($this->localeTags($candidate->tag) as $tag) {
                    $path = $localeRoot . '/' . $tag . '/mail_template/' . $template;
                    if ($this->readableFile($path)) {
                        return $path;
                    }
                }
            }
            $path = $languageRoot . '/' . $candidate->legacyFolder . '/mail_template/' . $template;
            if ($this->readableFile($path)) {
                return $path;
            }
        }

        return null !== $directPath && $this->readableFile($directPath) ? $directPath : false;
    }

    /**
     * Resolve a retained subject key for one recipient, preserving the caller's literal as final fallback.
     *
     * @param string $key retained constant/catalog key
     * @param string $literal request-locale value used when the key cannot resolve
     * @param string $dirname module owning the key, empty for core notification keys
     * @param string $preference recipient locale tag or legacy folder
     * @return string
     */
    public function subject(string $key, string $literal, string $dirname = '', string $preference = ''): string
    {
        if (1 !== preg_match('/^_?[A-Z][A-Z0-9_]*$/D', $key)) {
            return $literal;
        }

        $catalog = $this->subjectCatalog($key, $dirname);
        if (null === $catalog) {
            return $literal;
        }
        [$domain, $owner] = $catalog;
        foreach ($this->candidates($preference) as $candidate) {
            $resolved = $this->subjectForCandidate($candidate, $owner, $domain, $key);
            if (null !== $resolved) {
                return $resolved;
            }
        }

        return $literal;
    }

    /**
     * Recover a standard notification key from the already-materialized request-locale subject.
     *
     * Legacy module metadata exposes values, not constant names. Parsing the owning modinfo
     * catalog preserves the key without executing another language file in the global scope.
     *
     * @param string $literal already-materialized subject
     * @param string $dirname module owning the notification declaration
     * @return string unique key, or an empty string when inference is unsafe
     */
    public function inferSubjectKey(string $literal, string $dirname): string
    {
        try {
            $dirname = \Xmf\I18n\Security\PathGuard::dirname($dirname);
        } catch (\Throwable) {
            return '';
        }

        $matches    = [];
        $superseded = []; // keys whose text in the file equals the literal, but is replaced
        foreach ($this->inferenceCandidates() as $candidate) {
            $legacy = $this->legacyCatalog($dirname, 'modinfo', $candidate->legacyFolder);
            // A replaced text no longer equals the one in the language file. Only constants of
            // the file are replaced, so a mistyped key cannot make the subject ambiguous.
            $replaced = array_intersect_key(
                $this->replacements($candidate->tag, $dirname, 'modinfo'),
                $legacy + $this->legacyCatalog($dirname, 'modinfo', 'english'),
            );
            foreach ($this->localeTags($candidate->tag) as $tag) {
                try {
                    $catalog = $this->catalogLoader->load($dirname, 'modinfo', $tag);
                } catch (\Throwable) {
                    $catalog = null;
                }
                foreach (is_array($catalog) ? $catalog : [] as $key => $value) {
                    if (is_string($key) && is_string($value) && $value === $literal
                        && 1 === preg_match('/^_?[A-Z][A-Z0-9_]*$/D', $key)) {
                        if (isset($replaced[$key])) {
                            $superseded[$key] = true;
                        } else {
                            $matches[$key] = true;
                        }
                    }
                }
            }
            foreach ($replaced + $legacy as $key => $value) {
                if (1 !== preg_match('/^_?[A-Z][A-Z0-9_]*$/D', $key)) {
                    continue;
                }
                if ($value === $literal) {
                    $matches[$key] = true;
                } elseif (isset($replaced[$key]) && ($legacy[$key] ?? null) === $literal) {
                    $superseded[$key] = true;
                }
            }
        }

        // Pages show the replacement. The text of the file counts only if nothing else fits,
        // for a module that loads its language file itself.
        $matches = [] !== $matches ? $matches : $superseded;

        return 1 === count($matches) ? (string) array_key_first($matches) : '';
    }

    /** @return list<LocaleCandidate> */
    private function candidates(string $preference): array
    {
        $candidates = [];
        $recipient = $this->candidate($preference);
        $site = $this->candidate($this->siteLanguage);

        foreach ([$recipient, $site, new LocaleCandidate('en_US', 'english', 'floor')] as $candidate) {
            if (null === $candidate) {
                continue;
            }
            $key = $candidate->tag . '|' . $candidate->legacyFolder;
            $candidates[$key] = $candidate;
        }

        return array_values($candidates);
    }

    private function candidate(string $value): ?LocaleCandidate
    {
        $value = trim($value);
        if ('' === $value) {
            return null;
        }

        return $this->enabledLocales->fromTag($value)
            ?? $this->enabledLocales->fromFolder($value);
    }

    /** @return list<LocaleCandidate> */
    private function inferenceCandidates(): array
    {
        $candidates = [];
        foreach ([$this->candidate($this->requestLanguage), ...$this->candidates('')] as $candidate) {
            if (null === $candidate) {
                continue;
            }
            $candidates[$candidate->tag . '|' . $candidate->legacyFolder] = $candidate;
        }

        return array_values($candidates);
    }

    /** @return array{string,string}|null domain and validated owner dirname */
    private function subjectCatalog(string $key, string $dirname): ?array
    {
        if (str_starts_with($key, '_NOT_')) {
            return ['notification', ''];
        }

        try {
            $owner = \Xmf\I18n\Security\PathGuard::dirname($dirname);
        } catch (\Throwable) {
            return null;
        }

        $domain = str_starts_with($key, '_MB_') ? 'blocks'
            : (str_starts_with($key, '_MD_') ? 'main'
                : (str_starts_with($key, '_AM_') ? 'admin' : 'modinfo'));

        return [$domain, $owner];
    }

    private function subjectForCandidate(
        LocaleCandidate $candidate,
        string $dirname,
        string $domain,
        string $key,
    ): ?string {
        $overridden = $this->override($candidate->tag, $dirname, $domain, $key);
        if (null !== $overridden) {
            return $overridden;
        }

        $value = $this->modernValue($dirname, $domain, $candidate->tag, $key);
        if (null !== $value) {
            return $value;
        }

        $value = $this->legacyValue($dirname, DomainMap::legacyFile($domain), $candidate->legacyFolder, $key);
        if (null !== $value || '' === $dirname) {
            return $value;
        }

        $value = $this->modernValue('', $domain, $candidate->tag, $key)
            ?? $this->modernValue('', 'global', $candidate->tag, $key);
        if (null !== $value) {
            return $value;
        }

        return $this->legacyValue('', DomainMap::legacyFile($domain), $candidate->legacyFolder, $key);
    }

    private function override(string $tag, string $dirname, string $domain, string $key): ?string
    {
        if (null === $this->database) {
            return null;
        }

        try {
            $value = $this->provider($tag)->lookup($dirname, $domain, $key, $tag);

            return is_string($value) ? $value : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array<string,string> saved replacements of one language file, as the pages show them */
    private function replacements(string $tag, string $dirname, string $domain): array
    {
        if (null === $this->database || !method_exists(DbOverrideProvider::class, 'forDomain')) {
            return [];
        }

        try {
            require_once __DIR__ . '/LanguageReplacements.php';

            return array_map(\XoopsLanguageReplacements::plain(...), $this->provider($tag)->forDomain($dirname, $domain));
        } catch (\Throwable) {
            return [];
        }
    }

    private function provider(string $tag): DbOverrideProvider
    {
        return $this->overrideProviders[$tag]
            ??= new DbOverrideProvider($this->database, $tag, $this->overrideCacheDirectory);
    }

    private function modernValue(string $dirname, string $domain, string $tag, string $key): ?string
    {
        foreach ($this->localeTags($tag) as $candidateTag) {
            try {
                $catalog = $this->catalogLoader->load($dirname, $domain, $candidateTag);
            } catch (\Throwable) {
                continue;
            }
            $value = is_array($catalog) ? ($catalog[$key] ?? null) : null;
            if (is_string($value)) {
                return $value;
            }
        }

        return null;
    }

    private function legacyValue(string $dirname, string $domain, string $folder, string $key): ?string
    {
        return $this->legacyCatalog($dirname, $domain, $folder)[$key] ?? null;
    }

    /** @return array<string,string> */
    private function legacyCatalog(string $dirname, string $domain, string $folder): array
    {
        try {
            if ('' !== $dirname) {
                $dirname = \Xmf\I18n\Security\PathGuard::dirname($dirname);
            }
            if (!\Xmf\I18n\Security\PathGuard::isSafeComponent($folder)) {
                return [];
            }
            $domain = \Xmf\I18n\Security\PathGuard::domain($domain);
        } catch (\Throwable) {
            return [];
        }

        $path = rtrim($this->rootPath, '/\\')
            . ('' === $dirname ? '' : '/modules/' . $dirname)
            . '/language/' . $folder . '/' . $domain . '.php';
        if (!$this->readableFile($path)) {
            return [];
        }
        if (!isset($this->legacyCatalogs[$path])) {
            try {
                $entries = $this->legacyParser->parseFile($path);
            } catch (\Throwable) {
                return [];
            }
            $catalog = [];
            foreach ($entries as $entry) {
                $catalog[$entry->key] = $entry->value;
            }
            $this->legacyCatalogs[$path] = $catalog;
        }

        return $this->legacyCatalogs[$path];
    }

    /** @return list<string> exact locale followed by its base language */
    private function localeTags(string $tag): array
    {
        $locale = LocaleTag::of($tag);
        $tags = [$tag];
        if (null !== $locale && $locale->baseLanguage() !== $tag) {
            $tags[] = $locale->baseLanguage();
        }

        return $tags;
    }

    private function readableFile(string $path): bool
    {
        return !str_contains($path, "\0") && is_file($path) && !is_link($path) && is_readable($path);
    }
}
