<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Testdata;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

/**
 * Column metadata parsed from SHOW COLUMNS for pre-write type, length, and range validation.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */
final readonly class ColumnInfo
{
    private const ENCODING = 'UTF-8';

    /**
     * @param null|list<string> $enumValues
     */
    public function __construct(
        public string $name,
        public string $type,
        public bool $nullable,
        public bool $autoIncrement,
        public bool $generated,
        public bool $required,
        public ?int $maxLength = null,
        public ?int $intMin = null,
        public ?int $intMax = null,
        public ?array $enumValues = null,
        public ?string $collation = null,
    ) {
    }

    /**
     * Construct a ColumnInfo instance from one MySQL SHOW COLUMNS row.
     *
     * @param array<string, mixed> $row
     */
    public static function fromShowColumnsRow(array $row): self
    {
        $name          = (string) ($row['Field'] ?? '');
        $declaredType  = (string) ($row['Type'] ?? '');
        $type          = \strtolower($declaredType);
        $nullable      = 'NO' !== ($row['Null'] ?? 'YES');
        $extra         = \strtolower((string) ($row['Extra'] ?? ''));
        $autoIncrement = \str_contains($extra, 'auto_increment');
        $generated     = 1 === \preg_match('/\b(virtual|stored|persistent) generated\b/', $extra);
        $required      = !$nullable
            && null === ($row['Default'] ?? null)
            && !$autoIncrement
            && !$generated
            && !\str_starts_with($type, 'enum(');

        [$intMin, $intMax] = self::parseIntRange($type);
        $maxLength         = self::parseMaxLength($type);
        $enumValues        = self::parseEnumValues($declaredType);
        $collationRaw      = $row['Collation'] ?? null;
        $collation         = \is_string($collationRaw) && '' !== $collationRaw ? $collationRaw : null;

        return new self(
            $name,
            $type,
            $nullable,
            $autoIncrement,
            $generated,
            $required,
            $maxLength,
            $intMin,
            $intMax,
            $enumValues,
            $collation,
        );
    }

    /**
     * True only when SHOW FULL COLUMNS reported a case-insensitive collation.
     * Unknown, binary, and case-sensitive collations stay distinct.
     */
    public function comparesCaseInsensitively(): bool
    {
        return \is_string($this->collation) && 1 === \preg_match('/_ci$/i', $this->collation);
    }

    public function fitsValue(mixed $value): bool
    {
        if (null === $value) {
            return $this->nullable || $this->autoIncrement;
        }

        if (null !== $this->intMin && null !== $this->intMax) {
            if (\is_bool($value)) {
                $value = (int) $value;
            }
            return false !== \filter_var(
                $value,
                \FILTER_VALIDATE_INT,
                ['options' => ['min_range' => $this->intMin, 'max_range' => $this->intMax]]
            );
        }

        $str = \is_bool($value) ? ($value ? '1' : '0') : (\is_scalar($value) ? (string) $value : '');

        if (1 === \preg_match('/^(?:decimal|numeric)\((\d+),(\d+)\)/', $this->type, $limits)) {
            // A YAML float has already lost its original decimal digits. Require a quoted fraction.
            if (\is_float($value) || 1 !== \preg_match('/^([+-]?)(\d+)(?:\.(\d+))?$/D', $str, $parts)) {
                return false;
            }
            $scale = (int) $limits[2];

            return ('-' !== $parts[1] || !\str_contains($this->type, 'unsigned'))
                && \strlen(\ltrim($parts[2], '0')) <= (int) $limits[1] - $scale
                && \strlen(\rtrim($parts[3] ?? '', '0')) <= $scale;
        }

        $length = \str_ends_with($this->type, 'text') ? \strlen($str) : \mb_strlen($str, self::ENCODING);
        if (null !== $this->maxLength && $length > $this->maxLength) {
            return false;
        }

        if (null !== $this->enumValues && !\in_array($str, $this->enumValues, true)) {
            return false;
        }

        return true;
    }

    public function fitsIntRange(int $min, int $max): bool
    {
        return null !== $this->intMin
            && null !== $this->intMax
            && $min <= $max
            && $min >= $this->intMin
            && $max <= $this->intMax;
    }

    /**
     * @return array{0: ?int, 1: ?int}
     */
    private static function parseIntRange(string $type): array
    {
        if (1 !== \preg_match('/^(tinyint|smallint|mediumint|int|integer|bigint)\b(?:\(\d+\))?( unsigned)?/', $type, $m)) {
            return [null, null];
        }

        $byteWidths = [
            'tinyint'   => 1,
            'smallint'  => 2,
            'mediumint' => 3,
            'int'       => 4,
            'integer'   => 4,
            'bigint'    => 8,
        ];
        $bits     = 8 * $byteWidths[$m[1]];
        $unsigned = '' !== ($m[2] ?? '');

        if (64 === $bits) {
            return [$unsigned ? 0 : \PHP_INT_MIN, \PHP_INT_MAX];
        }

        $max = $unsigned ? (1 << $bits) - 1 : (1 << ($bits - 1)) - 1;
        $min = $unsigned ? 0 : -(1 << ($bits - 1));

        return [$min, $max];
    }

    private static function parseMaxLength(string $type): ?int
    {
        if (1 === \preg_match('/^(?:var)?char\((\d+)\)/', $type, $m)) {
            return (int) $m[1];
        }

        return match ($type) {
            'tinytext'   => 255,
            'text'       => 65535,
            'mediumtext' => 16777215,
            'longtext'   => (int) \min(4294967295, \PHP_INT_MAX),
            default      => null,
        };
    }

    /**
     * @return null|list<string>
     */
    private static function parseEnumValues(string $type): ?array
    {
        if (1 !== \preg_match('/^enum\((.*)\)$/is', $type, $m)) {
            return null;
        }

        $matches = [];
        if (false === \preg_match_all("/'((?:[^'\\\\]|\\\\.|'')*)'/", $m[1], $matches)) {
            return null;
        }

        $values = [];
        foreach ($matches[1] as $raw) {
            $values[] = \str_replace(["''", "\\'", '\\\\'], ["'", "'", '\\'], $raw);
        }

        return [] === $values ? null : $values;
    }
}
