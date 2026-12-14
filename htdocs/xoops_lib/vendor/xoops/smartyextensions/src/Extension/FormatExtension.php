<?php

declare(strict_types=1);

namespace Xoops\SmartyExtensions\Extension;

use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\SmartyExtensions\AbstractExtension;

/**
 * Format and display Smarty functions and modifiers.
 *
 * Pure PHP — no XOOPS dependencies.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 */
final class FormatExtension extends AbstractExtension
{
    /**
     * Optional host-supplied timestamp formatter: fn(int $timestamp, string $format): string.
     *
     * @var (callable(int, string): string)|null
     */
    private $dateFormatter;

    /**
     * @param (callable(int, string): string)|null $dateFormatter Optional callback used to format numeric timestamps when no explicit timezone is passed
     */
    public function __construct(?callable $dateFormatter = null)
    {
        $this->dateFormatter = $dateFormatter;
    }

    public function getFunctions(): array
    {
        return [
            'datetime_diff' => $this->datetimeDiff(...),
            'get_current_year' => $this->getCurrentYear(...),
        ];
    }

    public function getModifiers(): array
    {
        return [
            'format_date' => $this->formatDate(...),
            'relative_time' => $this->relativeTime(...),
            'format_currency' => $this->formatCurrency(...),
            'number_format' => $this->numberFormat(...),
            'bytes_format' => $this->bytesFormat(...),
            'format_phone_number' => $this->formatPhoneNumber(...),
            'gravatar' => $this->gravatar(...),
        ];
    }

    /**
     * Calculate the difference between two dates.
     *
     * @param array  $params   ['start' => string, 'end' => string, 'format' => string, 'assign' => string]
     * @param object $template Smarty_Internal_Template|Smarty\Template
     */
    public function datetimeDiff(array $params, object $template): string
    {
        $start = $params['start'] ?? '';
        $end = $params['end'] ?? '';
        $format = $params['format'] ?? '%y years, %m months, %d days';

        if ($start === '' || $end === '') {
            return '';
        }

        try {
            $startDate = new \DateTimeImmutable($start);
            $endDate = new \DateTimeImmutable($end);
            $diff = $startDate->diff($endDate);
            $result = $diff->format($format);
        } catch (\Exception) {
            return '';
        }

        if (!empty($params['assign'])) {
            $template->assign($params['assign'], $result);
            return '';
        }

        // DateInterval::format() keeps literal format text, so encode direct output
        return HtmlBuilder::escape($result);
    }

    /**
     * Return the current year.
     *
     * @param array  $params   ['assign' => string]
     * @param object $template Smarty_Internal_Template|Smarty\Template
     */
    public function getCurrentYear(array $params, object $template): string
    {
        $year = \date('Y');

        if (!empty($params['assign'])) {
            $template->assign($params['assign'], $year);
            return '';
        }

        return $year;
    }

    /**
     * Format a date string using PHP date() format characters.
     *
     * @param string|int $date   Date string or Unix timestamp
     * @param string     $format PHP date format (default 'Y-m-d H:i:s')
     */
    public function formatDate(string|int $date, string $format = 'Y-m-d H:i:s'): string
    {
        if (\is_numeric($date) && $this->dateFormatter !== null) {
            return HtmlBuilder::escape(($this->dateFormatter)((int) $date, $format));
        }
        $dateObj = $this->toDateTime($date);

        // Already-formatted display strings (e.g. XOOPS formatTimestamp output) are
        // returned unchanged rather than re-parsed and reformatted.
        if ($dateObj === null) {
            return HtmlBuilder::escape((string) $date);
        }

        return HtmlBuilder::escape($dateObj->format($format));
    }

    /**
     * Convert a timestamp or date string to a human-readable relative time.
     *
     * @param string|int $timestamp Date string or Unix timestamp
     */
    public function relativeTime(string|int $timestamp): string
    {
        $date = $this->toDateTime($timestamp);

        // A pre-formatted display string cannot be made relative — pass it through.
        if ($date === null) {
            return HtmlBuilder::escape((string) $timestamp);
        }

        $now = new \DateTimeImmutable();
        // Past or future comes from the real instants: in the hour a DST change repeats, wall-clock
        // values can run backwards.
        $isFuture = $date > $now;
        if (\is_numeric($timestamp) && $this->dateFormatter !== null) {
            // The host supplies clock readings without offsets. Avoid applying PHP's own DST rules.
            $zone = new \DateTimeZone('UTC');
            $format = 'Y-m-d H:i:s';
            $localDate = \DateTimeImmutable::createFromFormat('!' . $format, ($this->dateFormatter)((int) $timestamp, $format), $zone);
            $localNow = \DateTimeImmutable::createFromFormat('!' . $format, ($this->dateFormatter)($now->getTimestamp(), $format), $zone);
            if ($localDate !== false && $localNow !== false) {
                $date = $localDate;
                $now = $localNow;
            }
        }
        $diff = $now->diff($date);
        $suffix = $isFuture ? ' from now' : ' ago';

        return match (true) {
            $diff->y > 0 => $diff->y . ' year' . ($diff->y > 1 ? 's' : '') . $suffix,
            $diff->m > 0 => $diff->m . ' month' . ($diff->m > 1 ? 's' : '') . $suffix,
            $diff->d > 0 => $diff->d . ' day' . ($diff->d > 1 ? 's' : '') . $suffix,
            $diff->h > 0 => $diff->h . ' hour' . ($diff->h > 1 ? 's' : '') . $suffix,
            $diff->i > 0 => $diff->i . ' minute' . ($diff->i > 1 ? 's' : '') . $suffix,
            default       => 'Just now',
        };
    }

    /**
     * Resolve a temporal input to a DateTimeImmutable for formatting.
     *
     * Numeric values are treated as Unix timestamps and ISO-8601-style strings
     * (YYYY-MM-DD[ T]HH:MM[:SS]) are parsed. Any other string is assumed to be an
     * already-formatted display value (e.g. XOOPS formatTimestamp output) and
     * yields null so the caller can return it unchanged instead of corrupting it.
     */
    private function toDateTime(string|int $value): ?\DateTimeImmutable
    {
        try {
            if (\is_numeric($value)) {
                return (new \DateTimeImmutable('@' . (int) $value))->setTimezone(new \DateTimeZone(\date_default_timezone_get()));
            }

            if (\preg_match('/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}(:\d{2})?)?$/', (string) $value) === 1) {
                return new \DateTimeImmutable((string) $value);
            }
        } catch (\Exception) {
            return null;
        }

        return null;
    }

    /**
     * Format an amount as currency using ICU NumberFormatter (with fallback).
     *
     * @param float|int|string $amount
     * @param string           $currency ISO 4217 code (default 'USD')
     * @param string           $locale   ICU locale (default 'en_US')
     * @param string           $symbol   Fallback symbol if intl unavailable (default '$')
     */
    public function formatCurrency(
        float|int|string $amount,
        string $currency = 'USD',
        string $locale = 'en_US',
        string $symbol = '$',
    ): string {
        $amount = (float) $amount;
        $result = false;

        if (\class_exists(\NumberFormatter::class)) {
            $formatter = new \NumberFormatter($locale, \NumberFormatter::CURRENCY);
            $result = $formatter->formatCurrency($amount, $currency);
        }

        // Fallback without intl extension
        if ($result === false) {
            $result = $symbol . \number_format($amount, 2);
        }

        // ICU echoes an unknown currency code, and the symbol is free text
        return HtmlBuilder::escape($result);
    }

    /**
     * Format a number with grouped thousands and decimal places.
     *
     * @param float|int|string $number
     * @param int              $decimals     Number of decimal places (default 0)
     * @param string           $decPoint     Decimal separator (default '.')
     * @param string           $thousandsSep Thousands separator (default ',')
     */
    public function numberFormat(
        float|int|string $number,
        int $decimals = 0,
        string $decPoint = '.',
        string $thousandsSep = ',',
    ): string {
        // Clamp: number_format() allocates one byte per requested decimal
        $result = \number_format(\is_numeric($number) ? (float) $number : 0.0, \max(0, \min(20, $decimals)), $decPoint, $thousandsSep);

        // Separators are free text
        return HtmlBuilder::escape($result);
    }

    /**
     * Format a byte count into a human-readable size string.
     *
     * @param int|float|string $bytes
     * @param int              $precision Decimal places (default 2)
     */
    public function bytesFormat(int|float|string $bytes, int $precision = 2): string
    {
        $bytes = (float) $bytes;

        if ($bytes < 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $i = 0;

        while ($bytes >= 1024 && $i < \count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return \round($bytes, $precision) . ' ' . $units[$i];
    }

    /**
     * Format a 10-digit phone number as (XXX) XXX-XXXX.
     *
     * @param string $phoneNumber
     */
    public function formatPhoneNumber(string $phoneNumber): string
    {
        // Strip non-digits
        $digits = \preg_replace('/\D/', '', $phoneNumber);

        if (\strlen($digits) === 10) {
            return '(' . \substr($digits, 0, 3) . ') ' . \substr($digits, 3, 3) . '-' . \substr($digits, 6);
        }

        if (\strlen($digits) === 11 && $digits[0] === '1') {
            return '+1 (' . \substr($digits, 1, 3) . ') ' . \substr($digits, 4, 3) . '-' . \substr($digits, 7);
        }

        // Unrecognised input is shown as-is, so encode it like any display text
        return HtmlBuilder::escape($phoneNumber);
    }

    /**
     * Generate a Gravatar URL from an email address.
     *
     * @param string $email
     * @param int    $size    Image size in pixels (default 64)
     * @param string $default Default image type (default 'mp')
     */
    public function gravatar(string $email, int $size = 64, string $default = 'mp'): string
    {
        $hash = \md5(\strtolower(\trim($email)));
        $safeDefault = \urlencode($default);

        return 'https://www.gravatar.com/avatar/' . $hash . '?s=' . $size . '&d=' . $safeDefault;
    }
}
