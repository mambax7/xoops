<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Testdata;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

/**
 * Immutable validated specification for one module table in config/testdata-map.yml.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */
final readonly class TableSpec
{
    public const POLICY_GENERATED = 'generated';
    public const POLICY_KEEP      = 'keep';
    public const POLICY_EMPTY     = 'empty';

    /**
     * @param array<string, FieldSpec> $fields
     */
    private function __construct(
        private string $name,
        private string $policy,
        private ?string $key,
        private bool $usesRequestCount,
        private ?int $fixedRowCount,
        private array $fields,
    ) {
    }

    /**
     * @param array<string, FieldSpec> $fields
     */
    public static function generated(
        string $name,
        string $key,
        bool $usesRequestCount,
        ?int $fixedRowCount,
        array $fields,
    ): self {
        return new self($name, self::POLICY_GENERATED, $key, $usesRequestCount, $fixedRowCount, $fields);
    }

    public static function keep(string $name): self
    {
        return new self($name, self::POLICY_KEEP, null, false, null, []);
    }

    public static function emptyTable(string $name): self
    {
        return new self($name, self::POLICY_EMPTY, null, false, null, []);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function policy(): string
    {
        return $this->policy;
    }

    public function isGenerated(): bool
    {
        return self::POLICY_GENERATED === $this->policy;
    }

    public function isKeep(): bool
    {
        return self::POLICY_KEEP === $this->policy;
    }

    public function isEmpty(): bool
    {
        return self::POLICY_EMPTY === $this->policy;
    }

    public function key(): ?string
    {
        return $this->key;
    }

    public function usesRequestCount(): bool
    {
        return $this->usesRequestCount;
    }

    public function fixedRowCount(): ?int
    {
        return $this->fixedRowCount;
    }

    public function resolveRowCount(int $requestCount): int
    {
        if (!$this->isGenerated()) {
            return 0;
        }

        return $this->usesRequestCount ? $requestCount : (int) $this->fixedRowCount;
    }

    /**
     * @return array<string, FieldSpec>
     */
    public function fields(): array
    {
        return $this->fields;
    }
}
