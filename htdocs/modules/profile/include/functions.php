<?php
/**
 * Shared helpers for profile labels and edit permissions.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package   profile
 */

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/**
 * Resolve a database-backed language constant name for the active locale.
 *
 * Administrator-created free-text labels are returned unchanged.
 */
function profile_resolveLang(?string $key): string
{
    if ($key === null || $key === '') {
        return '';
    }

    require_once XOOPS_ROOT_PATH . '/class/language/LabelResolver.php';

    return XoopsLabelResolver::resolve($key, 'profile');
}

/**
 * A stored field title in the active language, escaped once for output in HTML.
 *
 * @param string|null $title the title as stored: a language constant name or free text
 */
function profile_titleForHtml(?string $title): string
{
    return MyTextSanitizer::getInstance()->htmlSpecialChars(profile_resolveLang($title));
}

/**
 * Get the fields an actor may edit.
 *
 * Webmaster accounts may edit every stock field marked editable. This is a
 * deliberate safety net for repaired/upgraded installations whose historic
 * profile_edit rows are incomplete; ordinary users remain permission-bound.
 *
 * @param array<int|string, ProfileField> $fields
 * @return int[]
 */
function profile_getEditableFieldIds(array $fields, XoopsUser $actor): array
{
    $moduleHandler = xoops_getHandler('module');
    $profileModule = $moduleHandler->getByDirname('profile');
    if (!is_object($profileModule)) {
        return [];
    }

    /** @var XoopsGroupPermHandler $groupPermHandler */
    $groupPermHandler = xoops_getHandler('groupperm');
    $editableIds = $groupPermHandler->getItemIds(
        'profile_edit',
        $actor->getGroups(),
        (int) $profileModule->getVar('mid'),
    );

    if ($actor->isAdmin()) {
        foreach ($fields as $field) {
            if ((int) $field->getVar('field_edit') === 1) {
                $editableIds[] = (int) $field->getVar('field_id');
            }
        }
    }

    return array_values(array_unique(array_map('intval', $editableIds)));
}
