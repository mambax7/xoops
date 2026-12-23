<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics\Format;

final readonly class Change
{
    public const HIGH   = 'high';
    public const MEDIUM = 'medium';
    public const LOW    = 'low';

    public function __construct(
        public string $area,
        public string $key,
        public string|int|float|bool|null $before,
        public string|int|float|bool|null $after,
        public string $significance,
        public string $note = '',
    ) {
    }

    public function rank(): int
    {
        return ['high' => 0, 'medium' => 1, 'low' => 2][$this->significance] ?? 3;
    }
}
