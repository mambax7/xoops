<?php

declare(strict_types=1);

namespace Xoops\SmartyExtensions;

use Xoops\Helpers\Utility\Data;

/**
 * Base class for all XOOPS Smarty extensions.
 *
 * Subclasses override getModifiers(), getFunctions(), and/or getBlockHandlers()
 * to declare their plugins. The register() method handles Smarty 4 registration
 * via registerPlugin(). For Smarty 5, use Smarty5Adapter to wrap extensions.
 *
 * ---
 *
 * Assign contract (default for all functions)
 * -------------------------------------------
 * Functions that accept an `assign` parameter MUST store the raw, unescaped
 * value in the template variable. HTML escaping is applied only on the
 * direct-output path (the return statement). This prevents double-escaping
 * when the caller interpolates the variable into an HTML attribute or applies
 * a Smarty modifier later.
 *
 * Correct pattern:
 *   if (!empty($params['assign'])) {
 *       $template->assign($params['assign'], $rawValue);  // raw
 *       return '';
 *   }
 *   return HtmlBuilder::escape($rawValue);  // escaped
 *
 * Exception — HTML-generating functions
 * --------------------------------------
 * Functions whose entire purpose is to build and return an HTML string
 * (e.g. createButton, renderFormErrors, displayError) store already-escaped
 * HTML in the assigned variable. Their docblocks are marked explicitly:
 * "exception to the raw-in-assign contract". When consuming an assigned
 * variable from one of these functions, output it with `<{$var nofilter}>`
 * rather than `<{$var}>` or `<{$var|escape}>` to avoid double-escaping.
 *
 * Block handler contract
 * ----------------------
 * Block functions receive `$content` as already-rendered HTML from the inner
 * template (Smarty renders the block body before calling the handler on close).
 * Do not re-escape $content; treat it as trusted markup produced by the
 * template engine.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 */
abstract class AbstractExtension
{
    /**
     * @return array<string, callable> modifier name => callable
     */
    public function getModifiers(): array
    {
        return [];
    }

    /**
     * @return array<string, callable> function name => callable
     */
    public function getFunctions(): array
    {
        return [];
    }

    /**
     * @return array<string, callable> block name => callable
     */
    public function getBlockHandlers(): array
    {
        return [];
    }

    /**
     * Register all plugins with a Smarty 4 instance.
     *
     * Functions and blocks are registered non-cacheable, matching Smarty5Adapter:
     * their output can depend on the current user (xo_permission, CSRF tokens),
     * so a cached page must re-run them for every request.
     *
     * @param \Smarty|\Smarty\Smarty $smarty
     */
    public function register(object $smarty): void
    {
        foreach ($this->getModifiers() as $name => $callback) {
            $smarty->registerPlugin('modifier', $name, $callback);
        }
        foreach ($this->getFunctions() as $name => $callback) {
            $smarty->registerPlugin('function', $name, $callback, false);
        }
        foreach ($this->getBlockHandlers() as $name => $callback) {
            $smarty->registerPlugin('block', $name, $callback, false);
        }
    }

    /** Accept the conventional boolean spellings used in Smarty attributes. */
    protected static function booleanParam(mixed $value, bool $default = false): bool
    {
        return match (\is_string($value) ? \strtolower($value) : $value) {
            true, 1, '1', 'true', 'yes', 'on' => true,
            false, 0, '0', 'false', 'no', 'off', '' => false,
            default => $default,
        };
    }

    /**
     * Append encoded parameters before the fragment, preserving existing query bytes.
     * @param array<array-key, mixed> $params
     */
    protected static function appendQuery(string $url, array $params): string
    {
        $parts = \explode('#', $url, 2);
        $path = \explode('?', $parts[0], 2);
        $pairs = [];
        $remaining = $params;
        foreach (\explode('&', $path[1] ?? '') as $pair) {
            if ($pair === '') {
                continue;
            }
            $name = \urldecode(\explode('=', $pair, 2)[0]);
            $key = \array_key_exists($name, $params) ? $name : \explode('[', $name, 2)[0];
            if (!\array_key_exists($key, $params)) {
                $pairs[] = $pair;
            } elseif (\array_key_exists($key, $remaining)) {
                $encoded = Data::toQueryString([$key => $remaining[$key]]);
                if ($encoded !== '') {
                    $pairs[] = $encoded;
                }
                unset($remaining[$key]);
            }
        }
        $query = Data::toQueryString($remaining);
        if ($query !== '') {
            $pairs[] = $query;
        }
        return $path[0] . ($pairs ? '?' . \implode('&', $pairs) : '') . (isset($parts[1]) ? '#' . $parts[1] : '');
    }

    protected static function isValidTokenName(string $name): bool
    {
        return 1 === \preg_match('/^[A-Za-z0-9_]{1,64}\z/', $name);
    }

    /**
     * Whether the viewer may see debug output: debug mode on (debug_mode 1, 2 or 3; any other
     * value is off), and the audience of core's debug
     * logger (XoopsLogger::debugLevel(): 0 everyone, 1 members, 2 system admins), as
     * class/template.php decides for the Smarty console. A level core does not know means
     * admins only, as core's own default.
     */
    protected static function isDebugAudience(): bool
    {
        $config = $GLOBALS['xoopsConfig'] ?? [];
        if (!\is_array($config) || !\in_array($config['debug_mode'] ?? null, [1, 2, 3, '1', '2', '3'], true)) {
            return false;
        }
        if (!\is_callable([\XoopsLogger::class, 'debugLevel'])) {
            return false;
        }
        $level = \XoopsLogger::debugLevel();
        $viewer = $GLOBALS['xoopsUser'] ?? null;

        return match ($level) {
            0 => true,
            1 => \is_object($viewer),
            default => \is_object($viewer) && \method_exists($viewer, 'isAdmin') && (bool) $viewer->isAdmin(1),
        };
    }

    /**
     * True when a URL is safe to place in a navigation attribute (href, src, action).
     *
     * Allows http(s)/ftp/mailto, protocol-relative, and scheme-less relative URLs.
     * Any colon before the first / ? # is treated as a scheme and rejected, which
     * also covers javascript:, data:, vbscript: and whitespace/control-padded forms.
     * Validate the exact string the browser will see: callers escape it afterwards,
     * so the browser decodes the attribute back to this value.
     */
    protected static function isSafeUrl(string $url): bool
    {
        if (\preg_match('#^(?:https?://|ftp://|mailto:)#i', $url)) {
            return true;
        }

        return !\str_contains(\substr($url, 0, \strcspn($url, '/?#')), ':');
    }

    /**
     * True when $name is a defined XOOPS language constant: a global constant
     * named `_UPPER_CASE` (`_MI_NEWS_TITLE`). Check this before `constant()` on a
     * name that comes from a template, so that no other constant
     * (XOOPS_DB_PASS, PHP_VERSION, a class constant) can be read through it.
     */
    protected static function isLanguageConstant(string $name): bool
    {
        // \z (not $) so a trailing newline in $name cannot slip past the anchor.
        return 1 === \preg_match('/^_[A-Z][A-Z0-9_]*\z/', $name) && \defined($name);
    }
}
