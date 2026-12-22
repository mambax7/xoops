<?php

declare(strict_types=1);

namespace Xmf\Ptt;

/**
 * Glossary of preferred terms and "do-not-translate" tokens.
 */
interface GlossaryInterface
{
    /**
     * Returns canonical translation for a term or null.
     */
    public function resolve(string $term, string $locale, string $domain = ''): ?string;
}
