<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics\Render;

use Xoops\Diagnostics\Finding;

/**
 * Renders the dashboard warnings exactly as admin.php printed them before the
 * checks moved into the collector: same constants, same arguments, same order.
 */
final class LegacyBannerRenderer
{
    /**
     * @param list<Finding> $findings in check order
     */
    public function render(array $findings): string
    {
        ob_start();
        try {
            foreach ($findings as $finding) {
                $recommendation = $finding->recommendation;
                if (!$finding->severity->needsAttention()
                    || $recommendation === null
                    || $recommendation->legacyConstant === null
                    || !defined($recommendation->legacyConstant)) {
                    continue;
                }
                xoops_error(sprintf((string) constant($recommendation->legacyConstant), (string) $recommendation->legacyArgument));
                echo '<br>';
            }
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }
}
