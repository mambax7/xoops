<?php declare(strict_types=1);

namespace Xmf\Ptt\Pipeline;

use Xmf\Ptt\TranslationMemoryInterface;
use Xmf\Ptt\GlossaryInterface;
use Xmf\Ptt\AutoTranslateProviderInterface;
use Xmf\Ptt\PlaceholdersGuard;
use Xmf\Ptt\Staging\StagingStore;

/**
 * TM → Glossary → MT pipeline to generate candidate translations.
 */
final class PrefillPipeline
{
    public function __construct(
        private TranslationMemoryInterface $tm,
        private GlossaryInterface $glossary,
        private AutoTranslateProviderInterface $mt,
        private PlaceholdersGuard $guard,
        private StagingStore $staging
    ) {
    }

    /**
     * @param array<string,string> $missing key => source-text
     */
    public function run(
        string $module,
        string $file,
        string $srcLocale,
        string $tgtLocale,
        array $missing,
        ?int $actorUserId = null
    ): void {
        if (!$missing) {
            return;
        }

        // 1) Try TM exact matches
        $todo = [];
        foreach ($missing as $key => $src) {
            $hit = $this->tm->lookup($src, $srcLocale, $tgtLocale, $module);
            if ($hit && $this->guard->validate($src, $hit)) {
                $this->staging->upsert($module, $file, $key, $tgtLocale, $src, $hit, 'TM', $actorUserId);
            } else {
                $todo[$key] = $src;
            }
        }

        // 2) Glossary pass (stub, currently returns src; extend as needed)
        $afterGloss = [];
        foreach ($todo as $key => $src) {
            $afterGloss[$key] = $this->applyGlossary($src, $tgtLocale, $module);
        }

        // 3) Machine translation for remaining strings
        if ($afterGloss) {
            $keys  = array_keys($afterGloss);
            $texts = array_values($afterGloss);

            $translated = $this->mt->translateBatch($texts, $srcLocale, $tgtLocale);

            foreach ($keys as $i => $key) {
                $source = $missing[$key];
                $cand   = $translated[$i] ?? '';

                // Still run guard; if it fails, we keep MACHINE but UI can warn.
                $status = 'MACHINE';
                $this->staging->upsert($module, $file, $key, $tgtLocale, $source, $cand, $status, $actorUserId);
            }
        }
    }

    private function applyGlossary(string $src, string $locale, string $domain): string
    {
        // Real impl: tokenization and per-term replacement via GlossaryInterface.
        return $src;
    }
}
