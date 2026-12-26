<?php
/*
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

declare(strict_types=1);

use Xmf\Request;

/**
 * How many entries a list of the administration shows on one page.
 *
 * The administrator chooses the number above the list. XOOPS keeps the choice until this
 * administrator signs out. Without a choice, the preference of the list counts.
 *
 *     $perPage = SystemPerPage::fromRequest('smilies', (int) xoops_getModuleOption('smilies_pager', 'system'));
 *     $start   = $perPage->start($total, Request::getInt('start', 0, 'GET'));
 *     $query   = ['fct' => 'smilies', 'op' => 'list'];
 *     $xoopsTpl->assign('per_page', $perPage->bar($total, $start, $query));
 *     $xoopsTpl->assign('nav_menu', $perPage->nav($total, $start, $query));
 *
 *     <{include file=$per_page.template}>
 *
 * @category  Xoops
 * @package   System
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class SystemPerPage
{
    private const CHOICES = [15, 30, 60, 120];

    private const SESSION = 'system_per_page';

    /** @param list<int> $choices */
    private function __construct(public readonly int $limit, private readonly array $choices)
    {
    }

    /**
     * @param string $list    name of the list, such as "images"
     * @param int    $default value of its preference
     *
     * @return self
     */
    public static function fromRequest(string $list, int $default): self
    {
        $default = $default > 0 ? $default : self::CHOICES[0];
        $choices = array_values(array_unique([...self::CHOICES, $default]));
        sort($choices);
        $saved  = is_array($_SESSION[self::SESSION] ?? null) ? $_SESSION[self::SESSION] : [];
        $chosen = array_search(Request::getString('limit', '', 'GET'), array_map(strval(...), $choices), true);
        if (false !== $chosen) {
            $saved[$list]            = $choices[$chosen];
            $_SESSION[self::SESSION] = $saved;
        }
        $limit = $saved[$list] ?? $default;

        return new self(in_array($limit, $choices, true) ? $limit : $default, $choices);
    }

    /**
     * The first entry of the page that contains the given one.
     *
     * @param int $total number of all entries
     * @param int $start entry that was asked for, from 0
     *
     * @return int
     */
    public function start(int $total, int $start): int
    {
        $start = max(0, min($start, $total - 1));

        return $start - $start % $this->limit;
    }

    /**
     * The values for the template per_page.tpl.
     *
     * @param int                  $total     number of all entries; of the longest list, if a page has several
     * @param int|null             $start     first entry of this page, from 0; null if a page has several lists
     * @param array<string, mixed> $query     other parameters of the address
     * @param string               $startName name of the parameter for the first entry
     *
     * @return array<string, mixed>
     */
    public function bar(int $total, ?int $start, array $query, string $startName = 'start'): array
    {
        $fields = [];
        foreach (explode('&', http_build_query(null === $start ? $query : $query + [$startName => $start], '', '&')) as $pair) {
            [$name, $value] = array_map(urldecode(...), explode('=', $pair, 2));
            $fields[$name]  = $value;
        }

        return [
            'template' => dirname(__DIR__) . '/templates/admin/per_page.tpl',
            'show'     => $total > $this->choices[0],
            'choices'  => $this->choices,
            'limit'    => $this->limit,
            'query'    => $fields,
            'shown'    => null === $start ? '' : $this->range($total, $start),
        ];
    }

    /**
     * Which entries of a list this page shows, for example "16 to 30 of 87".
     *
     * @param int $total number of all entries
     * @param int $start first entry of this page, from 0
     *
     * @return string
     */
    public function range(int $total, int $start): string
    {
        return sprintf(_AM_SYSTEM_PER_PAGE_SHOWN, $start + 1, min($total, $start + $this->limit), $total);
    }

    /**
     * The page numbers.
     *
     * @param int                  $total     number of all entries
     * @param int                  $start     first entry of this page, from 0
     * @param array<string, mixed> $query     other parameters of the address
     * @param string               $startName name of the parameter for the first entry
     *
     * @return string HTML; empty if everything is on one page
     */
    public function nav(int $total, int $start, array $query, string $startName = 'start'): string
    {
        if ($total <= $this->limit) {
            return '';
        }
        require_once XOOPS_ROOT_PATH . '/class/pagenav.php';

        return (string) (new XoopsPageNav($total, $this->limit, $start, $startName, http_build_query($query, '', '&amp;')))->renderNav(4);
    }
}
