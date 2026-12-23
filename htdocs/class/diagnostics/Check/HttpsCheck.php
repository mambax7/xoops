<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics\Check;

use Xoops\Diagnostics\Check;
use Xoops\Diagnostics\Context;
use Xoops\Diagnostics\Finding;
use Xoops\Diagnostics\Severity;

final class HttpsCheck implements Check
{
    public function id(): string
    {
        return 'security.https';
    }

    public function run(Context $context): array
    {
        $scheme = strtolower((string) parse_url($context->siteUrl, PHP_URL_SCHEME));
        if ($scheme === '') {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'site_url_unreadable'])];
        }

        if ($scheme !== 'https' && $context->isDevelopment()) {
            return [new Finding($this->id(), Severity::NotApplicable, null, ['site_url_scheme' => $scheme, 'reason' => 'development_site'])];
        }

        return [new Finding(
            $this->id(),
            $scheme === 'https' ? Severity::Passed : Severity::Warning,
            null,
            ['site_url_scheme' => $scheme],
        )];
    }
}
