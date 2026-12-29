<?php

declare(strict_types=1);

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.

 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

use Xmf\Module\Helper;
use Xmf\Module\Page;
use Xmf\Module\Submission;
use Xmf\Module\Visitor;

/**
 * The front desk of XOOPS: every page and every block has it as $xoops.
 *
 *     $page = $xoops->header('toolshed_index.tpl');
 *     $page->assign(['tools' => $tools]);
 *     $xoops->footer();
 *
 * It knows where everything is, and does nothing itself. A class of a module gets what it needs in its
 * constructor instead, so that a test can give it something else.
 *
 * The idea is from XOOPS 2.6. path(), url() and buildUrl() work as before.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
final class Xoops extends xos_kernel_Xoops2
{
    private ?Page $page = null;

    /** For a function, where $xoops is not at hand. */
    public static function getInstance(): self
    {
        $xoops = $GLOBALS['xoops'] ?? null;

        return $xoops instanceof self ? $xoops : $GLOBALS['xoops'] = new self();
    }

    /**
     * Start the page. What the script prints from now on appears inside the theme.
     *
     * @param string $template of this module, or empty for a page that prints its text itself
     */
    public function header(string $template = ''): Page
    {
        return $this->page = Page::open($template);
    }

    /** Send the page. */
    public function footer(): void
    {
        if ($this->page === null) {
            throw new LogicException('Call $xoops->header() before $xoops->footer().');
        }
        $this->page->show();
    }

    /** The person who looks at the page, member or guest. */
    public function user(): Visitor
    {
        return Visitor::current();
    }

    public function db(): XoopsDatabase
    {
        return $GLOBALS['xoopsDB'];
    }

    /**
     * Settings, handlers and paths of a module.
     *
     * @param string $dirname empty for the module of this page
     *
     * @return Helper|false false when the module is not active
     */
    public function module(string $dirname = ''): Helper|false
    {
        return Helper::getHelper($dirname !== '' ? $dirname : $GLOBALS['xoopsModule']->getVar('dirname', 'n'));
    }

    /**
     * Did the visitor send a form? Without a valid token, the visitor goes back with a message.
     *
     * @param string $back    page with the form
     * @param string $message empty for the message of XOOPS
     */
    public function received(string $back = 'index.php', string $message = ''): bool
    {
        return Submission::received($back, $message);
    }

    /** Go to another page of this site, with a message. The script ends here. */
    public function redirect(string $url, string $message = '', int $seconds = 2): never
    {
        Page::leave($url, $message, $seconds);
    }
}
