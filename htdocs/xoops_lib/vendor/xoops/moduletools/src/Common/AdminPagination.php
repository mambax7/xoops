<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Common;

use Composer\InstalledVersions;
use Xmf\Request;
use Xoops\Helpers\Utility\Data;
use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\SmartyExtensions\Extension\NavigationExtension;

/** List settings and offset pagination for administrative tables. */
final class AdminPagination
{
    private const SIZES = [10, 20, 25, 50, 100];

    public static function limit(string $list, int $default): int
    {
        $user = self::runtimeGlobal('xoopsUser');
        if (!$user instanceof \XoopsUser) {
            return max(1, min(100, $default));
        }

        $uid = (int) $user->getVar('uid');
        $choices = self::choices($default);
        $cookie = 'xo_admin_rows_' . $uid . '_' . substr(hash('sha256', $list), 0, 12);
        $requested = Request::getInt('rows', 0, 'GET');
        if (in_array($requested, $choices, true)) {
            $_SESSION['xoopsAdminRows'][$uid][$list] = $requested;
            if (!headers_sent()) {
                setcookie($cookie, (string) $requested, [
                    'expires' => time() + 365 * 86400,
                    'path' => rtrim((string) parse_url(XOOPS_URL, PHP_URL_PATH), '/') . '/',
                    'secure' => parse_url(XOOPS_URL, PHP_URL_SCHEME) === 'https',
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
        }

        $saved = $_SESSION['xoopsAdminRows'][$uid][$list] ?? Request::getInt($cookie, 0, 'COOKIE');
        return in_array($saved, $choices, true) ? $saved : max(1, min(100, $default));
    }

    public static function state(int $total, int $limit, int $offset): PaginationState
    {
        $total = max(0, $total);
        $offset = min(max(0, $offset), max(0, $total - 1));

        return new PaginationState($total, $limit, intdiv($offset, max(1, $limit)) + 1);
    }

    /** @param array<string, scalar|array<array-key, mixed>> $filters */
    public static function control(string $action, array $filters, int $limit, int $default): string
    {
        [$path, $fragment, $filters] = self::splitAction($action, $filters);
        $label = defined('_ROWS') ? (string) constant('_ROWS') : 'Rows per page';
        $submit = defined('_SUBMIT') ? (string) constant('_SUBMIT') : 'Submit';
        $html = '<form class="xo-admin-page-size" method="get" action="' . HtmlBuilder::escape($path . $fragment) . '">';
        foreach (explode('&', Data::toQueryString($filters)) as $pair) {
            if ($pair === '') {
                continue;
            }
            [$name, $value] = array_map(rawurldecode(...), explode('=', $pair, 2));
            $html .= '<input type="hidden" name="' . HtmlBuilder::escape($name)
                . '" value="' . HtmlBuilder::escape($value) . '">';
        }
        $html .= '<label>' . HtmlBuilder::escape($label) . ' <select name="rows">';
        foreach (self::choices($default) as $size) {
            $html .= '<option value="' . $size . '"' . ($size === $limit ? ' selected' : '') . '>' . $size . '</option>';
        }

        return $html . '</select></label> <button type="submit">' . HtmlBuilder::escape($submit) . '</button></form>';
    }

    /** @param array<string, scalar|array<array-key, mixed>> $filters */
    public static function links(PaginationState $state, string $action, array $filters = [], string $offset = 'start'): string
    {
        $template = self::runtimeGlobal('xoopsTpl');
        if (
            !is_object($template)
            || !InstalledVersions::isInstalled('xoops/smartyextensions')
            || version_compare(InstalledVersions::getVersion('xoops/smartyextensions') ?? '0', '2.0.0', '<')
        ) {
            return '';
        }

        [$path, $fragment, $filters] = self::splitAction($action, $filters);
        unset($filters[$offset]);
        $query = Data::toQueryString($filters);
        return (new NavigationExtension())->renderPagination([
            'total' => $state->total(),
            'limit' => $state->limit(),
            'start' => $state->offset(),
            'urlPattern' => $path . '?' . ($query === '' ? '' : $query . '&') . $offset . '={start}' . $fragment,
            'window' => 2,
        ], $template);
    }

    /**
     * @param array<string, scalar|array<array-key, mixed>> $filters
     * @return array{string, string, array<string, scalar|array<array-key, mixed>>}
     */
    private static function splitAction(string $action, array $filters): array
    {
        $parts = explode('#', $action, 2);
        [$path, $query] = array_pad(explode('?', $parts[0], 2), 2, '');
        $fragment = isset($parts[1]) ? '#' . $parts[1] : '';

        return [$path, $fragment, array_replace(Data::fromQueryString($query), $filters)];
    }

    /** @legacy-global-accessor */
    private static function runtimeGlobal(string $name): mixed
    {
        return $GLOBALS[$name] ?? null;
    }

    /** @return list<int> */
    private static function choices(int $default): array
    {
        $sizes = array_unique([...self::SIZES, max(1, min(100, $default))]);
        sort($sizes, SORT_NUMERIC);
        return $sizes;
    }
}
