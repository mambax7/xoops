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

/** XOOPS_URL against the request that is actually being served. */
final class UrlConsistencyCheck implements Check
{
    public function id(): string
    {
        return 'site.url_consistency';
    }

    public function run(Context $context): array
    {
        if ($context->request === null) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'no_request_on_cli'])];
        }
        $parts = parse_url($context->siteUrl);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'site_url_unreadable'])];
        }
        $configured = strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $served     = strtolower($context->request->host);
        if (!isset($parts['port'])) {
            $served = (string) preg_replace('/:\d+$/', '', $served);
        }
        $schemeMatches = strtolower($parts['scheme']) === strtolower($context->request->scheme);
        $hostMatches   = $configured === $served;

        return [new Finding(
            $this->id(),
            $schemeMatches && $hostMatches ? Severity::Passed : Severity::Warning,
            null,
            ['scheme_matches' => $schemeMatches, 'host_matches' => $hostMatches],
            ['configured' => $context->siteUrl, 'served' => $context->request->scheme . '://' . $context->request->host],
        )];
    }
}
