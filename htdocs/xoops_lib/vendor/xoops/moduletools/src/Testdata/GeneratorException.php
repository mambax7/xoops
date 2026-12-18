<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Testdata;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

/**
 * Thrown when testdata generation fails validation or database execution.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */
final class GeneratorException extends \RuntimeException
{
    /**
     * @param list<string>       $clearedTables Tables already cleared before failure (non-transactional runs).
     * @param array<string, int> $rowsInserted  Rows already inserted before failure (non-transactional runs).
     */
    public function __construct(
        string $message,
        int $code = 0,
        ?\Throwable $previous = null,
        private readonly array $clearedTables = [],
        private readonly array $rowsInserted = [],
    ) {
        parent::__construct($message, $code, $previous);
    }

    /**
     * @return list<string>
     */
    public function clearedTables(): array
    {
        return $this->clearedTables;
    }

    /**
     * @return array<string, int>
     */
    public function rowsInserted(): array
    {
        return $this->rowsInserted;
    }
}
