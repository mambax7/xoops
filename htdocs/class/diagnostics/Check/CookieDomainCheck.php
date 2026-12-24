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

/** A cookie domain that does not cover the site host means no login can persist. */
final class CookieDomainCheck implements Check
{
    public function id(): string
    {
        return 'site.cookie_domain';
    }

    public function run(Context $context): array
    {
        $domain = strtolower(ltrim($context->cookieDomain, '.'));
        if ($domain === '') {
            return [new Finding($this->id(), Severity::Passed, null, ['mode' => 'host_only'])];
        }
        $hosts = [];
        $siteHost = parse_url($context->siteUrl, PHP_URL_HOST);
        if (is_string($siteHost) && $siteHost !== '') {
            $hosts[] = strtolower($siteHost);
        }
        if ($context->request !== null) {
            $hosts[] = strtolower((string) preg_replace('/:\d+$/', '', $context->request->host));
        }
        if ($hosts === []) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'site_url_unreadable'])];
        }
        foreach (array_unique($hosts) as $host) {
            if ($host !== $domain && !str_ends_with($host, '.' . $domain)) {
                return [new Finding(
                    $this->id(),
                    Severity::Critical,
                    null,
                    ['mode' => 'explicit', 'covers_host' => false],
                    ['cookie_domain' => $context->cookieDomain, 'host' => $host],
                )];
            }
        }

        return [new Finding($this->id(), Severity::Passed, null, ['mode' => 'explicit', 'covers_host' => true])];
    }
}
