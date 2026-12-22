<?php

declare(strict_types=1);

namespace Xmf\Ptt;

/**
 * Computes missing/changed/obsolete keys between base and target language arrays.
 */
final class LangfileDiff
{
    /**
     * @param array<string,string> $base
     * @param array<string,string> $target
     * @return array{
     *   missing: array<string,string>,
     *   changed: array<string,array{old:string,new:string}>,
     *   obsolete:array<string,string>
     * }
     */
    public function diff(array $base, array $target): array
    {
        $missing  = [];
        $changed  = [];
        $obsolete = [];

        foreach ($base as $k => $v) {
            if (!array_key_exists($k, $target)) {
                $missing[$k] = $v;
                continue;
            }
            if ($target[$k] === '' || $target[$k] === $k) {
                $missing[$k] = $v;
                continue;
            }
            if ($target[$k] !== $v && $v !== '' && $target[$k] !== '') {
                $changed[$k] = ['old' => $v, 'new' => $target[$k]];
            }
        }

        foreach ($target as $k => $v) {
            if (!array_key_exists($k, $base)) {
                $obsolete[$k] = $v;
            }
        }

        return [
            'missing'  => $missing,
            'changed'  => $changed,
            'obsolete' => $obsolete,
        ];
    }
}
