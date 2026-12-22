<?php

declare(strict_types=1);

namespace XoopsModules\Pttnews;

use Xmf\I18n\Direction;
use Xmf\I18n\Locale\LocaleTag;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

final class ArticleCoverageMatrix
{
    /**
     * @param list<array<string, mixed>> $articles
     * @param list<array<string, mixed>> $locales
     * @param array<int, array<string, bool>> $coverage
     * @return array{locales: list<array<string, mixed>>, rows: list<array<string, mixed>>}
     */
    public static function build(
        array $articles,
        array $locales,
        array $coverage,
        string $editPath = 'articles.php',
    ): array {
        $columns = [];
        foreach ($locales as $locale) {
            $tag = LocaleTag::normalize((string) ($locale['tag'] ?? ''));
            if (null === $tag || mb_strlen($tag, 'UTF-8') > 35) {
                continue;
            }
            $locale['tag'] = $tag;
            $locale['html_locale'] = str_replace('_', '-', $tag);
            $locale['direction'] = Direction::dir($tag);
            $columns[] = $locale;
        }

        $rows = [];
        foreach ($articles as $article) {
            $articleId = (int) ($article['article_id'] ?? $article['id'] ?? 0);
            if ($articleId < 1) {
                continue;
            }
            $cells = [];
            foreach ($columns as $locale) {
                $tag = (string) $locale['tag'];
                $available = (bool) ($coverage[$articleId][$tag] ?? false);
                $hasStoredRow = array_key_exists($tag, $coverage[$articleId] ?? []);
                $editable = !empty($locale['is_enabled']) || $hasStoredRow;
                $cells[$tag] = [
                    'available' => $available,
                    'edit_url' => $editable
                        ? $editPath . '?' . http_build_query([
                            'op' => 'edit',
                            'article_id' => $articleId,
                            'locale' => $tag,
                        ]) . '#pttnews-locale-' . str_replace('_', '-', $tag)
                        : '',
                ];
            }
            $article['article_id'] = $articleId;
            $article['cells'] = $cells;
            $rows[] = $article;
        }

        return ['locales' => $columns, 'rows' => $rows];
    }
}
