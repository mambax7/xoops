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

/**
 * Who may translate which language.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package   system
 * @since     2.8.0
 */

declare(strict_types=1);

use Xmf\I18n\Xoops\Registry\LocaleRow;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

require_once XOOPS_ROOT_PATH . '/modules/system/constants.php';

/**
 * The right to translate: a group permission with the registered languages as items.
 *
 * It opens modules/system/translate.php only. A translator is no administrator: the right to a
 * System section would also give the group the administration right of the System module.
 *
 * @category  Module
 * @package   system
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class SystemTranslators
{
    public const PERMISSION = 'system_translate';

    /**
     * @param XoopsGroupPermHandler $rights group permissions
     */
    public function __construct(private readonly XoopsGroupPermHandler $rights)
    {
    }

    /**
     * With the group permissions of the site.
     *
     * @return self
     */
    public static function create(): self
    {
        /** @var XoopsGroupPermHandler $rights */
        $rights = xoops_getHandler('groupperm');

        return new self($rights);
    }

    /**
     * Whether the page of the translators is open: System > Languages can be switched off.
     *
     * @return bool
     */
    public static function enabled(): bool
    {
        require_once XOOPS_ROOT_PATH . '/modules/system/include/functions.php';
        $active = xoops_getModuleOption('active_languages', 'system');

        return false === $active || (bool) $active; // false: the System module has no update yet
    }

    /**
     * The languages that a user may translate.
     *
     * Webmasters, and groups with the right to System > Languages, may translate all of them.
     *
     * @param XoopsUser       $user signed-in user
     * @param list<LocaleRow> $rows registered languages
     *
     * @return list<LocaleRow>
     */
    public function allowed(XoopsUser $user, array $rows): array
    {
        $groups = array_map('intval', $user->getGroups());
        $rows   = self::translatable($rows);
        if (in_array((int) XOOPS_GROUP_ADMIN, $groups, true) || $this->rights->checkRight('system_admin', XOOPS_SYSTEM_LANGUAGES, $groups)) {
            return $rows;
        }
        $ids = $this->assigned($groups);

        return array_values(array_filter($rows, static fn (LocaleRow $row): bool => in_array($row->localeId, $ids, true)));
    }

    /**
     * The languages that can be assigned: all but English, the language of the originals.
     *
     * @param list<LocaleRow> $rows registered languages
     *
     * @return list<LocaleRow>
     */
    public static function translatable(array $rows): array
    {
        return array_values(array_filter($rows, static fn (LocaleRow $row): bool => 'english' !== $row->legacyFolder));
    }

    /**
     * The languages that were assigned to groups.
     *
     * @param int|list<int> $groups group or groups
     *
     * @return list<int> ids of registered languages
     */
    public function assigned(int|array $groups): array
    {
        return array_values(array_map('intval', $this->rights->getItemIds(self::PERMISSION, $groups)));
    }

    /**
     * Whether languages can be assigned to a group. Webmasters have them all, and visitors have no name.
     *
     * @param int $group group
     *
     * @return bool
     */
    public static function assignable(int $group): bool
    {
        return !in_array($group, [(int) XOOPS_GROUP_ADMIN, (int) XOOPS_GROUP_ANONYMOUS], true);
    }

    /**
     * Replaces the languages of a group.
     *
     * @param int             $group     group
     * @param array<mixed>    $localeIds ids of registered languages, as sent by the form
     * @param list<LocaleRow> $rows      registered languages
     *
     * @return bool false if the database refused a change
     */
    public function assign(int $group, array $localeIds, array $rows): bool
    {
        $criteria = new CriteriaCompo(new Criteria('gperm_groupid', $group));
        $criteria->add(new Criteria('gperm_modid', 1));
        $criteria->add(new Criteria('gperm_name', self::PERMISSION));
        $saved = (bool) $this->rights->deleteAll($criteria);
        if (!self::assignable($group)) {
            return $saved;
        }
        $localeIds = array_map('intval', array_filter($localeIds, 'is_scalar'));
        foreach (self::translatable($rows) as $row) {
            if (in_array($row->localeId, $localeIds, true)) {
                $saved = (bool) $this->rights->addRight(self::PERMISSION, $row->localeId, $group) && $saved;
            }
        }

        return $saved;
    }

    /**
     * Removes the rights to a language that leaves the registry.
     *
     * @param int $localeId id of the language
     *
     * @return void
     */
    public function forget(int $localeId): void
    {
        if ($localeId > 0) {
            $this->rights->deleteByModule(1, self::PERMISSION, $localeId);
        }
    }
}
