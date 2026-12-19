<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

/**
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */

/** @internal Shared styles for sample actions, including XMF item buttons. */
final class SampleButtons
{
    private static bool $emitted = false;

    public static function style(): string
    {
        if (self::$emitted) {
            return '';
        }
        self::$emitted = true;

        return '<style>' . self::css() . '</style>';
    }

    public static function css(): string
    {
        return <<<'CSS'
.xo-sampledata,.xo-sd-export,.xo-sd-danger,.xo-sampledata label,.xo-buttons:has(a[href*="/testdata/index.php?op="]){
    display:flex;align-items:center;flex-wrap:wrap;gap:6px;max-width:100%;margin:0
}
div.xo-sampledata{margin:8px 0;clear:both}
.xo-sd-danger{margin-inline-start:6px;padding-inline-start:10px;border-inline-start:1px solid #8a99ad}
.xo-sampledata form{min-width:0}
.xo-sampledata .xo-sd-export label{flex-wrap:wrap}
[dir="rtl"] .floatleft:has(>.xo-buttons a[href*="/testdata/index.php?op="]){float:right!important}
.xo-sampledata :is(select,input[name="label"]){
    box-sizing:border-box;height:32px;padding-inline:6px;border:1px solid #8a99ad;border-radius:4px
}
.xo-sampledata input[name="label"]{color:#172739;background:#fff}
.xo-sampledata label,.xo-sampledata select,.xo-sampledata input{min-width:0;max-width:100%}
.xo-sampledata select{width:min(300px,55vw)}
.xo-sampledata input[name="label"]{width:120px}
.xo-sampledata p{flex-basis:100%}
body :is(.xo-sampledata .xo-sd-btn,.xo-sampledata button,.xo-sd-generate button,
    .xo-buttons a.ui-corner-all:is([href*="/testdata/index.php?op="],[href^="?op=hide_buttons"],[href^="?op=show_buttons"])){
    display:inline-flex!important;align-items:center;justify-content:center;box-sizing:border-box;
    padding:6px 12px!important;margin:0!important;min-height:32px;height:auto!important;width:auto!important;
    border:1px solid transparent!important;border-radius:4px!important;box-shadow:none!important;
    font:600 13px/18px system-ui,sans-serif!important;text-align:center;text-decoration:none!important;
    color:#fff!important;background:var(--xo-action,#315783)!important;cursor:pointer;white-space:normal
}
.xo-sampledata .xo-sd-btn--danger,.xo-sampledata button[value="delete"],.xo-buttons a[href*="?op=clear"]{--xo-action:#aa3039}
.xo-sampledata .xo-sd-btn--muted,.xo-buttons a[href^="?op=hide_buttons"],.xo-buttons a[href^="?op=show_buttons"]{--xo-action:#536273}
.xo-sampledata .xo-sd-btn--accent,.xo-sd-generate button,.xo-buttons a[href*="?op=generate"]{--xo-action:#006e60}
.xo-buttons a:is([href*="/testdata/index.php?op="],[href^="?op=hide_buttons"],[href^="?op=show_buttons"]) img{display:none!important}
:is(.xo-sampledata,.xo-sd-generate) button:disabled{cursor:not-allowed;opacity:.65}
:is(.xo-sampledata,.xo-sd-generate) :is(button:enabled,a):hover{filter:brightness(.88)}
:is(.xo-sampledata,.xo-sd-generate) :is(button,a):focus-visible{outline:2px solid currentColor;outline-offset:-4px}
CSS;
    }
}
