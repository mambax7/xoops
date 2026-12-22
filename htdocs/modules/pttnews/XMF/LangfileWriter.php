<?php declare(strict_types=1);

namespace Xmf\Ptt;

/**
 * Writes PHP language files (define() based) in a normalized way.
 */
final class LangfileWriter
{
    /**
     * Writes all translations into a single file like <locale>.auto.php.
     *
     * @param array<string,string> $translations
     */
    public function write(string $targetPath, string $locale, array $translations, bool $dryRun = false): void
    {
        ksort($translations, SORT_NATURAL);

        if (!is_dir($targetPath)) {
            if ($dryRun) {
                return;
            }
            if (!mkdir($targetPath, 0775, true) && !is_dir($targetPath)) {
                throw new \RuntimeException("Cannot create directory: {$targetPath}");
            }
        }

        $file = rtrim($targetPath, '/') . '/' . $locale . '.auto.php';
        $buf  = "<?php\n";
        foreach ($translations as $k => $v) {
            $buf .= "define('" . addslashes($k) . "','" . addslashes($v) . "');\n";
        }

        if ($dryRun) {
            return;
        }
        file_put_contents($file, $buf);
    }
}
