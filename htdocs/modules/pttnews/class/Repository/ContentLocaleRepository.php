<?php

declare(strict_types=1);

namespace XoopsModules\Pttnews\Repository;

use DomainException;
use RuntimeException;
use Xmf\I18n\Locale\LegacyCodes;
use Xmf\I18n\Locale\LocaleTag;
use XoopsDatabaseFactory;
use XoopsModules\Pttnews\ContentLocaleService;
use XoopsMySQLDatabase;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

final class ContentLocaleRepository
{
    private const DEFAULTS = [
        ['tag' => 'en_US', 'native_name' => 'English', 'fallback_tag' => '', 'weight' => 10],
        ['tag' => 'de', 'native_name' => 'Deutsch', 'fallback_tag' => 'en_US', 'weight' => 20],
        ['tag' => 'ar', 'native_name' => 'العربية', 'fallback_tag' => 'en_US', 'weight' => 30],
        ['tag' => 'fr', 'native_name' => 'Français', 'fallback_tag' => 'en_US', 'weight' => 40],
        ['tag' => 'es', 'native_name' => 'Español', 'fallback_tag' => 'en_US', 'weight' => 50],
    ];

    private readonly XoopsMySQLDatabase $db;
    private readonly string $table;

    public function __construct(?XoopsMySQLDatabase $db = null)
    {
        $connection = $db ?? XoopsDatabaseFactory::getDatabaseConnection();
        if (!($connection instanceof XoopsMySQLDatabase)) {
            throw new RuntimeException('PTT News requires the XOOPS MySQL database driver.');
        }
        $this->db    = $connection;
        $this->table = $this->db->prefix('pttnews_locale');
    }

    /** @return list<array<string, mixed>> */
    public function all(bool $enabledOnly = false): array
    {
        $where = $enabledOnly ? ' WHERE is_enabled = 1' : '';
        $sql = "SELECT locale_id, tag, native_name, fallback_tag, is_enabled, weight FROM {$this->table}{$where} ORDER BY weight, tag";
        $result = $this->db->query($sql);
        if (!$this->db->isResultSet($result) || !($result instanceof \mysqli_result)) {
            return [];
        }

        $available = $this->uiLocaleTags();
        $rows = [];
        while (false !== ($row = $this->db->fetchArray($result))) {
            $tag = (string) $row['tag'];
            $row['locale_id']         = (int) $row['locale_id'];
            $row['is_enabled']        = (bool) $row['is_enabled'];
            $row['weight']            = (int) $row['weight'];
            $row['native_name']       = trim((string) $row['native_name']) ?: ContentLocaleService::nativeName($tag);
            $row['ui_pack_available'] = isset($available[$tag]);
            $rows[] = $row;
        }

        return $rows;
    }

    /** @return array<string, mixed>|null */
    public function find(int $localeId): ?array
    {
        foreach ($this->all() as $row) {
            if ((int) $row['locale_id'] === $localeId) {
                return $row;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $values */
    public function save(array $values): int
    {
        $id  = max(0, (int) ($values['locale_id'] ?? 0));
        $tag = LocaleTag::normalize((string) ($values['tag'] ?? ''));
        if (null === $tag || mb_strlen($tag, 'UTF-8') > 35) {
            throw new RuntimeException('Use a valid locale tag.');
        }
        $fallback = trim((string) ($values['fallback_tag'] ?? ''));
        $fallback = '' === $fallback ? '' : (LocaleTag::normalize($fallback) ?? throw new RuntimeException('Use a valid fallback locale tag.'));
        if (mb_strlen($fallback, 'UTF-8') > 35) {
            throw new RuntimeException('Use a valid fallback locale tag.');
        }
        if ($tag === $fallback) {
            throw new DomainException('A content language cannot fall back to itself.');
        }
        $name = trim((string) ($values['native_name'] ?? '')) ?: ContentLocaleService::nativeName($tag);
        if (mb_strlen($name, 'UTF-8') > 100) {
            throw new RuntimeException('The native language label is too long.');
        }

        $rows = [];
        foreach ($this->all() as $row) {
            if ((int) $row['locale_id'] !== $id) {
                $rows[(string) $row['tag']] = $row;
            }
        }
        $rows[$tag] = ['tag' => $tag, 'fallback_tag' => $fallback];
        ContentLocaleService::assertNoFallbackCycles($rows);

        $sets = [
            'tag = ' . $this->db->quote($tag),
            'native_name = ' . $this->db->quote($name),
            'fallback_tag = ' . $this->db->quote($fallback),
            'is_enabled = ' . (!empty($values['is_enabled']) ? '1' : '0'),
            'weight = ' . (int) ($values['weight'] ?? 0),
        ];
        if ($id > 0) {
            $sql = "UPDATE {$this->table} SET " . implode(', ', $sets) . " WHERE locale_id = {$id}";
        } else {
            $sql = "INSERT INTO {$this->table} SET " . implode(', ', $sets);
        }
        if (!$this->db->exec($sql)) {
            throw new RuntimeException('The content language could not be saved.');
        }

        return $id > 0 ? $id : (int) $this->db->getInsertId();
    }

    public function delete(int $localeId): void
    {
        $sql = "DELETE FROM {$this->table} WHERE locale_id = {$localeId}";
        if (!$this->db->exec($sql)) {
            throw new RuntimeException('The content language could not be removed.');
        }
    }

    public function seedDefaultsIfEmpty(): int
    {
        if ([] !== $this->all()) {
            return 0;
        }
        $inserted = 0;
        foreach (self::DEFAULTS as $row) {
            $row['is_enabled'] = 1;
            $this->save($row);
            ++$inserted;
        }

        return $inserted;
    }

    /** @param list<string> $storedTags */
    public function seedMissingStoredLocales(array $storedTags): int
    {
        $rows     = $this->all();
        $existing = array_map(static fn (array $row): string => (string) $row['tag'], $rows);
        $weight   = array_reduce($rows, static fn (int $max, array $row): int => max($max, (int) $row['weight']), 0);
        $inserted = 0;
        foreach (self::missingTags($storedTags, $existing) as $tag) {
            $base = LocaleTag::of($tag)?->baseLanguage();
            $this->save([
                'tag' => $tag,
                'native_name' => '',
                'fallback_tag' => null !== $base && $base !== $tag && in_array($base, $existing, true) ? $base : 'en_US',
                'is_enabled' => 1,
                'weight' => $weight += 10,
            ]);
            $existing[] = $tag;
            ++$inserted;
        }

        return $inserted;
    }

    /** @param list<string> $storedTags @param list<string> $existingTags @return list<string> */
    public static function missingTags(array $storedTags, array $existingTags): array
    {
        $missing = [];
        foreach ($storedTags as $rawTag) {
            $tag = LocaleTag::normalize($rawTag);
            if (null !== $tag && !in_array($tag, $existingTags, true) && !in_array($tag, $missing, true)) {
                $missing[] = $tag;
            }
        }

        return $missing;
    }

    /** @return array<string, true> */
    private function uiLocaleTags(): array
    {
        $tags = [];
        try {
            require_once XOOPS_ROOT_PATH . '/class/language/LanguagePackSecurityPolicy.php';
            require_once XOOPS_ROOT_PATH . '/class/language/InstalledLanguagePackDiscovery.php';
            $varPath = defined('XOOPS_VAR_PATH') ? XOOPS_VAR_PATH : dirname(XOOPS_ROOT_PATH) . '/xoops_data';
            foreach ((new \InstalledLanguagePackDiscovery(XOOPS_ROOT_PATH, $varPath))->all() as $pack) {
                $tag = LocaleTag::normalize((string) ($pack['tag'] ?? ''));
                if (null !== $tag) {
                    $tags[$tag] = true;
                }
            }
        } catch (\Throwable) {
            // Fall back to physical legacy packs without treating registry rows as files.
            foreach (glob(XOOPS_ROOT_PATH . '/language/*/global.php') ?: [] as $path) {
                $tag = LegacyCodes::toTag(basename(dirname($path)));
                if (null !== $tag) {
                    $tags[$tag] = true;
                }
            }
        }

        return $tags;
    }
}
