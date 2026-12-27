<?php
/**
 * LanguagePackInfo — value object describing a single language pack.
 *
 * Immutable. Constructed from a manifest.json entry.
 * No business logic lives here — pure data carrier.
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
 * Immutable value object for a language pack.
 */
final class LanguagePackInfo
{
    /** From here on a pack is installed like a complete one. XOOPS shows English for the texts it does not have. */
    public const USABLE_PERCENT = 70;

    /**
     * @param string      $language    Folder name in XoopsLanguages org (e.g. 'german')
     * @param string      $code        IETF language code (e.g. 'de', 'zh-CN')
     * @param string      $name        English display name (e.g. 'German')
     * @param string      $nativeName  Name in the language itself (e.g. 'Deutsch')
     * @param bool        $rtl         True if right-to-left script
     * @param string      $lifecycle   'active' | 'security' | 'eol'
     * @param float       $coverage    Percentage of required constants present (0–100)
     * @param int         $provided    Number of constants provided
     * @param int         $required    Total required constants for this core version
     * @param string      $updated     ISO date of last update (YYYY-MM-DD)
     * @param string      $downloadUrl URL to download the zip asset
     * @param string      $manifestUrl URL to the raw manifest.json
     * @param string      $coreVersion Core version this pack targets (e.g. '2.7.0')
     * @param string      $sha256       Optional published SHA-256 archive digest; required for signed/local packs
     * @param string      $signature    Base64 Ed25519 signature of signaturePayload()
     */
    public function __construct(
        private readonly string $language,
        private readonly string $code,
        private readonly string $name,
        private readonly string $nativeName,
        private readonly bool   $rtl,
        private readonly string $lifecycle,
        private readonly float  $coverage,
        private readonly int    $provided,
        private readonly int    $required,
        private readonly string $updated,
        private readonly string $downloadUrl,
        private readonly string $manifestUrl,
        private readonly string $coreVersion,
        private readonly string $sha256 = '',
        private readonly string $signature = '',
        private readonly string $type = 'core',
        private readonly string $component = 'xoops',
        private readonly int $revision = 1,
        private readonly array $compatibleVersions = [],
        private readonly int $schema = 1,
    ) {}

    // ── Accessors ──────────────────────────────────────────────────────────

    public function getLanguage(): string    { return $this->language;    }
    /** Canonical storage tag; signaturePayload() retains the publisher's original spelling. */
    public function getCode(): string
    {
        return \Xmf\I18n\Locale\LocaleTag::normalize($this->code) ?? $this->code;
    }
    public function getName(): string        { return $this->name;        }
    public function getNativeName(): string  { return $this->nativeName;  }
    public function isRtl(): bool            { return $this->rtl;         }
    public function getLifecycle(): string   { return $this->lifecycle;   }
    public function getCoverage(): float     { return $this->coverage;    }
    public function getProvided(): int       { return $this->provided;    }
    public function getRequired(): int       { return $this->required;    }
    public function getUpdated(): string     { return $this->updated;     }
    public function getDownloadUrl(): string { return $this->downloadUrl; }
    public function getManifestUrl(): string { return $this->manifestUrl; }
    public function getCoreVersion(): string { return $this->coreVersion; }
    public function getSha256(): string      { return $this->sha256;      }
    public function getSignature(): string   { return $this->signature;   }
    public function getType(): string { return $this->type; }
    public function getComponent(): string { return $this->component; }
    public function getRevision(): int { return $this->revision; }

    /**
     * Exact matching, an official publisher's explicit compatibility declaration, or, for a Core
     * pack, a test release of its version: the 2.8.0 pack is the one for 2.8.0-Alpha1.
     */
    public function supportsVersion(string $version): bool
    {
        return $version === $this->coreVersion || in_array($version, $this->compatibleVersions, true)
            || ($this->type === 'core' && self::finalVersion($version) === $this->coreVersion);
    }

    /**
     * The version a test release leads to: 2.8.0 for 2.8.0-Alpha1. Other versions are returned unchanged.
     *
     * @param string $version version of a site or pack
     *
     * @return string
     */
    public static function finalVersion(string $version): string
    {
        $isTestRelease = preg_match('/^(\d+\.\d+\.\d+)[-.]?(?:dev|alpha|beta|rc)[-.]?\d*$/iD', $version, $match);

        return $isTestRelease === 1 ? $match[1] : $version;
    }

    /** Stable signed identity; the digest binds every archive byte. */
    public function signaturePayload(): string
    {
        if ($this->schema === 2 || $this->type !== 'core' || $this->revision !== 1 || $this->compatibleVersions !== []) {
            return json_encode(['xoops-language-pack-v2', $this->language, $this->code, $this->type,
                $this->component, $this->coreVersion, $this->revision, $this->compatibleVersions,
                strtolower($this->sha256)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }
        return implode("\n", ['xoops-language-pack-v1', $this->language, $this->code, $this->coreVersion, strtolower($this->sha256)]);
    }

    public function hasChecksum(): bool
    {
        return 1 === preg_match('/^[a-f0-9]{64}$/D', strtolower($this->sha256));
    }

    /** Compare the receipt without treating two absent checksums as an installed package. */
    public function matchesInstalled(?array $receipt): bool
    {
        if ($receipt === null || ($receipt['coreVersion'] ?? '') !== $this->coreVersion
            || ($receipt['revision'] ?? 1) !== $this->revision) {
            return false;
        }
        if ($this->hasChecksum()) {
            return hash_equals(strtolower($this->sha256), $receipt['archiveSha256'] ?? '');
        }
        return ($receipt['downloadUrl'] ?? '') === $this->downloadUrl
            && ($receipt['updated'] ?? '') === $this->updated;
    }

    public function isComplete(): bool
    {
        return $this->coverage >= 100.0;
    }

    public function isUsable(): bool
    {
        return $this->coverage >= self::USABLE_PERCENT;
    }

    public function isActive(): bool
    {
        return $this->lifecycle === 'active';
    }

    // ── Factory ────────────────────────────────────────────────────────────

    /**
     * Build from a decoded manifest JSON array (the entry under core[version]).
     *
     * @param string               $language    Language folder name
     * @param array<string,mixed>  $rootMeta    Root-level manifest fields
     * @param array<string,mixed>  $coreEntry   Entry from manifest.core[coreVersion]
     * @param string               $coreVersion e.g. '2.7.0'
     */
    public static function fromManifest(
        string $language,
        array  $rootMeta,
        array  $coreEntry,
        string $coreVersion,
        string $type = 'core',
        string $component = 'xoops',
    ): self {
        foreach (['sha256', 'checksum', 'signature'] as $field) {
            if (array_key_exists($field, $coreEntry) && !is_string($coreEntry[$field])) {
                throw new InvalidArgumentException('Invalid language package integrity metadata.');
            }
        }
        $compatible = $coreEntry['compatible_versions'] ?? [];
        if (!in_array($type, ['core', 'module'], true) || ($type === 'core' && $component !== 'xoops')
            || !is_array($compatible) || !array_is_list($compatible) || count($compatible) > 100
            || count(array_filter($compatible, 'is_string')) !== count($compatible)
            || !is_int($coreEntry['revision'] ?? 1) || ($coreEntry['revision'] ?? 1) < 1
            || !in_array($coreEntry['schema'] ?? 1, [1, 2], true)) {
            throw new InvalidArgumentException('Invalid language package metadata.');
        }
        return new self(
            language:    $language,
            code:        (string) ($rootMeta['code']        ?? $language),
            name:        (string) ($rootMeta['name']        ?? $language),
            nativeName:  (string) ($rootMeta['nativeName']  ?? $language),
            rtl:         (bool)   ($rootMeta['rtl']         ?? false),
            lifecycle:   (string) ($coreEntry['lifecycle']  ?? 'active'),
            coverage:    (float)  ($coreEntry['coverage']   ?? 0.0),
            provided:    (int)    ($coreEntry['provided']   ?? 0),
            required:    (int)    ($coreEntry['required']   ?? 0),
            updated:     (string) ($coreEntry['updated']    ?? ''),
            downloadUrl: (string) ($coreEntry['download']   ?? ''),
            manifestUrl: (string) ($coreEntry['manifest_url'] ?? ''),
            coreVersion: $coreVersion,
            sha256:      strtolower((string) ($coreEntry['sha256'] ?? $coreEntry['checksum'] ?? '')),
            signature:   (string) ($coreEntry['signature'] ?? ''),
            type: $type,
            component: $component,
            revision: $coreEntry['revision'] ?? 1,
            compatibleVersions: $compatible,
            schema: $coreEntry['schema'] ?? 1,
        );
    }
}
