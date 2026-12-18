<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Testdata;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

/**
 * Generates unique synthetic email addresses restricted strictly to the example.invalid domain.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */
final class EmailProvider
{
    public const DOMAIN = 'example.invalid';

    /** @var array<string, true> */
    private array $usedLocalParts = [];

    private int $sequence = 0;
    private int $nextVariant = 0;

    public function __construct(private readonly ?\Faker\Generator $faker = null)
    {
    }

    /**
     * Register pre-existing email addresses (for example during Add runs) to prevent duplicates.
     *
     * @param iterable<int|string, mixed> $emails
     */
    public function registerExisting(iterable $emails): void
    {
        foreach ($emails as $email) {
            if (!\is_string($email)) {
                continue;
            }
            $atPos = \strrpos($email, '@');
            $local = false === $atPos ? $email : \substr($email, 0, $atPos);
            $domain = false === $atPos ? '' : \strtolower(\substr($email, $atPos + 1));
            if ('' !== $local && (self::DOMAIN === $domain || '' === $domain)) {
                $this->usedLocalParts[\strtolower($local)] = true;
            }
        }
    }

    /**
     * Generate a unique email address ending with @example.invalid.
     *
     * @param null|int $maxLength Optional total character limit (minimum 17 to fit @example.invalid).
     */
    public function generate(?int $maxLength = null): string
    {
        $suffixLength = 1 + \strlen(self::DOMAIN); // "@example.invalid" = 16
        $maxLocal = 48;
        if (null !== $maxLength) {
            if ($maxLength <= $suffixLength) {
                throw new \InvalidArgumentException(
                    \sprintf('Email column length %d cannot hold a local part and @%s.', $maxLength, self::DOMAIN)
                );
            }
            $maxLocal = \min(64, $maxLength - $suffixLength);
        }

        $base = $this->normalizeLocalPart($this->rawCandidate(), $maxLocal);
        $candidate = $base;

        if ('' === $candidate || isset($this->usedLocalParts[$candidate])) {
            $candidate = $this->uniqueVariant($maxLocal);
        }

        $this->usedLocalParts[$candidate] = true;

        return $candidate . '@' . self::DOMAIN;
    }

    public function reset(): void
    {
        $this->usedLocalParts = [];
        $this->sequence = 0;
        $this->nextVariant = 0;
    }

    private function rawCandidate(): string
    {
        ++$this->sequence;
        if (null !== $this->faker) {
            try {
                $raw = (string) $this->faker->userName();
                $normalized = $this->normalizeLocalPart($raw, 40);
                if ('' !== $normalized) {
                    return $normalized . '-' . $this->sequence;
                }
            } catch (\Throwable) {
                // Fall back to deterministic ASCII local part below.
            }
        }

        return 'member-' . $this->sequence;
    }

    private function normalizeLocalPart(string $raw, int $maxLocal): string
    {
        $ascii = \strtolower($raw);
        $ascii = (string) \preg_replace('/[^a-z0-9.-]+/', '-', $ascii);
        $ascii = (string) \preg_replace('/[.-]{2,}/', '-', $ascii);
        $ascii = \trim($ascii, '.-');
        if (\strlen($ascii) > $maxLocal) {
            $ascii = \rtrim(\substr($ascii, 0, $maxLocal), '.-');
        }

        return $ascii;
    }

    private function uniqueVariant(int $maxLocal): string
    {
        // Enumerate all base-36 strings by length, including leading zeroes.
        while (true) {
            $n = $this->nextVariant;
            $candidate = '';
            do {
                $candidate = '0123456789abcdefghijklmnopqrstuvwxyz'[$n % 36] . $candidate;
                $n = \intdiv($n, 36) - 1;
            } while ($n >= 0);
            if (\strlen($candidate) > $maxLocal) {
                throw new GeneratorException('No unique email address fits the column.');
            }
            ++$this->nextVariant;
            if (!isset($this->usedLocalParts[$candidate])) {
                return $candidate;
            }
        }
    }
}
