<?php

declare(strict_types=1);

namespace XoopsModules\Pttnews;

use Closure;
use Xmf\I18n\Direction;
use Xoops\Helpers\Service\HtmlSanitizer;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

final class ContentPresenter
{
    private Closure $sanitizeBody;

    public function __construct(private readonly string $baseUrl, ?callable $sanitizeBody = null)
    {
        $this->sanitizeBody = null !== $sanitizeBody
            ? Closure::fromCallable($sanitizeBody)
            : static function (string $body): string {
                // html + XOOPS codes: the DHTML editor writes [b], [url] etc.; the purifier still runs after.
                $formatted = \MyTextSanitizer::getInstance()->displayTarea($body, 1, 0, 1, 0, 1);
                $safe = HtmlSanitizer::purify($formatted);

                return null !== $safe
                    ? $safe
                    : htmlspecialchars($formatted, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            };
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    public function article(array $row, string $locale): array
    {
        $actual = (string) ($row['locale'] ?? $locale);
        $id     = (int) ($row['article_id'] ?? $row['id'] ?? 0);
        $query  = http_build_query(['id' => $id, 'locale' => $locale]);
        $row['url']         = $this->baseUrl . '/article.php?' . $query;
        $row['category_url'] = $this->baseUrl . '/category.php?' . http_build_query([
            'id' => (int) ($row['category_id'] ?? 0),
            'locale' => $locale,
        ]);
        $row['html_locale'] = str_replace('_', '-', $actual);
        $row['direction']   = Direction::dir($actual);
        $row['body_html']   = ($this->sanitizeBody)((string) ($row['body'] ?? ''));
        $timestamp = (int) ($row['publish_at'] ?? 0);
        $row['published_at_iso']   = date(DATE_ATOM, $timestamp);
        $row['published_at_label'] = function_exists('formatTimestamp') ? formatTimestamp($timestamp, 'm') : date('Y-m-d', $timestamp);

        return $row;
    }

    /** @param list<array<string, mixed>> $rows @return list<array<string, mixed>> */
    public function articles(array $rows, string $locale): array
    {
        return array_map(fn (array $row): array => $this->article($row, $locale), $rows);
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    public function category(array $row, string $locale): array
    {
        $actual = (string) ($row['locale'] ?? $locale);
        $row['url']         = $this->baseUrl . '/category.php?' . http_build_query([
            'id' => (int) ($row['category_id'] ?? 0),
            'locale' => $locale,
        ]);
        $row['html_locale'] = str_replace('_', '-', $actual);
        $row['direction']   = Direction::dir($actual);
        // The description is written with the admin's editor, so it is HTML like the article body.
        $row['description_html'] = ($this->sanitizeBody)((string) ($row['description'] ?? ''));

        return $row;
    }
}
