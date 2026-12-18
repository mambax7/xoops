<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Common;

use Xoops\Helpers\Service\Url;
use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\Helpers\Utility\Str;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

/**
 * Reusable "share this page" renderer — a single implementation every module can
 * call instead of copy-pasting share markup. Pure (no DB, no XOOPS singletons),
 * so it is trivially unit-testable; all user-supplied text is escaped.
 *
 * Usage:
 *   echo SocialBookmarks::render($absoluteUrl, $pageTitle);
 *   echo SocialBookmarks::render($url, $title, ['x', 'facebook', 'email', 'copy']);
 *
 * Since 1.8.0 the markup has no inline event handler: hover is CSS, and the copy button
 * carries a data-mtools-copy attribute served by one delegated listener. Every bar carries the
 * style rules and an inline copy of resources/social-bookmarks.js. A theme that disallows
 * inline scripts can serve that file directly. The anchor also supports manual copying.
 * Share links use xoops/helpers `Url::share()`; a URL that is not http(s) gives empty share links and a copy
 * link with nothing to copy.
 *
 * @api Stable Common-tier API (Lab\* is experimental, module-local code is private).
 * @since 1.3.0
 */
final class SocialBookmarks
{
    /**
     * Default set of networks, in display order.
     * @var mixed[]
     */
    public const DEFAULT_NETWORKS = ['x', 'facebook', 'linkedin', 'whatsapp', 'email', 'copy'];

    /** Font Awesome 4 icon classes, so an existing theme renders as before. */
    private const ICONS = [
        'x'        => 'fa fa-twitter',
        'facebook' => 'fa fa-facebook',
        'linkedin' => 'fa fa-linkedin',
        'whatsapp' => 'fa fa-whatsapp',
        'email'    => 'fa fa-envelope',
        'copy'     => 'fa fa-link',
    ];

    /** [label, brand colour] per network. */
    private const NETWORKS = [
        'x'        => ['X / Twitter', '#1da1f2'],
        'facebook' => ['Facebook', '#1877f2'],
        'linkedin' => ['LinkedIn', '#0a66c2'],
        'whatsapp' => ['WhatsApp', '#25d366'],
        'email'    => ['Email', '#ea4335'],
    ];

    /** Shared styles for all bars. */
    private const ASSETS = '<style>'
        . '.mtools-social-bookmarks{display:inline-flex;gap:8px;align-items:center;flex-wrap:wrap}'
        . '.mtools-share{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;'
        . 'border-radius:50%;color:#fff;text-decoration:none;transition:opacity .15s}'
        . '.mtools-share:hover,.mtools-share:focus{opacity:.85}.mtools-share i{color:#fff}'
        . '.mtools-share-copy{background:#0d6efd}'
        . '</style>';

    /**
     * Build the share-bar HTML.
     *
     * @param string       $url      absolute URL to share
     * @param string       $title    page title / share text
     * @param list<string> $networks subset/order of self::DEFAULT_NETWORKS
     */
    public static function render(string $url, string $title, array $networks = []): string
    {
        $url = \trim($url);
        if ('' === $url) {
            return '';
        }
        $networks = [] === $networks ? self::DEFAULT_NETWORKS : $networks;
        $icons    = self::ICONS;
        $esc      = static fn(string $s): string => HtmlBuilder::escape($s);
        $copy     = Str::isHttpUrl($url) ? ' data-mtools-copy="' . $esc($url) . '"' : '';

        $html = self::ASSETS;
        if ($copy !== '' && in_array('copy', $networks, true)) {
            $script = file_get_contents(dirname(__DIR__, 2) . '/resources/social-bookmarks.js');
            if ($script !== false) {
                $html .= '<script>' . $script . '</script>';
            }
        }
        $html .= '<span class="mtools-social-bookmarks">';
        foreach ($networks as $key) {
            if ('copy' === $key) {
                $href = $copy === '' ? '#' : $esc($url);
                $html .= '<a href="' . $href . '" class="mtools-share mtools-share-copy"' . $copy . ' title="Copy link">'
                    . '<i class="' . $esc($icons['copy']) . '" aria-hidden="true"></i></a>';
                continue;
            }
            if (!isset(self::NETWORKS[$key])) {
                continue;
            }
            [$label, $color] = self::NETWORKS[$key];
            $html .= '<a href="' . $esc(Url::share($key, $url, $title)) . '" class="mtools-share mtools-share-' . $esc($key) . '"'
                . ' target="_blank" rel="noopener noreferrer" title="' . $esc($label) . '" style="background:' . $color . '">'
                . '<i class="' . $esc($icons[$key]) . '" aria-hidden="true"></i></a>';
        }

        return $html . '</span>';
    }
}
