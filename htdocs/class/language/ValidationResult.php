<?php
/**
 * ValidationResult — value object returned by LanguagePackValidator.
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
 * Immutable result of a language pack validation run.
 */
final class ValidationResult
{
    /** @param string[] $missingConstants */
    private function __construct(
        private readonly bool   $passed,
        private readonly string $message,
        private readonly array  $missingConstants,
        private readonly array  $warnings = [],
    ) {}

    // ── Named constructors ─────────────────────────────────────────────────

    /** @param string[] $missing Accepted incomplete Core packs retain their review list. */
    public static function pass(string $message = 'Validation passed', array $missing = [], array $warnings = []): self
    {
        return new self(true, $message, $missing, $warnings);
    }

    /**
     * @param string[] $missing
     */
    public static function fail(string $message, array $missing = []): self
    {
        return new self(false, $message, $missing);
    }

    // ── Accessors ──────────────────────────────────────────────────────────

    public function passed(): bool            { return $this->passed;           }
    public function failed(): bool            { return !$this->passed;          }
    public function getMessage(): string      { return $this->message;          }

    /** @return string[] */
    public function getMissingConstants(): array { return $this->missingConstants; }

    public function getMissingCount(): int    { return count($this->missingConstants); }

    /** @return string[] Non-blocking quality diagnostics for the installation report. */
    public function getWarnings(): array { return $this->warnings; }
}
