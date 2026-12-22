<?php

declare(strict_types=1);

namespace XoopsModules\Pttnews;

use DomainException;
use Xmf\I18n\Direction;
use Xmf\I18n\Locale\LocaleTag;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

final class ContentLocaleService
{
    /** @var array<string, array<string, mixed>> */
    private array $rows = [];

    /** @param list<array<string, mixed>> $rows */
    public function __construct(array $rows)
    {
        foreach ($rows as $row) {
            $tag = LocaleTag::normalize((string) ($row['tag'] ?? ''));
            if (null === $tag) {
                continue;
            }
            $row['tag']          = $tag;
            $row['native_name']  = trim((string) ($row['native_name'] ?? '')) ?: self::nativeName($tag);
            $row['fallback_tag'] = LocaleTag::normalize((string) ($row['fallback_tag'] ?? '')) ?? '';
            $row['is_enabled']   = !empty($row['is_enabled']);
            $row['weight']       = (int) ($row['weight'] ?? 0);
            $row['direction']    = Direction::dir($tag);
            $row['is_removed']   = false;
            $this->rows[$tag]    = $row;
        }
        uasort($this->rows, static fn (array $a, array $b): int => [$a['weight'], $a['tag']] <=> [$b['weight'], $b['tag']]);
        self::assertNoFallbackCycles($this->rows);
    }

    public function select(string $requested, string $moduleDefault, string $siteDefault): string
    {
        $enabled = array_filter($this->rows, static fn (array $row): bool => (bool) $row['is_enabled']);
        $requestedTag = LocaleTag::normalize($requested);
        $requestedBase = null === $requestedTag ? null : LocaleTag::of($requestedTag)?->baseLanguage();
        foreach ([$requestedTag, $requestedBase, $moduleDefault, $siteDefault, 'en_US'] as $candidate) {
            if (null === $candidate) {
                continue;
            }
            $tag = LocaleTag::normalize($candidate);
            if (null !== $tag && isset($enabled[$tag])) {
                return $tag;
            }
        }

        return (string) (array_key_first($enabled) ?? 'en_US');
    }

    /** @return list<string> */
    public function chain(string $requested, string $moduleDefault, string $siteDefault): array
    {
        $enabled = array_filter($this->rows, static fn (array $row): bool => (bool) $row['is_enabled']);
        $chain   = [];
        $add = static function (?string $candidate) use (&$chain, $enabled): void {
            $tag = LocaleTag::normalize((string) $candidate);
            if (null === $tag || isset($chain[$tag])) {
                return;
            }
            if (isset($enabled[$tag]) || 'en_US' === $tag) {
                $chain[$tag] = true;
            }
        };

        $current = LocaleTag::normalize($requested);
        $seen    = [];
        while (null !== $current && !isset($seen[$current])) {
            $seen[$current] = true;
            $add($current);
            $base = LocaleTag::of($current)?->baseLanguage();
            if (null !== $base && $base !== $current) {
                $add($base);
            }
            $fallback = (string) ($this->rows[$current]['fallback_tag'] ?? '');
            $current  = '' === $fallback ? null : $fallback;
        }
        $add($moduleDefault);
        $add($siteDefault);
        $add('en_US');

        return array_keys($chain);
    }

    public function direction(string $tag): string
    {
        return Direction::dir($tag);
    }

    /** @return array<string, array<string, mixed>> */
    public function enabledRows(): array
    {
        return array_filter($this->rows, static fn (array $row): bool => (bool) $row['is_enabled']);
    }

    /**
     * Keep disabled registry rows and stored translations whose registry row was removed visible to editors.
     *
     * @param array<string, array<string, string>> $translations
     * @return array<string, array<string, mixed>>
     */
    public function editorRows(array $translations): array
    {
        $rows = $this->rows;
        foreach ($translations as $rawTag => $translation) {
            $tag = LocaleTag::normalize((string) $rawTag);
            if (null === $tag || isset($rows[$tag])) {
                continue;
            }
            $rows[$tag] = [
                'tag' => $tag,
                'native_name' => self::nativeName($tag),
                'fallback_tag' => '',
                'is_enabled' => false,
                'weight' => PHP_INT_MAX,
                'direction' => Direction::dir($tag),
                'is_removed' => true,
            ];
        }

        return $rows;
    }

    /**
     * Build progressive editor rows without losing posted or stored translations.
     *
     * Disabled and removed locales are retained only when their translation is
     * already present. New choices are limited to enabled registry rows.
     *
     * @param array<string, array<string, string>> $translations
     * @param list<string> $activeTags
     * @return array{
     *     rows: array<string, array<string, mixed>>,
     *     available: array<string, array<string, mixed>>
     * }
     */
    public function editorState(
        array $translations,
        array $activeTags = [],
        string $addTag = '',
        string $preferredTag = '',
    ): array {
        $allRows = $this->editorRows($translations);
        $selected = [];

        foreach (array_keys($translations) as $tag) {
            $normalized = LocaleTag::normalize((string) $tag);
            if (null !== $normalized && isset($allRows[$normalized])) {
                $selected[$normalized] = true;
            }
        }
        foreach ([...$activeTags, $addTag, $preferredTag] as $tag) {
            $normalized = LocaleTag::normalize((string) $tag);
            if (null === $normalized || !isset($allRows[$normalized])) {
                continue;
            }
            if (!empty($allRows[$normalized]['is_enabled']) || isset($translations[$normalized])) {
                $selected[$normalized] = true;
            }
        }

        if ([] === $selected) {
            $firstEnabled = array_key_first($this->enabledRows());
            if (null !== $firstEnabled) {
                $selected[$firstEnabled] = true;
            }
        }

        $rows = [];
        $available = [];
        foreach ($allRows as $tag => $row) {
            if (isset($selected[$tag])) {
                $row['translation'] = $translations[$tag] ?? [];
                $rows[$tag] = $row;
            } elseif (!empty($row['is_enabled'])) {
                $available[$tag] = $row;
            }
        }

        return ['rows' => $rows, 'available' => $available];
    }

    /** @param array<string, array<string, mixed>> $rows */
    public static function assertNoFallbackCycles(array $rows): void
    {
        foreach ($rows as $start => $unused) {
            $seen    = [];
            $current = (string) $start;
            while ('' !== $current && isset($rows[$current])) {
                if (isset($seen[$current])) {
                    throw new DomainException('Content-language fallback cycle detected.');
                }
                $seen[$current] = true;
                $current = (string) ($rows[$current]['fallback_tag'] ?? '');
            }
        }
    }

    public static function nativeName(string $tag): string
    {
        if (class_exists(\Locale::class)) {
            $bcp47 = str_replace('_', '-', $tag);
            $name  = \Locale::getDisplayName($bcp47, $bcp47);
            if (is_string($name) && '' !== trim($name)) {
                return $name;
            }
        }

        return $tag;
    }
}
