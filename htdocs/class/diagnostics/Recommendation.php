<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics;

final readonly class Recommendation
{
    /**
     * @param string|null $adminRoute      path below XOOPS_URL where the setting is changed
     * @param string|null $legacyConstant  language constant of the pre-2.8 dashboard banner
     * @param string|null $legacyArgument  value the banner passes to sprintf()
     */
    public function __construct(
        public ?string $adminRoute = null,
        public ?string $legacyConstant = null,
        public ?string $legacyArgument = null,
    ) {
    }
}
