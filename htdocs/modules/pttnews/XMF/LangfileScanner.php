<?php

declare(strict_types=1);

namespace Xmf\Ptt;

/**
 * Scans module language directories and extracts define('_KEY','value') pairs.
 */
final class LangfileScanner
{
    /**
     * @return array<string,array<string,string>> module => [key => value]
     */
    public function scan(string $rootPath, string $locale = 'english'): array
    {
        $rootPath = rtrim($rootPath, '/');
        $modules  = [];

        foreach (new \DirectoryIterator($rootPath) as $mod) {
            if (!$mod->isDir() || $mod->isDot()) {
                continue;
            }
            $module  = $mod->getFilename();
            $langDir = $rootPath . '/' . $module . '/language/' . $locale;
            if (!is_dir($langDir)) {
                continue;
            }

            $pairs = [];
            foreach (glob($langDir . '/*.php') as $file) {
                $pairs += $this->parseDefines($file);
            }

            if ($pairs) {
                $modules[$module] = $pairs;
            }
        }

        return $modules;
    }

    /**
     * @return array<string,string>
     */
    private function parseDefines(string $file): array
    {
        $src = file_get_contents($file);
        if ($src === false) {
            return [];
        }

        $tokens = token_get_all($src);
        $out    = [];

        for ($i = 0, $n = count($tokens); $i < $n; $i++) {
            if (is_array($tokens[$i])
                && $tokens[$i][0] === T_STRING
                && strtolower($tokens[$i][1]) === 'define'
            ) {
                $key    = null;
                $val    = null;
                $parens = 0;

                for ($j = $i + 1; $j < $n; $j++) {
                    $t = $tokens[$j];

                    if ($t === '(') {
                        $parens++;
                        continue;
                    }
                    if ($t === ')') {
                        $parens--;
                        if ($parens <= 0) {
                            break;
                        }
                        continue;
                    }
                    if (is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING) {
                        $lit = stripcslashes(trim($t[1], "'\""));
                        if ($key === null) {
                            $key = $lit;
                        } elseif ($val === null) {
                            $val = $lit;
                            break;
                        }
                    }
                }

                if (is_string($key) && is_string($val) && $key !== '') {
                    $out[$key] = $val;
                }
            }
        }

        return $out;
    }
}
