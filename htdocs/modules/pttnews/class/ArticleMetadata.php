<?php

declare(strict_types=1);

namespace XoopsModules\Pttnews;

use Xmf\Metagen;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

final class ArticleMetadata
{
    /** @param array<string, mixed> $article */
    public static function apply(array $article): void
    {
        $title = trim((string) ($article['meta_title'] ?? ''));
        if ('' === $title) {
            $title = (string) ($article['title'] ?? '');
        }

        $description = trim((string) ($article['meta_description'] ?? ''));
        if ('' === $description) {
            $description = trim((string) ($article['summary'] ?? ''));
        }
        if ('' === $description) {
            $description = (string) ($article['body'] ?? '');
        }

        Metagen::assignTitle($title);
        Metagen::assignDescription($description);
    }
}
