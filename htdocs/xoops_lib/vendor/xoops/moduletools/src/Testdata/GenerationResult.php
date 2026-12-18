<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Testdata;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

/**
 * Immutable summary returned after a successful testdata generation run.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */
final readonly class GenerationResult
{
    /**
     * @param array<string, int>       $rowsInserted
     * @param array<string, list<int>> $insertedKeys
     * @param list<string>             $clearedTables
     * @param list<string>             $warnings
     */
    public function __construct(
        public string $module,
        public string $language,
        public string $locale,
        public GenerationMode $mode,
        public int $seed,
        public array $rowsInserted,
        public array $insertedKeys,
        public array $clearedTables,
        public array $warnings,
        public bool $transactional,
    ) {
    }

    public function totalRowsInserted(): int
    {
        return (int) \array_sum($this->rowsInserted);
    }
}
