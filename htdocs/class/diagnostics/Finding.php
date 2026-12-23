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
            if (is_string($value) && strlen($value) > self::MAX_VALUE_BYTES) {
                $value = substr($value, 0, self::MAX_VALUE_BYTES - 3) . '...';
            }
            $clean[$key] = $value;
        }

        return $clean;
    }
}
