<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics;

/**
 * A judgment made by one check. Findings are counted by severity.
 */
final readonly class Finding
{
    private const MAX_VALUE_BYTES = 200;

    /** @var array<string, string|int|float|bool|null> */
    public array $evidence;

    /** @var array<string, string|int|float|bool|null> */
    public array $adminEvidence;

    /**
     * @param string               $id            stable, language-independent identifier
     * @param string|null          $subject       what the finding is about when a check reports several
     *                                            (a module dirname, an extension, a package)
     * @param array<string, mixed> $evidence      shareable values: may appear in an exported report
     * @param array<string, mixed> $adminEvidence on-screen only: paths, host names, prefixes
     */
    public function __construct(
        public string $id,
        public Severity $severity,
        public ?string $subject = null,
        array $evidence = [],
        array $adminEvidence = [],
        public ?Recommendation $recommendation = null,
    ) {
        $this->evidence      = self::scalars($evidence);
        $this->adminEvidence = self::scalars($adminEvidence);
    }

    public function key(): string
    {
        return $this->subject === null ? $this->id : $this->id . '|' . $this->subject;
    }

    /**
     * Evidence is scalar and bounded. Anything else is dropped rather than exported.
     *
     * @param array<string, mixed> $values
     * @return array<string, string|int|float|bool|null>
     */
    private static function scalars(array $values): array
    {
        $clean = [];
        foreach ($values as $key => $value) {
            if (!is_string($key) || !(is_scalar($value) || $value === null)) {
                continue;
            }
            if (is_string($value)) {
                $value = self::bounded($value);
            }
            $clean[$key] = $value;
        }

        return $clean;
    }

    /**
     * Valid UTF-8 of at most MAX_VALUE_BYTES. Text from a module or a server
     * setting is not always UTF-8, and JSON refuses anything else.
     */
    private static function bounded(string $value): string
    {
        if (preg_match('//u', $value) !== 1) {
            $value = function_exists('mb_scrub') ? mb_scrub($value, 'UTF-8') : (string) preg_replace('/[^\x20-\x7E]/', '?', $value);
        }
        if (strlen($value) <= self::MAX_VALUE_BYTES) {
            return $value;
        }
        $cut = substr($value, 0, self::MAX_VALUE_BYTES - 3);
        // Never end in the middle of a character: drop an incomplete tail.
        while ($cut !== '' && preg_match('//u', $cut) !== 1) {
            $cut = substr($cut, 0, -1);
        }

        return $cut . '...';
    }
}
