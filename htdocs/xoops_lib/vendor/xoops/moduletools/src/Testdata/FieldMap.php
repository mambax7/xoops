<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Testdata;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

use Xoops\ModuleTools\Internal\PathContainment;

/**
 * Loads and strictly validates a module's config/testdata-map.yml before any write occurs.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */
final readonly class FieldMap
{
    public const FORMAT_VERSION    = 1;
    public const MAP_RELATIVE_PATH = 'config/testdata-map.yml';

    private const MAX_FILE_BYTES = 1048576;

    /** @var list<string> */
    private const ROOT_KEYS = ['format', 'module', 'locales', 'tables'];

    /** @var list<string> */
    private const GLOBAL_XOOPS_TABLES = [
        'avatar',
        'avatar_user_link',
        'banner',
        'bannerclient',
        'bannerfinish',
        'block_module_link',
        'cache_model',
        'config',
        'configcategory',
        'configoption',
        'group_permission',
        'groups',
        'groups_users_link',
        'image',
        'imagebody',
        'imagecategory',
        'imgset',
        'imgset_tplset_link',
        'imgsetimg',
        'modules',
        'newblocks',
        'online',
        'priv_msgs',
        'protector_access',
        'protector_log',
        'ranks',
        'session',
        'smiles',
        'tplfile',
        'tplset',
        'tplsource',
        'users',
        'xoopscomments',
        'xoopsnotifications',
    ];

    /**
     * @param array<string, string> $locales
     * @param list<TableSpec>       $tables
     */
    private function __construct(
        private int $format,
        private string $module,
        private array $locales,
        private array $tables,
    ) {
    }

    /**
     * Load and validate config/testdata-map.yml from an installed module directory.
     *
     * @param null|string       $expectedModule When given, requires root `module` to match.
     * @param null|list<string> $declaredTables When given, verifies exact 1:1 coverage with xoops_version tables.
     */
    public static function load(
        string $modulePath,
        ?string $expectedModule = null,
        ?array $declaredTables = null,
    ): self {
        if ('' === $modulePath || !PathContainment::isSafePath($modulePath)) {
            throw new FieldMapException('Invalid module path.');
        }

        $cleanModulePath = \rtrim($modulePath, "/\\");
        if (PathContainment::isLink($cleanModulePath) || !\is_dir($cleanModulePath)) {
            throw new FieldMapException('Module directory does not exist or is a link.');
        }

        $realModulePath = \realpath($cleanModulePath);
        if (false === $realModulePath || !\is_dir($realModulePath)) {
            throw new FieldMapException('Unable to resolve module directory.');
        }

        $configDir = $cleanModulePath . '/config';
        if (PathContainment::isLink($configDir) || !\is_dir($configDir)) {
            throw new FieldMapException('Module config directory does not exist or is a link.');
        }

        $mapPath = $cleanModulePath . '/' . self::MAP_RELATIVE_PATH;
        if (PathContainment::isLink($mapPath) || !\file_exists($mapPath) || !\is_file($mapPath)) {
            throw new FieldMapException('Module testdata map file does not exist or is a link.');
        }

        $realMapPath = \realpath($mapPath);
        if (
            false === $realMapPath
            || !PathContainment::isInside($realMapPath, $realModulePath)
            || ('/' === \DIRECTORY_SEPARATOR && !PathContainment::isInsideByIdentity($realMapPath, $realModulePath))
        ) {
            throw new FieldMapException('Field map path escapes the module directory.');
        }

        $size = @\filesize($realMapPath);
        if (false === $size || $size > self::MAX_FILE_BYTES) {
            throw new FieldMapException('Field map file is unreadable or exceeds the maximum allowed size.');
        }

        $yaml = @\file_get_contents($realMapPath);
        if (!\is_string($yaml)) {
            throw new FieldMapException('Unable to read field map file.');
        }

        $expected = $expectedModule ?? \basename($realModulePath);

        return self::fromYaml($yaml, $expected, $declaredTables);
    }

    /**
     * Static check: does the given module directory ship a valid config/testdata-map.yml?
     * Never throws.
     *
     * @param null|list<string> $declaredTables
     */
    public static function hasValidMap(
        string $modulePath,
        ?string $expectedModule = null,
        ?array $declaredTables = null,
    ): bool {
        try {
            self::load($modulePath, $expectedModule, $declaredTables);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Parse and validate a raw UTF-8 YAML field map string.
     *
     * @param null|string       $expectedModule When given, requires root `module` to match.
     * @param null|list<string> $declaredTables When given, verifies exact 1:1 coverage with xoops_version tables.
     */
    public static function fromYaml(
        string $yaml,
        ?string $expectedModule = null,
        ?array $declaredTables = null,
    ): self {
        $data = StrictYamlParser::parse($yaml);
        if (!\is_array($data) || [] === $data || \array_is_list($data)) {
            throw new FieldMapException('Field map root must be a YAML mapping.');
        }

        self::assertExactKeys($data, self::ROOT_KEYS, 'root');

        $format = $data['format'];
        if (self::FORMAT_VERSION !== $format) {
            throw new FieldMapException('Field map format must be integer 1.');
        }

        $module = $data['module'];
        if (!\is_string($module) || 1 !== \preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $module)) {
            throw new FieldMapException('Field map module must be a valid module directory name.');
        }
        if (null !== $expectedModule && '' !== $expectedModule && $module !== $expectedModule) {
            throw new FieldMapException(\sprintf('Field map module "%s" does not match expected "%s".', $module, $expectedModule));
        }

        $locales = self::parseLocales($data['locales']);
        $tables  = self::parseTables($data['tables'], $declaredTables);

        return new self(self::FORMAT_VERSION, $module, $locales, $tables);
    }

    public function format(): int
    {
        return $this->format;
    }

    public function module(): string
    {
        return $this->module;
    }

    /**
     * @return array<string, string>
     */
    public function locales(): array
    {
        return $this->locales;
    }

    public function localeFor(string $language): ?string
    {
        return $this->locales[$language] ?? null;
    }

    /**
     * Ordered tables as declared in config/testdata-map.yml.
     *
     * @return list<TableSpec>
     */
    public function tables(): array
    {
        return $this->tables;
    }

    public function table(string $name): ?TableSpec
    {
        foreach ($this->tables as $table) {
            if ($table->name() === $name) {
                return $table;
            }
        }

        return null;
    }

    /**
     * Generated tables in parent-first insertion order.
     *
     * @return list<TableSpec>
     */
    public function generatedTables(): array
    {
        $generated = [];
        foreach ($this->tables as $table) {
            if ($table->isGenerated()) {
                $generated[] = $table;
            }
        }

        return $generated;
    }

    /**
     * The single table declared with `rows: count`.
     */
    public function primaryTable(): TableSpec
    {
        foreach ($this->tables as $table) {
            if ($table->usesRequestCount()) {
                return $table;
            }
        }

        throw new FieldMapException('Field map has no primary count table.');
    }

    /**
     * Tables cleared on Replace (dependents first, generated and empty only; keep excluded).
     *
     * @return list<TableSpec>
     */
    public function replaceableTables(): array
    {
        $targets = [];
        foreach (\array_reverse($this->tables) as $table) {
            if (!$table->isKeep()) {
                $targets[] = $table;
            }
        }

        return $targets;
    }

    /**
     * @return array<string, string>
     */
    private static function parseLocales(mixed $raw): array
    {
        if (!\is_array($raw) || [] === $raw || \array_is_list($raw)) {
            throw new FieldMapException('Field map locales must be a non-empty language-to-locale mapping.');
        }

        $locales = [];
        foreach ($raw as $language => $locale) {
            if (!\is_string($language) || 1 !== \preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $language)) {
                throw new FieldMapException('Field map locale language key must be a valid folder name.');
            }
            if (!\is_string($locale) || 1 !== \preg_match('/^[a-z]{2,3}_[A-Z]{2}$/D', $locale)) {
                throw new FieldMapException(\sprintf('Invalid Faker locale "%s" for language "%s".', \is_scalar($locale) ? (string) $locale : \get_debug_type($locale), $language));
            }
            $locales[$language] = $locale;
        }

        return $locales;
    }

    /**
     * @param null|list<string> $declaredTables
     *
     * @return list<TableSpec>
     */
    private static function parseTables(mixed $raw, ?array $declaredTables): array
    {
        if (!\is_array($raw) || [] === $raw || !\array_is_list($raw)) {
            throw new FieldMapException('Field map tables must be a non-empty list.');
        }

        $tables         = [];
        $seenNames      = [];
        $generatedByKey = [];
        $countTables    = 0;
        $referenceNow   = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        foreach ($raw as $index => $entry) {
            if (!\is_array($entry) || \array_is_list($entry)) {
                throw new FieldMapException(\sprintf('Table entry #%d must be a mapping.', $index));
            }
            if (!\array_key_exists('name', $entry) || !\array_key_exists('rows', $entry)) {
                throw new FieldMapException(\sprintf('Table entry #%d requires "name" and "rows".', $index));
            }

            $name = $entry['name'];
            if (!self::isValidIdentifier($name)) {
                throw new FieldMapException(\sprintf('Invalid table name in entry #%d.', $index));
            }

            $lowerName = \strtolower($name);
            if (isset($seenNames[$lowerName])) {
                throw new FieldMapException(\sprintf('Duplicate table "%s" in field map.', $name));
            }
            if (\in_array($lowerName, self::GLOBAL_XOOPS_TABLES, true)) {
                throw new FieldMapException(\sprintf('Global XOOPS table "%s" is not allowed in field map.', $name));
            }
            $seenNames[$lowerName] = $name;

            $rows = $entry['rows'];
            if (TableSpec::POLICY_KEEP === $rows || TableSpec::POLICY_EMPTY === $rows) {
                self::assertExactKeys($entry, ['name', 'rows'], \sprintf('table "%s"', $name));
                $tables[] = TableSpec::POLICY_KEEP === $rows
                    ? TableSpec::keep($name)
                    : TableSpec::emptyTable($name);
                continue;
            }

            self::assertExactKeys($entry, ['name', 'key', 'rows', 'fields'], \sprintf('table "%s"', $name));

            $key = $entry['key'];
            if (!self::isValidIdentifier($key)) {
                throw new FieldMapException(\sprintf('Table "%s" must declare a valid primary key column.', $name));
            }

            $usesRequestCount = false;
            $fixedCount       = null;
            if ('count' === $rows) {
                $usesRequestCount = true;
                ++$countTables;
            } elseif (\is_int($rows) && $rows >= 1 && $rows <= GenerationRequest::MAX_COUNT) {
                $fixedCount = $rows;
            } else {
                throw new FieldMapException(\sprintf(
                    'Table "%s" rows must be "count", a positive integer no greater than %d, "keep", or "empty".',
                    $name,
                    GenerationRequest::MAX_COUNT
                ));
            }

            $fieldsRaw = $entry['fields'];
            if (!\is_array($fieldsRaw) || [] === $fieldsRaw || \array_is_list($fieldsRaw)) {
                throw new FieldMapException(\sprintf('Table "%s" fields must be a non-empty mapping.', $name));
            }

            $fields = [];
            foreach ($fieldsRaw as $column => $specRaw) {
                if (!self::isValidIdentifier($column)) {
                    throw new FieldMapException(\sprintf('Table "%s" contains an invalid column name.', $name));
                }
                if (\strtolower($column) === \strtolower($key)) {
                    throw new FieldMapException(\sprintf('Table "%s" must omit generated key column "%s" from fields.', $name, $key));
                }
                $fields[$column] = self::parseFieldSpec($name, $column, $specRaw, $generatedByKey, $referenceNow);
            }

            $generatedByKey[$name] = $key;
            $tables[] = TableSpec::generated($name, $key, $usesRequestCount, $fixedCount, $fields);
        }

        if (1 !== $countTables) {
            throw new FieldMapException(\sprintf('Field map must declare exactly one table with rows: count (found %d).', $countTables));
        }

        if (null !== $declaredTables) {
            self::assertDeclaredTableCoverage($seenNames, $declaredTables);
        }

        return $tables;
    }

    /**
     * @param array<string, string> $earlierGeneratedKeys
     */
    private static function parseFieldSpec(
        string $table,
        string $column,
        mixed $raw,
        array $earlierGeneratedKeys,
        \DateTimeImmutable $referenceNow,
    ): FieldSpec {
        if (null === $raw || \is_string($raw) || \is_int($raw) || \is_bool($raw) || \is_float($raw)) {
            return FieldSpec::literal($raw);
        }

        if (!\is_array($raw) || \array_is_list($raw) || 1 !== \count($raw)) {
            throw new FieldMapException(\sprintf('Field %s.%s must be a literal scalar or a single-key provider mapping.', $table, $column));
        }

        $provider = \array_key_first($raw);
        if (!\is_string($provider)) {
            throw new FieldMapException(\sprintf('Invalid provider key for %s.%s.', $table, $column));
        }
        $arg = $raw[$provider];

        return match ($provider) {
            FieldSpec::KIND_REF    => self::parseRefSpec($table, $column, $arg, $earlierGeneratedKeys),
            FieldSpec::KIND_TEXT   => self::parseTextSpec($table, $column, $arg),
            FieldSpec::KIND_DATE   => self::parseDateSpec($table, $column, $arg, $referenceNow),
            FieldSpec::KIND_INT    => self::parseIntSpec($table, $column, $arg),
            FieldSpec::KIND_CHOICE => self::parseChoiceSpec($table, $column, $arg),
            FieldSpec::KIND_USER   => self::parseUserSpec($table, $column, $arg),
            FieldSpec::KIND_UNIQUE => self::parseUniqueSpec($table, $column, $arg),
            FieldSpec::KIND_EMAIL  => self::parseEmailSpec($table, $column, $arg),
            default => throw new FieldMapException(\sprintf('Unknown provider "%s" for %s.%s.', $provider, $table, $column)),
        };
    }

    /**
     * @param array<string, string> $earlierGeneratedKeys
     */
    private static function parseRefSpec(string $table, string $column, mixed $arg, array $earlierGeneratedKeys): FieldSpec
    {
        if (!\is_string($arg) || 1 !== \preg_match('/^([A-Za-z_][A-Za-z0-9_]{0,63})\.([A-Za-z_][A-Za-z0-9_]{0,63})$/D', $arg, $m)) {
            throw new FieldMapException(\sprintf('Invalid ref specification for %s.%s; expected "table.key".', $table, $column));
        }

        $targetTable  = $m[1];
        $targetColumn = $m[2];

        if (!isset($earlierGeneratedKeys[$targetTable])) {
            throw new FieldMapException(\sprintf('Invalid reference %s.%s -> %s: target must be an earlier generated table.', $table, $column, $arg));
        }
        if ($earlierGeneratedKeys[$targetTable] !== $targetColumn) {
            throw new FieldMapException(\sprintf('Invalid reference %s.%s -> %s: target column must match generated key "%s".', $table, $column, $arg, $earlierGeneratedKeys[$targetTable]));
        }

        return FieldSpec::ref($targetTable, $targetColumn);
    }

    private static function parseTextSpec(string $table, string $column, mixed $arg): FieldSpec
    {
        if (!\is_int($arg) || $arg < 10) {
            throw new FieldMapException(\sprintf('Text provider limit for %s.%s must be an integer >= 10.', $table, $column));
        }

        return FieldSpec::text($arg);
    }

    private static function parseDateSpec(
        string $table,
        string $column,
        mixed $arg,
        \DateTimeImmutable $referenceNow,
    ): FieldSpec {
        if (!\is_array($arg) || !\array_is_list($arg) || 2 !== \count($arg)) {
            throw new FieldMapException(\sprintf('Date range for %s.%s must be a two-element list [start, end].', $table, $column));
        }

        [$minRaw, $maxRaw] = $arg;
        $minDt = self::resolveDateBound($minRaw, $referenceNow, $table, $column);
        $maxDt = self::resolveDateBound($maxRaw, $referenceNow, $table, $column);

        if ($minDt > $maxDt) {
            throw new FieldMapException(\sprintf('Reversed date range for %s.%s.', $table, $column));
        }

        /** @var string|int $minBound */
        $minBound = $minRaw;
        /** @var string|int $maxBound */
        $maxBound = $maxRaw;

        return FieldSpec::date($minBound, $maxBound);
    }

    private static function resolveDateBound(
        mixed $bound,
        \DateTimeImmutable $referenceNow,
        string $table,
        string $column,
    ): \DateTimeImmutable {
        if (\is_int($bound)) {
            return $referenceNow->setTimestamp($bound);
        }
        if (!\is_string($bound) || '' === \trim($bound)) {
            throw new FieldMapException(\sprintf('Invalid date bound in %s.%s.', $table, $column));
        }
        if ('now' === \strtolower(\trim($bound))) {
            return $referenceNow;
        }

        $ts = \strtotime($bound, $referenceNow->getTimestamp());
        if (false === $ts) {
            throw new FieldMapException(\sprintf('Invalid date bound "%s" in %s.%s.', $bound, $table, $column));
        }

        return $referenceNow->setTimestamp($ts);
    }

    private static function parseIntSpec(string $table, string $column, mixed $arg): FieldSpec
    {
        if (!\is_array($arg) || !\array_is_list($arg) || 2 !== \count($arg)) {
            throw new FieldMapException(\sprintf('Integer range for %s.%s must be a two-element list [min, max].', $table, $column));
        }
        [$min, $max] = $arg;
        if (!\is_int($min) || !\is_int($max)) {
            throw new FieldMapException(\sprintf('Integer range bounds for %s.%s must be integers.', $table, $column));
        }
        if ($min > $max) {
            throw new FieldMapException(\sprintf('Reversed integer range [%d, %d] for %s.%s.', $min, $max, $table, $column));
        }

        return FieldSpec::intRange($min, $max);
    }

    private static function parseChoiceSpec(string $table, string $column, mixed $arg): FieldSpec
    {
        if (!\is_array($arg) || [] === $arg || !\array_is_list($arg)) {
            throw new FieldMapException(\sprintf('Choice provider for %s.%s must be a non-empty list.', $table, $column));
        }

        foreach ($arg as $item) {
            if (null !== $item && !\is_string($item) && !\is_int($item) && !\is_bool($item) && !\is_float($item)) {
                throw new FieldMapException(\sprintf('Choice provider for %s.%s may contain only scalar literals.', $table, $column));
            }
        }

        /** @var non-empty-list<string|int|float|bool|null> $arg */
        return FieldSpec::choice($arg);
    }

    private static function parseUserSpec(string $table, string $column, mixed $arg): FieldSpec
    {
        if ('current' !== $arg) {
            throw new FieldMapException(\sprintf('User provider for %s.%s must be "current".', $table, $column));
        }

        return FieldSpec::currentUser();
    }

    private static function parseUniqueSpec(string $table, string $column, mixed $arg): FieldSpec
    {
        if (!\is_string($arg) || 1 !== \preg_match('/^[a-z0-9-]+$/D', $arg) || '' === \trim($arg, '-')) {
            throw new FieldMapException(\sprintf('Unique prefix for %s.%s must contain only lowercase ASCII letters, digits, or hyphens.', $table, $column));
        }

        return FieldSpec::unique($arg);
    }

    private static function parseEmailSpec(string $table, string $column, mixed $arg): FieldSpec
    {
        if ('invalid' !== $arg) {
            throw new FieldMapException(\sprintf('Email provider for %s.%s must be "invalid".', $table, $column));
        }

        return FieldSpec::email();
    }

    /**
     * @param array<string|int, mixed> $mapping
     * @param list<string>             $expected
     */
    private static function assertExactKeys(array $mapping, array $expected, string $context): void
    {
        $keys    = \array_map(static fn (int|string $k): string => (string) $k, \array_keys($mapping));
        $missing = \array_diff($expected, $keys);
        if ([] !== $missing) {
            throw new FieldMapException(\sprintf('Missing required key(s) in %s: %s.', $context, \implode(', ', $missing)));
        }

        $unknown = \array_diff($keys, $expected);
        if ([] !== $unknown) {
            throw new FieldMapException(\sprintf('Unknown key(s) in %s: %s.', $context, \implode(', ', $unknown)));
        }
    }

    /**
     * @param array<string, string> $seenLowerNames
     * @param list<string>          $declaredTables
     */
    private static function assertDeclaredTableCoverage(array $seenLowerNames, array $declaredTables): void
    {
        $declaredLower = [];
        foreach ($declaredTables as $declared) {
            $declaredLower[\strtolower($declared)] = $declared;
        }

        $missing = \array_diff_key($declaredLower, $seenLowerNames);
        if ([] !== $missing) {
            throw new FieldMapException(\sprintf('Field map omits declared module table(s): %s.', \implode(', ', $missing)));
        }

        $extra = \array_diff_key($seenLowerNames, $declaredLower);
        if ([] !== $extra) {
            throw new FieldMapException(\sprintf('Field map lists undeclared table(s): %s.', \implode(', ', $extra)));
        }
    }

    /**
     * @phpstan-assert-if-true string $name
     */
    private static function isValidIdentifier(mixed $name): bool
    {
        return \is_string($name)
            && 1 === \preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D', $name)
            && \is_string(\array_key_first([$name => true]));
    }
}
