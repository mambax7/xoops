<?php declare(strict_types=1);

namespace Xmf\Ptt;

/**
 * Ensures placeholders like %s, %1$d, {name} are preserved after translation.
 */
final class PlaceholdersGuard
{
    public function validate(string $source, string $candidate): bool
    {
        $rx = '/(%\d+\$[sd]|%[sd]|{\w+})/';

        preg_match_all($rx, $source, $mA);
        preg_match_all($rx, $candidate, $mB);

        $A = array_values(array_unique($mA[0]));
        $B = array_values(array_unique($mB[0]));

        sort($A);
        sort($B);

        return $A === $B;
    }
}
