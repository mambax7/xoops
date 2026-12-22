<?php declare(strict_types=1);

namespace Xmf\Ptt;

/**
 * Computes language fallback chain: xx_YY → xx → default.
 */
final class LocaleFallback
{
    /**
     * @return list<string>
     */
    public function chain(string $requested, string $siteDefault): array
    {
        $requested   = str_replace('-', '_', trim($requested ?: 'en'));
        $siteDefault = str_replace('-', '_', trim($siteDefault ?: 'en'));

        $out   = [$requested];
        $pos   = strpos($requested, '_');
        if ($pos !== false) {
            $lang = substr($requested, 0, $pos);
            $out[] = $lang;
        }
        if (!in_array($siteDefault, $out, true)) {
            $out[] = $siteDefault;
        }

        return $out;
    }
}
