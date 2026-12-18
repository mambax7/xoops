<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Testdata;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

/**
 * Immutable validated value specification for a single mapped column.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */
final readonly class FieldSpec
{
    public const KIND_LITERAL = 'literal';
    public const KIND_REF     = 'ref';
    public const KIND_TEXT    = 'text';
    public const KIND_DATE    = 'date';
    public const KIND_INT     = 'int';
    public const KIND_CHOICE  = 'choice';
    public const KIND_USER    = 'user';
    public const KIND_UNIQUE  = 'unique';
    public const KIND_EMAIL   = 'email';

    /**
     * @param mixed                       $literalValue Literal scalar value when kind is KIND_LITERAL.
     * @param array<int|string, mixed>    $options      Provider-specific normalized options.
     */
    private function __construct(
        private string $kind,
        private mixed $literalValue = null,
        private array $options = [],
    ) {
    }

    public static function literal(string|int|float|bool|null $value): self
    {
        return new self(self::KIND_LITERAL, $value);
    }

    public static function ref(string $table, string $column): self
    {
        return new self(self::KIND_REF, null, ['table' => $table, 'column' => $column]);
    }

    public static function text(int $maxChars): self
    {
        return new self(self::KIND_TEXT, null, ['maxChars' => $maxChars]);
    }

    public static function date(string|int $minBound, string|int $maxBound): self
    {
        return new self(self::KIND_DATE, null, ['min' => $minBound, 'max' => $maxBound]);
    }

    public static function intRange(int $min, int $max): self
    {
        return new self(self::KIND_INT, null, ['min' => $min, 'max' => $max]);
    }

    /**
     * @param non-empty-list<string|int|float|bool|null> $choices
     */
    public static function choice(array $choices): self
    {
        return new self(self::KIND_CHOICE, null, ['choices' => $choices]);
    }

    public static function currentUser(): self
    {
        return new self(self::KIND_USER, null, ['mode' => 'current']);
    }

    public static function unique(string $prefix): self
    {
        return new self(self::KIND_UNIQUE, null, ['prefix' => $prefix]);
    }

    public static function email(): self
    {
        return new self(self::KIND_EMAIL, null, ['domain' => EmailProvider::DOMAIN]);
    }

    public function kind(): string
    {
        return $this->kind;
    }

    public function isLiteral(): bool
    {
        return self::KIND_LITERAL === $this->kind;
    }

    public function literalValue(): string|int|float|bool|null
    {
        /** @var string|int|float|bool|null */
        return $this->literalValue;
    }

    public function refTable(): string
    {
        return (string) ($this->options['table'] ?? '');
    }

    public function refColumn(): string
    {
        return (string) ($this->options['column'] ?? '');
    }

    public function textLimit(): int
    {
        return (int) ($this->options['maxChars'] ?? 0);
    }

    public function dateMinBound(): string|int
    {
        /** @var string|int */
        return $this->options['min'] ?? 0;
    }

    public function dateMaxBound(): string|int
    {
        /** @var string|int */
        return $this->options['max'] ?? 0;
    }

    public function intMin(): int
    {
        return (int) ($this->options['min'] ?? 0);
    }

    public function intMax(): int
    {
        return (int) ($this->options['max'] ?? 0);
    }

    /**
     * @return list<string|int|float|bool|null>
     */
    public function choices(): array
    {
        /** @var list<string|int|float|bool|null> */
        return $this->options['choices'] ?? [];
    }

    public function uniquePrefix(): string
    {
        return (string) ($this->options['prefix'] ?? '');
    }
}
