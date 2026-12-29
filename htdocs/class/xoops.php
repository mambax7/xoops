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
 * @category  Kernel
 * @package   Kernel
 * @author    XOOPS Development Team
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class Xoops extends xos_kernel_Xoops2
{
    private ?Page $page = null;

    private ?XoopsAdmin $admin = null;

    /**
     * For a function, where $xoops is not at hand.
     *
     * @return self the object of this page
     */
    public static function getInstance(): self
    {
        $xoops = $GLOBALS['xoops'] ?? null;

        return $xoops instanceof self ? $xoops : $GLOBALS['xoops'] = new self();
    }

    /**
     * Start the page. What the script prints from now on appears inside the theme.
     *
     * In the administration, the page gets the tabs of the module and the look that all modules share.
     *
     * @param string $template of this module, or empty for a page that prints its text itself
     * @param list<array{label: string, url: string, icon?: string, primary?: bool}> $actions
     *                         buttons at the top of a page of the administration
     * @param bool   $form     in the administration: the page is one form
     *
     * @return Page to give values to the template
     */
    public function header(string $template = '', array $actions = [], bool $form = false): Page
    {
        if (!$this->isAdministration()) {
            return $this->page = Page::open($template);
        }

        if ($template !== '') {
            $GLOBALS['xoopsOption']['template_main'] = $template;
        }
        $this->admin()->header($actions, $form);

        return $this->page = Page::current();
    }

    /**
     * Send the page.
     *
     * @throws LogicException without header() before it
     */
    public function footer(): void
    {
        if ($this->page === null) {
            throw new LogicException('Call $xoops->header() before $xoops->footer().');
        }
        $this->isAdministration() ? $this->admin()->footer() : $this->page->show();
    }

    /**
     * The administration of the module of this page: start page and About.
     *
     * @return XoopsAdmin the same one for the whole page
     */
    public function admin(): XoopsAdmin
    {
        if ($this->admin === null) {
            XoopsLoad::load('xoopsadmin');
            $this->admin = XoopsAdmin::current();
        }

        return $this->admin;
    }

    private function isAdministration(): bool
    {
        return ($GLOBALS['xoopsOption']['pagetype'] ?? '') === 'admin';
    }

    /**
     * The person who looks at the page.
     *
     * @return Visitor a member or a guest
     */
    public function user(): Visitor
    {
        return Visitor::current();
    }

    /**
     * @return XoopsDatabase the connection of this site
     */
    public function db(): XoopsDatabase
    {
        return $GLOBALS['xoopsDB'];
    }

    /**
     * Settings, handlers and paths of a module.
     *
     * @param string $dirname empty for the module of this page
     *
     * @return Helper|false false when the module is not active, or when this page belongs to no module
     */
    public function module(string $dirname = ''): Helper|false
    {
        if ($dirname === '') {
            $module = $GLOBALS['xoopsModule'] ?? null;
            if (!$module instanceof XoopsModule) {
                return false;
            }
            $dirname = (string) $module->getVar('dirname', 'n');
        }

        return Helper::getHelper($dirname);
    }

    /**
     * Did the visitor send a form? Without a valid token, the visitor goes back with a message.
     *
     * @param string $back    page with the form
     * @param string $message empty for the message of XOOPS
     *
     * @return bool false when nobody sent a form
     */
    public function received(string $back = 'index.php', string $message = ''): bool
    {
        return Submission::received($back, $message);
    }

    /**
     * Go to another page of this site, with a message. The script ends here.
     *
     * @param string $url     where to go
     * @param string $message what the visitor reads on the way
     * @param int    $seconds how long the message stays
     */
    public function redirect(string $url, string $message = '', int $seconds = 2): never
    {
        Page::leave($url, $message, $seconds);
    }
}
