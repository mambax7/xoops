<?php

declare(strict_types=1);

namespace Xmf\Ptt;

/**
 * Contract for machine translation providers (DeepL, Google, Azure, etc.).
 */
interface AutoTranslateProviderInterface
{
    /**
     * @param list<string> $texts Source texts
     * @return list<string>        Translated texts (same order)
     */
    public function translateBatch(array $texts, string $sourceLocale, string $targetLocale): array;

    /** Short provider name, e.g. "deepl" or "google". */
    public function getName(): string;
}
