<?php

declare(strict_types=1);

/**
 * Category permission check against the live install (run from htdocs/):
 *   php modules/pttnews/tests/check_permissions.php
 * Passes only with the final "... passed" line; restores what it changes.
 */

require getcwd() . '/mainfile.php';
require_once XOOPS_ROOT_PATH . '/modules/pttnews/preloads/autoloader.php';

use Xmf\Permissions\CapabilityAssignmentStore;
use Xmf\Permissions\PermissionAssignment;
use Xmf\Permissions\PermissionDecision;
use Xmf\Permissions\PermissionScope;
use Xmf\Permissions\PermissionScopeStore;
use Xmf\Permissions\PermissionSubjectType;
use XoopsModules\Pttnews\Permission;

$failures   = [];
$assertions = 0;
$check      = static function (bool $ok, string $what) use (&$failures, &$assertions): void {
    ++$assertions;
    echo ($ok ? 'PASS: ' : 'FAIL: ') . $what . "\n";
    if (!$ok) {
        $failures[] = $what;
    }
};

$db       = XoopsDatabaseFactory::getDatabaseConnection();
$gperm    = xoops_getHandler('groupperm');
$moduleId = Permission::moduleId();
$scope    = Permission::scope();
$scopes   = PermissionScopeStore::fromXoops();
$store    = CapabilityAssignmentStore::fromXoops();
$restore  = [];

try {
    $check($moduleId > 0, 'pttnews installed (mid ' . $moduleId . ')');
    $ids = [];
    $result = $db->query('SELECT category_id FROM `' . $db->prefix('pttnews_category') . '` ORDER BY category_id');
    while ($db->isResultSet($result) && false !== ($row = $db->fetchArray($result))) {
        $ids[] = (int) $row['category_id'];
    }
    $check(count($ids) >= 2, 'at least two categories: ' . implode(',', $ids));

    // Before: the old group-only answer for anonymous visitors.
    $oldAnonymous = array_values(array_intersect($ids, array_map('intval', $gperm->getItemIds(Permission::VIEW, [XOOPS_GROUP_ANONYMOUS], $moduleId))));
    sort($oldAnonymous);

    Permission::grantMissing($ids); // what the module update runs
    Permission::grantMissing($ids); // and it is idempotent
    $check([] !== $gperm->getGroupIds(Permission::VIEW, PermissionScope::DEFAULT_ITEM_ID, $moduleId), 'defaults seeded at item 0');

    $GLOBALS['xoopsUser'] = '';
    $newAnonymous = Permission::viewableCategoryIds();
    sort($newAnonymous);
    $withRows = array_values(array_filter($ids, static fn (int $id): bool => [] !== $gperm->getGroupIds(Permission::VIEW, $id, $moduleId)));
    $inheriting = array_values(array_diff($ids, $withRows));
    $defaultsAllowAnon = in_array(XOOPS_GROUP_ANONYMOUS, array_map('intval', $gperm->getGroupIds(Permission::VIEW, 0, $moduleId)), true);
    $expected = array_values(array_unique(array_merge($oldAnonymous, $defaultsAllowAnon ? $inheriting : [])));
    sort($expected);
    $check($newAnonymous === $expected, 'anonymous sees the same categories as before (' . implode(',', $newAnonymous) . ')');

    // A user Deny on one category hides it from that user only.
    // An unsaved member of Registered Users only; never written to the users table.
    $target = new XoopsUser();
    $target->setVar('uid', 999999);
    $target->setGroups([XOOPS_GROUP_USERS]);
    $category = $withRows[0] ?? $ids[0];
    if (!$scopes->hasOwnRights($moduleId, $scope, $category)) {
        $restore[] = static fn () => Permission::matrices()->setOwnRights($moduleId, $scope, Permission::capabilities(), $category, false);
        Permission::matrices()->setOwnRights($moduleId, $scope, Permission::capabilities(), $category, true);
    }
    if ($target instanceof XoopsUser) {
        $GLOBALS['xoopsUser'] = $target;
        $before = Permission::canView($category);
        $previousRows = $store->assignmentsForSubjectType($moduleId, PermissionSubjectType::User, $category);
        $restore[] = static fn () => $store->replaceAssignments($moduleId, PermissionSubjectType::User, $previousRows, null, '', $category);
        $store->replaceAssignments($moduleId, PermissionSubjectType::User, [
            new PermissionAssignment(PermissionSubjectType::User, (int) $target->getVar('uid'), Permission::VIEW, PermissionDecision::Deny, $category),
        ], null, 'check_permissions', $category);
        $fresh = Xmf\Permissions\CapabilityPermissionService::fromXoops();
        $check(!$fresh->isAllowed($moduleId, Permission::VIEW, $target, $category, $scope), 'user Deny hides category ' . $category . ' (was ' . ($before ? 'visible' : 'hidden') . ')');
        $check($fresh->isAllowed($moduleId, Permission::VIEW, null, $category, $scope) === in_array($category, $newAnonymous, true), 'anonymous unaffected by the user Deny');
    } else {
        echo "SKIP: no non-admin user for the Deny check\n";
    }

    // Inherit / own toggle on a scratch category id that does not exist yet.
    $scratch = max($ids) + 1000;
    $check(0 === Permission::matrices()->sourceItemId($moduleId, $scope, $scratch), 'a new category inherits the defaults');
    $check(Permission::matrices()->setOwnRights($moduleId, $scope, Permission::capabilities(), $scratch, true), 'give it own rights (copy of defaults)');
    $sorted = static function (array $ids): array {
        $ids = array_map('intval', $ids);
        sort($ids);

        return $ids;
    };
    $check(
        $sorted($gperm->getGroupIds(Permission::VIEW, $scratch, $moduleId)) === $sorted($gperm->getGroupIds(Permission::VIEW, 0, $moduleId)),
        'own rights start as a copy of the defaults',
    );
    Permission::delete($scratch);
    $check([] === $gperm->getGroupIds(Permission::VIEW, $scratch, $moduleId) && !$scopes->hasOwnRights($moduleId, $scope, $scratch), 'delete removes rows and marker');

    // The admin page: one workbench save switches own rights on and writes the row; off drops it.
    $restore[] = static fn () => Permission::delete($scratch);
    $workbench = Xmf\Permissions\PermissionWorkbench::fromXoops();
    $sections  = [new Xmf\Permissions\PermissionSection('categories', 'Categories', Permission::capabilities(), [0 => 'Defaults', $scratch => 'Scratch'], '', [], $scope)];
    $defaults  = $sorted($gperm->getGroupIds(Permission::VIEW, 0, $moduleId));
    $post      = static fn (string $own, array $groups): array => [
        Xmf\Permissions\PermissionWorkbench::FIELD       => ['categories' => [Permission::VIEW => [$scratch => array_fill_keys($groups, '1')]]],
        Xmf\Permissions\PermissionWorkbench::FIELD_CELLS => ['categories' => Permission::VIEW . '|' . $scratch],
        Xmf\Permissions\PermissionWorkbench::FIELD_OWN   => ['categories' => [$scratch => $own]],
    ];
    $check(isset($workbench->inheriting($moduleId, $sections)['categories'][$scratch]), 'workbench: scratch row inherits');
    $check(false !== $workbench->save($moduleId, $sections, $post('0', [XOOPS_GROUP_USERS])), 'workbench: save while inheriting')
        && $check([] === $gperm->getGroupIds(Permission::VIEW, $scratch, $moduleId), 'workbench: inheriting row not written');
    $check(false !== $workbench->save($moduleId, $sections, $post('1', [XOOPS_GROUP_USERS])), 'workbench: own on + row in one save');
    $check(
        $sorted($gperm->getGroupIds(Permission::VIEW, $scratch, $moduleId)) === $sorted([XOOPS_GROUP_ADMIN, XOOPS_GROUP_USERS]),
        'workbench: own rows = webmasters + ticked group',
    );
    $workbench->save($moduleId, $sections, $post('0', []));
    $check([] === $gperm->getGroupIds(Permission::VIEW, $scratch, $moduleId) && !$scopes->hasOwnRights($moduleId, $scope, $scratch), 'workbench: own off drops the rows');
    $check($sorted($gperm->getGroupIds(Permission::VIEW, 0, $moduleId)) === $defaults, 'workbench: defaults untouched');

    $html = (new Xmf\Permissions\PermissionWorkbenchRenderer())->render($sections, $workbench->state($moduleId, $sections), $workbench->groups(), $workbench->adminGroupIds(), '', $workbench->inheriting($moduleId, $sections));
    $check(str_contains($html, 'name="xmf_perm_own[categories][' . $scratch . ']"') && str_contains($html, 'data-item="' . $scratch . '"'), 'workbench renderer output');
} catch (Throwable $e) {
    $check(false, 'exception: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    foreach (array_reverse($restore) as $undo) {
        $undo();
    }
}

if ([] === $failures) {
    echo "check_permissions passed ({$assertions} assertions)\n";
    exit(0);
}
echo 'check_permissions FAILED: ' . implode('; ', $failures) . "\n";
exit(1);
