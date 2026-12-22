<?php
/**
 * XOOPS Kernel Class - Enhanced Member Handler
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright       (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license         GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package         kernel
 * @since           2.0.0
 * @author          Kazumi Ono (AKA onokazu) http://www.myweb.ne.jp/, http://jp.xoops.org/
 * @version         2.0.0 - Enhanced with security hardening and PHP 8.2-8.5 compatibility
 */
defined('XOOPS_ROOT_PATH') || exit('Restricted access');

require_once __DIR__ . '/user.php';
require_once __DIR__ . '/group.php';
require_once __DIR__ . '/../class/XoopsTokenHandler.php';
require_once __DIR__ . '/user2fa.php';

/**
 * XOOPS member handler class.
 * This class provides simple interface (a facade class) for handling groups/users/
 * membership data with enhanced security and performance optimizations.
 *
 * @package kernel
 */
class XoopsMemberHandler
{
    /** Token scope of the remembered-device credentials ("remember me" cookies). */
    public const REMEMBER_SCOPE = 'rememberme';

    /** Most accounts one update of an activating bulk change of level writes. */
    private const LEVEL_BATCH = 500;

    // Security constants
    private const BIDI_CONTROL_REGEX = '/[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';
    private const SENSITIVE_PARAMS = [
        'token', 'access_token', 'id_token', 'password', 'pass', 'pwd',
        'secret', 'key', 'api_key', 'apikey', 'auth', 'authorization',
        'session', 'sid', 'code', 'csrf', 'nonce'
    ];
    private const MAX_BATCH_SIZE = 1000;
    private const LOG_CONTEXT_MAX_LENGTH = 256;

    /**
     * @var XoopsGroupHandler Reference to group handler(DAO) class
     */
    protected $groupHandler;

    /**
     * @var XoopsUserHandler Reference to user handler(DAO) class
     */
    protected $userHandler;

    /**
     * @var XoopsMembershipHandler Reference to membership handler(DAO) class
     */
    protected $membershipHandler;

    /**
     * Token handler used to drop an account's tokens when the account is deleted.
     * Null only when the connection is not the MySQL one every supported site uses.
     *
     * @var XoopsTokenHandler|null
     */
    protected ?XoopsTokenHandler $tokenHandler = null;

    /**
     * @var XoopsUser2faHandler|null
     */
    protected ?XoopsUser2faHandler $user2faHandler = null;

    /**
     * @var array<int,XoopsUser> Temporary user objects cache
     */
    protected $membersWorkingList = [];

    /**
     * Per-request memo for getGroupList() when called without criteria.
     *
     * The unfiltered list is requested repeatedly during a single render — the xoops2020
     * theme drives publisher's ItemHandler once per section and each call asked again,
     * producing ~50 identical "SELECT * FROM groups" per page. The set cannot change
     * mid-request except through insertGroup()/deleteGroup(), which both clear this.
     *
     * Only the no-criteria case is memoised; filtered calls (3 sites in the tree) still
     * query, so no criteria-keying subtleties are introduced.
     *
     * @var array<int,string>|null
     */
    protected $groupListCache;

    /**
     * Constructor
     * @param XoopsDatabase $db Database connection object
     */
    public function __construct(XoopsDatabase $db)
    {
        $this->groupHandler = new XoopsGroupHandler($db);
        $this->userHandler = new XoopsUserHandler($db);
        $this->membershipHandler = new XoopsMembershipHandler($db);
        $this->tokenHandler = self::tokenHandlerFor($db);
        $this->user2faHandler = self::user2faHandlerFor($db);
    }

    /**
     * The token handler for a connection.
     *
     * Tokens need the concrete MySQL connection; every supported connection
     * is one, and without it there are no tokens to delete.
     *
     * @param XoopsDatabase $db Database connection object
     * @return XoopsTokenHandler|null
     */
    protected static function tokenHandlerFor(XoopsDatabase $db): ?XoopsTokenHandler
    {
        return $db instanceof XoopsMySQLDatabase ? new XoopsTokenHandler($db) : null;
    }

    /**
     * The token store of this handler's connection, for account credentials
     * such as remembered devices.
     *
     * @return XoopsTokenHandler|null null when the connection is not the MySQL one
     */
    public function getTokenHandler(): ?XoopsTokenHandler
    {
        return $this->tokenHandler;
    }

    /**
     * Stop every remembered device of an account from signing in automatically.
     *
     * Each remember-me cookie is a token row; this marks every live one used.
     * Sessions those cookies already opened are not ended: they keep their
     * normal lifetime.
     *
     * @param int $uid the account
     * @return bool true when the store was updated (also when no row was live), false when it could not be
     */
    public function forgetRememberedDevices(int $uid): bool
    {
        if ($uid < 1 || null === $this->tokenHandler) {
            return false;
        }
        try {
            return $this->tokenHandler->revokeByScope($uid, self::REMEMBER_SCOPE);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * The second-factor handler for a connection.
     *
     * Same rule as the tokens: without the concrete MySQL connection there
     * is no factor row to delete.
     *
     * @param XoopsDatabase $db Database connection object
     * @return XoopsUser2faHandler|null
     */
    protected static function user2faHandlerFor(XoopsDatabase $db): ?XoopsUser2faHandler
    {
        return $db instanceof XoopsMySQLDatabase ? new XoopsUser2faHandler($db) : null;
    }

    /**
     * Create a new group
     * @return XoopsGroup Reference to the new group
     */
    public function &createGroup()
    {
        $inst = $this->groupHandler->create();
        return $inst;
    }

    /**
     * Create a new user
     * @return XoopsUser Reference to the new user
     */
    public function createUser()
    {
        $inst = $this->userHandler->create();
        return $inst;
    }

    /**
     * Retrieve a group
     * @param int $id ID for the group
     * @return XoopsGroup|false XoopsGroup reference to the group or false
     */
    public function getGroup($id)
    {
        return $this->groupHandler->get($id);
    }

    /**
     * Retrieve a user (with caching)
     * @param int $id ID for the user
     * @return XoopsUser|false Reference to the user or false
     */
    public function getUser($id)
    {
        $id = (int)$id;
        if (!isset($this->membersWorkingList[$id])) {
            $this->membersWorkingList[$id] = $this->userHandler->get($id);
        }
        return $this->membersWorkingList[$id];
    }

    /**
     * Retrieve a user, telling a missing account from a failed read.
     *
     * getUser() returns null for both, since the database reports a failed
     * query as false rather than an exception. A caller that must not treat an
     * unreadable account as a missing one (the remember-me restore keeps its
     * cookie for a later request) uses this instead. A found account joins the
     * getUser() cache; a failed read is not cached.
     *
     * @param int $id ID of the user
     * @return XoopsUser|false|null the account; false when no account has this ID;
     *                              null when the account could not be read
     */
    public function lookupUser(int $id): XoopsUser|false|null
    {
        if ($id < 1) {
            return false;
        }
        if (isset($this->membersWorkingList[$id])) {
            return $this->membersWorkingList[$id];
        }
        /** @var XoopsMySQLDatabase $db */
        $db     = $this->userHandler->db;
        $result = $db->query('SELECT * FROM ' . $this->userHandler->table . ' WHERE uid = ' . $id);
        if (!$db->isResultSet($result) || !($result instanceof \mysqli_result)) {
            return null;
        }
        $row = $db->fetchArray($result);
        if (!is_array($row)) {
            return false;
        }
        $user = $this->userHandler->create(false);
        if (!($user instanceof XoopsUser)) {
            return null;
        }
        $user->assignVars($row);

        return $this->membersWorkingList[$id] = $user;
    }

    /**
     * Delete a group
     * @param XoopsGroup $group Reference to the group to delete
     * @return bool TRUE on success, FALSE on failure
     */
    public function deleteGroup(XoopsGroup $group)
    {
        $criteria = $this->createSafeInCriteria('groupid', $group->getVar('groupid'));
        $s1 = $this->membershipHandler->deleteAll($criteria);
        $s2 = $this->groupHandler->delete($group);
        $this->groupListCache = null;   // the memoised list is now stale
        return ($s1 && $s2);
    }

    /**
     * Delete a user
     * @param XoopsUser $user Reference to the user to delete
     * @return bool TRUE on success, FALSE on failure
     */
    public function deleteUser(XoopsUser $user)
    {
        // Tokens go first: a user delete that fails afterwards must not leave
        // a dead account with live tokens, and a token delete that fails
        // stops the account delete for the same reason.
        // Read once: nothing after the account delete may depend on the object.
        $uid = (int) $user->getVar('uid');
        if (null !== $this->tokenHandler && !$this->tokenHandler->deleteByUid($uid)) {
            return false;
        }
        $criteria = $this->createSafeInCriteria('uid', $user->getVar('uid'));
        if (!$this->membershipHandler->deleteAll($criteria) || !$this->userHandler->delete($user)) {
            return false;
        }
        // Users and memberships can be MyISAM. Keep the factor until the
        // account is gone: deleting it first would disable 2FA on a failed
        // account deletion, and a transaction cannot restore a MyISAM user.
        try {
            if (null !== $this->user2faHandler && !$this->user2faHandler->deleteByUid($uid)) {
                throw new \RuntimeException('Second-factor cleanup failed');
            }
        } catch (\Throwable $e) {
            // The account is already gone; an orphaned factor grants no login.
            $this->warnAfterDelete(sprintf('User %d deleted; second-factor cleanup unavailable', $uid));
        }
        // Modules that keep rows per user (the profile module does) remove
        // them here. $user still holds the deleted account's values.
        // Listeners work on this site's tables, so a handler built on another
        // connection, whose uid is another site's account, tells nobody.
        try {
            if (class_exists('XoopsPreload') && isset($GLOBALS['xoopsDB']) && $this->userHandler->db === $GLOBALS['xoopsDB']) {
                XoopsPreload::getInstance()->triggerEvent('core.behavior.user.delete', $user);
            }
        } catch (\Throwable $e) {
            // Where it failed, without the exception's own text: that can hold a server path.
            $this->warnAfterDelete(sprintf(
                'User %d deleted; a core.behavior.user.delete listener failed: %s at %s:%d',
                $uid,
                $e::class,
                basename($e->getFile()),
                $e->getLine(),
            ));
        }

        return true;
    }

    /**
     * Report a cleanup that failed once the account was gone. A diagnostic
     * handler that throws must not report the deletion as failed.
     *
     * @param string $message
     * @return void
     */
    private function warnAfterDelete(string $message): void
    {
        try {
            trigger_error($message, E_USER_WARNING);
        } catch (\Throwable) {
            // the account is already gone
        }
    }

    /**
     * Insert a group into the database
     * @param XoopsGroup $group Reference to the group to insert
     * @return bool TRUE on success, FALSE on failure
     */
    public function insertGroup(XoopsGroup $group)
    {
        $this->groupListCache = null;   // name may have changed, or this is a new group
        return $this->groupHandler->insert($group);
    }

    /**
     * Insert a user into the database
     * @param XoopsUser $user Reference to the user to insert
     * @param bool $force Force insertion even if user already exists
     * @return int|bool the account's uid (as the user handler answers) on success, FALSE on failure
     */
    public function insertUser(XoopsUser $user, $force = false)
    {
        // A change of level (activation, deactivation, either admin form,
        // Protector) forgets the account's remembered devices: a cookie issued
        // before the account was deactivated must not work again once it is
        // reactivated. They are forgotten before the save, so a reactivated
        // account does not become eligible while the devices this forget saw
        // are still live; should the save then fail, they are forgotten all
        // the same. When they cannot be forgotten, a save that activates an
        // inactive account is refused; any other change of level goes ahead,
        // since an inactive account cannot restore and its activation forgets
        // the devices then. A password sign-in already past its level check
        // when the forget runs can still store a device after it, for the same
        // reason harmless.
        // A change to a level other than 0 is then saved only while the account
        // is still at the level read before the forget, in one statement
        // (XoopsUserHandler::insertAtLevel()), so an account deactivated by
        // someone else after its devices were forgotten (its devices perhaps
        // still live) is not activated again; the save is refused instead, as
        // updateUsersByField() does for many accounts. A deactivation is saved
        // as it is, and protects whatever it reaches. An account already saved
        // (clean, its level still flagged as changed) goes to the plain save,
        // which writes nothing, as before.
        if ($user->isNew() || !$user->isDirty() || empty($user->vars['level']['changed'])) {
            return $this->userHandler->insert($user, $force);
        }
        $uid   = (int) $user->getVar('uid');
        $level = (int) $user->getVar('level');
        if (null === $this->tokenHandler || 0 === $level) {
            $this->forgetDevicesForLevelChange([$uid]);
            return $this->userHandler->insert($user, $force);
        }
        $stored = $this->storedLevel($uid);
        if (null === $stored) {
            return self::refuseLevelChange($user, '_XOBJ_ERR_LEVEL_UNREADABLE', 'Account ' . $uid . ' was not saved: its stored level could not be read');
        }
        if ([] !== $this->forgetDevicesForLevelChange([$uid]) && 0 === $stored) {
            return self::refuseLevelChange($user, '_XOBJ_ERR_LEVEL_DEVICES', 'Account ' . $uid . ' was not activated: its remembered devices could not be forgotten');
        }
        // Also when the stored level is already the new one: the fields saved with
        // the level (an activation clears its key) must not overwrite those of a
        // change that came in between, such as a deactivation's new key.
        $saved = $this->userHandler->insertAtLevel($user, $stored);
        if (true === $saved) {
            return $uid;
        }

        return false === $saved
            ? self::refuseLevelChange($user, '_XOBJ_ERR_LEVEL_CHANGED', 'Account ' . $uid . ' was not saved: its level was changed by someone else meanwhile')
            : self::refuseLevelChange($user, '_XOBJ_ERR_LEVEL_NOT_SAVED', 'Account ' . $uid . ' was not saved: the change of level could not be written');
    }

    /**
     * Refuse a change of level: tell the form through the account's errors, and report it.
     *
     * @param XoopsUser $user     the account not saved
     * @param string    $constant the language constant of the error the form shows
     * @param string    $report   the warning for the log, naming the account
     * @return false
     */
    private static function refuseLevelChange(XoopsUser $user, string $constant, string $report): bool
    {
        // global.php is loaded on every page; the fallback serves code that runs without it
        $user->setErrors(defined($constant) ? constant($constant) : $report);
        self::reportLevelChange($report);

        return false;
    }

    /**
     * Forget the remembered devices of accounts whose level is being changed.
     *
     * One statement per batch of accounts; every batch is tried. A failure is
     * reported once, never thrown at the caller, which decides whether the
     * change of level may go ahead.
     *
     * @param int[] $uids the accounts
     * @return int[] the accounts whose devices could not be forgotten
     */
    private function forgetDevicesForLevelChange(array $uids): array
    {
        if (null === $this->tokenHandler) {
            return [];  // no token store, so nothing is remembered
        }
        $failed = $this->tokenHandler->revokeByScopeForUids($uids, self::REMEMBER_SCOPE);
        if ([] !== $failed) {
            $named = 1 === count($failed)
                ? 'account ' . $failed[0]
                : count($failed) . ' accounts (' . implode(', ', array_slice($failed, 0, 10)) . (count($failed) > 10 ? ', ...' : '') . ')';
            self::reportLevelChange('Could not forget the remembered devices of ' . $named . ' after a change of level');
        }

        return $failed;
    }

    /**
     * The account's level as the database holds it now.
     *
     * Read past the getUser() cache, which may hold the very object being saved.
     *
     * @param int $uid the account
     * @return int|null null when the account cannot be read or is gone
     */
    private function storedLevel(int $uid): ?int
    {
        try {
            $rows = $this->userHandler->getAll(new Criteria('uid', $uid), ['level'], false, false);
        } catch (\Throwable $e) {
            return null;
        }

        return isset($rows[0]['level']) ? (int) $rows[0]['level'] : null;
    }

    /**
     * Report a remembered-device failure during a change of level.
     *
     * @param string $message what failed
     * @return void
     */
    private static function reportLevelChange(string $message): void
    {
        try {
            trigger_error($message, E_USER_WARNING);
        } catch (\Throwable $e) {
            // A strict error handler may turn the warning into an exception;
            // the report is best effort and must not stop the caller.
        }
    }

    /**
     * Retrieve groups from the database
     * @param CriteriaElement|null $criteria {@link CriteriaElement}
     * @param bool $id_as_key Use the group's ID as key for the array?
     * @return array Array of {@link XoopsGroup} objects
     */
    public function getGroups($criteria = null, $id_as_key = false)
    {
        return $this->groupHandler->getObjects($criteria, $id_as_key);
    }

    /**
     * Retrieve users from the database
     * @param CriteriaElement|null $criteria {@link CriteriaElement}
     * @param bool $id_as_key Use the user's ID as key for the array?
     * @return array Array of {@link XoopsUser} objects
     */
    public function getUsers($criteria = null, $id_as_key = false)
    {
        return $this->userHandler->getObjects($criteria, $id_as_key);
    }

    /**
     * Get a list of groupnames and their IDs
     * @param CriteriaElement|null $criteria {@link CriteriaElement} object
     * @return array Associative array of group-IDs and names
     */
    public function getGroupList($criteria = null)
    {
        // Unfiltered calls dominate (57 of 60 in this tree) and are the ones repeated
        // dozens of times per page, so memoise just those for the life of the request.
        if (null === $criteria && null !== $this->groupListCache) {
            return $this->groupListCache;
        }

        $groups = $this->groupHandler->getObjects($criteria, true);
        $ret = [];
        foreach (array_keys($groups) as $i) {
            $ret[$i] = $groups[$i]->getVar('name');
        }

        if (null === $criteria) {
            $this->groupListCache = $ret;
        }

        return $ret;
    }

    /**
     * Get a list of usernames and their IDs
     * @param CriteriaElement|null $criteria {@link CriteriaElement} object
     * @return array Associative array of user-IDs and names
     */
    public function getUserList($criteria = null)
    {
        $users = $this->userHandler->getObjects($criteria, true);
        $ret = [];
        foreach (array_keys($users) as $i) {
            $ret[$i] = $users[$i]->getVar('uname');
        }
        return $ret;
    }

    /**
     * Add a user to a group
     * @param int $group_id ID of the group
     * @param int $user_id ID of the user
     * @return XoopsMembership|bool XoopsMembership object on success, FALSE on failure
     */
    public function addUserToGroup($group_id, $user_id)
    {
        $mship = $this->membershipHandler->create();
        $mship->setVar('groupid', (int)$group_id);
        $mship->setVar('uid', (int)$user_id);
        $result = $this->membershipHandler->insert($mship);
        return $result ? $mship : false;
    }

    /**
     * Remove a list of users from a group
     * @param int $group_id ID of the group
     * @param array $user_ids Array of user-IDs
     * @return bool TRUE on success, FALSE on failure
     */
    public function removeUsersFromGroup($group_id, $user_ids = [])
    {
        $ids = $this->sanitizeIds($user_ids);
        if (empty($ids)) {
            return true; // No-op success
        }

        // Handle large batches
        if (count($ids) > self::MAX_BATCH_SIZE) {
            $batches = array_chunk($ids, self::MAX_BATCH_SIZE);
            foreach ($batches as $batch) {
                $criteria = new CriteriaCompo();
                $criteria->add(new Criteria('groupid', (int)$group_id));
                $criteria->add(new Criteria('uid', $batch, 'IN'));
                if (!$this->membershipHandler->deleteAll($criteria)) {
                    return false;
                }
            }
            return true;
        }

        $criteria = new CriteriaCompo();
        $criteria->add(new Criteria('groupid', (int)$group_id));
        $criteria->add(new Criteria('uid', $ids, 'IN'));
        return $this->membershipHandler->deleteAll($criteria);
    }

    /**
     * Get a list of users belonging to a group
     * @param int $group_id ID of the group
     * @param bool $asobject Return the users as objects?
     * @param int $limit Number of users to return
     * @param int $start Index of the first user to return
     * @return array Array of {@link XoopsUser} objects or user IDs
     */
    public function getUsersByGroup($group_id, $asobject = false, $limit = 0, $start = 0)
    {
        $user_ids = $this->membershipHandler->getUsersByGroup($group_id, $limit, $start);
        if (!$asobject || empty($user_ids)) {
            return $user_ids;
        }

        // Batch fetch users for better performance
        $criteria = new Criteria('uid', array_map('intval', $user_ids), 'IN');
        $users = $this->userHandler->getObjects($criteria, true);

        $ret = [];
        foreach ($user_ids as $uid) {
            if (isset($users[$uid])) {
                $ret[] = $users[$uid];
            }
        }
        return $ret;
    }

    /**
     * Get a list of groups that a user is member of
     * @param int $user_id ID of the user
     * @param bool $asobject Return groups as {@link XoopsGroup} objects or arrays?
     * @return array Array of objects or arrays
     */
    public function getGroupsByUser($user_id, $asobject = false)
    {
        $group_ids = $this->membershipHandler->getGroupsByUser($user_id);
        if (!$asobject || empty($group_ids)) {
            return $group_ids;
        }

        // Batch fetch groups for better performance
        $criteria = new Criteria('groupid', array_map('intval', $group_ids), 'IN');
        $groups = $this->groupHandler->getObjects($criteria, true);

        $ret = [];
        foreach ($group_ids as $gid) {
            if (isset($groups[$gid])) {
                $ret[] = $groups[$gid];
            }
        }
        return $ret;
    }

    /**
     * Log in a user with enhanced security
     * @param string $uname Username as entered in the login form
     * @param string $pwd Password entered in the login form
     * @return XoopsUser|false Logged in XoopsUser, FALSE if failed to log in
     */
    public function loginUser($uname, $pwd)
    {
        // No stored password holds a NUL byte (password_hash() refuses one), bcrypt
        // verification stops reading at one, and the rehash below would throw on it.
        if (str_contains((string) $pwd, "\0")) {
            return false;
        }

        // Use Criteria for safe querying of username; password is handled separately for verification
        // An IN list quotes every element, so a digit-only name stays a
        // string comparison ('1' does not match '001') and the index bounds it.
        $criteria = new Criteria('uname', [(string) $uname], 'IN');
        $criteria->setLimit(2); // Fetch at most 2 to detect duplicates

        $users = $this->userHandler->getObjects($criteria, false) ?: [];
        if (count($users) !== 1) {
            return false;
        }

        /** @var XoopsUser $user */
        $user = $users[0];
        $hash = $user->pass();

        // Check if password uses modern hashing
        $isModernHash = (isset($hash[0]) && $hash[0] === '$');

        if ($isModernHash) {
            // Modern password hash
            if (!password_verify($pwd, $hash)) {
                return false;
            }
            $rehash = password_needs_rehash($hash, PASSWORD_DEFAULT);
        } else {
            // Legacy MD5 hash - use timing-safe comparison
            $expectedHash = md5($pwd);
            if (!$this->hashEquals($expectedHash, $hash)) {
                return false;
            }
            $rehash = true; // Always upgrade from MD5
        }

        // Upgrade password hash if needed
        if ($rehash) {
            $columnLength = $this->getColumnCharacterLength('users', 'pass');
            if ($columnLength === null || $columnLength < 255) {
                $this->logSecurityEvent('Password column too small for modern hashes', [
                    'table' => 'users',
                    'column' => 'pass',
                    'current_length' => $columnLength
                ]);
            } else {
                $newHash  = password_hash($pwd, PASSWORD_DEFAULT);
                $replaced = $this->userHandler->replacePasswordHash((int) $user->getVar('uid'), (string) $hash, $newHash);
                if (true === $replaced) {
                    // Keep the object in step with the row: a digest taken from it
                    // (the two-factor challenge) must match. assignVar(), not setVar():
                    // the row already holds it, and a changed var would be written
                    // again unguarded by the last_login save, over a reset made since.
                    $user->assignVar('pass', $newHash);
                } elseif (false === $replaced) {
                    // The password changed after it was verified (a reset): the old one is no longer valid.
                    $this->logSecurityEvent('Password changed during sign-in', ['uid' => (int) $user->getVar('uid')]);

                    return false;
                } else {
                    // The row still holds the verified hash; sign in without the upgrade.
                    $this->logSecurityEvent('Password rehash not persisted', ['uid' => (int) $user->getVar('uid')]);
                }
            }
        }

        return $user;
    }

    /**
     * Get maximum character length for a table column
     * @param string $table Database table name
     * @param string $column Table column name
     * @return int|null Max length or null on error
     */
    public function getColumnCharacterLength($table, $column)
    {
        /** @var XoopsMySQLDatabase $db */
        $db = XoopsDatabaseFactory::getDatabaseConnection();

        $dbname = constant('XOOPS_DB_NAME');
        $table = $db->prefix($table);

        // Use quoteString if available, otherwise fall back to escape
        $quoteFn = method_exists($db, 'quoteString') ? 'quoteString' : 'escape';

        $sql = sprintf(
            'SELECT `CHARACTER_MAXIMUM_LENGTH` FROM `information_schema`.`COLUMNS` WHERE `TABLE_SCHEMA` = %s AND `TABLE_NAME` = %s AND `COLUMN_NAME` = %s',
            $db->$quoteFn($dbname),
            $db->$quoteFn($table),
            $db->$quoteFn($column)
        );

        /** @var mysqli_result|resource|false $result */
        $result = $db->query($sql);
        if ($db->isResultSet($result)) {
            $row = $db->fetchRow($result);
            if ($row) {
                return (int)$row[0];
            }
        }
        return null;
    }

    /**
     * Count users matching certain conditions
     * @param CriteriaElement|null $criteria {@link CriteriaElement} object
     * @return int Number of users
     */
    public function getUserCount($criteria = null)
    {
        return $this->userHandler->getCount($criteria);
    }

    /**
     * Count users belonging to a group
     * @param int $group_id ID of the group
     * @return int Number of users in the group
     */
    public function getUserCountByGroup($group_id)
    {
        return $this->membershipHandler->getCount(new Criteria('groupid', (int)$group_id));
    }

    /**
     * Update a single field in a user's record
     * @param XoopsUser $user Reference to the {@link XoopsUser} object
     * @param string $fieldName Name of the field to update
     * @param mixed $fieldValue Updated value for the field
     * @return int|bool the account's uid (as insertUser() answers) on success, FALSE on failure
     */
    public function updateUserByField(XoopsUser $user, $fieldName, $fieldValue)
    {
        $user->setVar($fieldName, $fieldValue);
        return $this->insertUser($user);
    }

    /**
     * Update a single field for multiple users
     * @param string $fieldName Name of the field to update
     * @param mixed $fieldValue Updated value for the field
     * @param CriteriaElement|null $criteria {@link CriteriaElement} object
     * @return bool TRUE if success or unchanged, FALSE on failure
     */
    public function updateUsersByField($fieldName, $fieldValue, $criteria = null)
    {
        // A bulk change of level forgets the remembered devices of every account
        // whose level it changes, as insertUser() does, before the update, and
        // is refused, as there, when it would activate an inactive account
        // whose devices could not be forgotten, or when the accounts cannot be
        // listed at all. The listing pages nothing: $changing carries no limit
        // of its own, and updateAll() reads only the WHERE clause either.
        // An activating change then writes only the listed accounts still at
        // their listed level (writeListedLevels()); a deactivation is the
        // caller's single update, which protects whatever it reaches.
        // The column name is matched as MySQL matches it, and the level is
        // taken only as an integer, so the decision, the listing and the write
        // all use the value the column will hold.
        $changesLevel = is_string($fieldName) && 'level' === strtolower($fieldName);
        // updateAll() takes only a CriteriaElement, so other criteria would end in a
        // TypeError; with a token handler, the listing and the writes below would
        // drop them and reach every account. Refused either way.
        if ($changesLevel && null !== $criteria && !($criteria instanceof CriteriaElement)) {
            self::reportLevelChange('A change of level with criteria that are not a CriteriaElement was refused');
            return false;
        }
        if ($changesLevel && null !== $this->tokenHandler) {
            $level = filter_var($fieldValue, FILTER_VALIDATE_INT);
            if (false === $level) {
                self::reportLevelChange('A change of level to a value that is not an integer was refused');
                return false;
            }
            $fieldName  = 'level';
            $fieldValue = $level;
            $activating = 0 !== $level;
            $changing = new CriteriaCompo(new Criteria('level', $level, '<>'));
            if ($criteria instanceof CriteriaElement) {
                $changing->add($criteria);
            }
            try {
                $levels = array_map(
                    static fn ($row): int => (int) ($row['level'] ?? 0),
                    $this->userHandler->getAll($changing, ['uid', 'level'], false, true)
                );
            } catch (\Throwable $e) {
                self::reportLevelChange('Could not list the accounts whose remembered devices a change of level should forget');
                if ($activating) {
                    return false;
                }
                $levels = [];
            }
            foreach ($this->forgetDevicesForLevelChange(array_map('intval', array_keys($levels))) as $uid) {
                if ($activating && 0 === $levels[$uid]) {
                    self::reportLevelChange('Accounts were not activated: the remembered devices of account ' . $uid . ' could not be forgotten');
                    return false;
                }
            }
            if ($activating) {
                return $this->writeListedLevels($levels, $level, $criteria);
            }
        }

        return $this->userHandler->updateAll($fieldName, $fieldValue, $criteria);
    }

    /**
     * Write an activating change of level to the listed accounts that are still as listed.
     *
     * Each write is limited to accounts still at the level the listing read, so
     * an account whose level changed after its devices were forgotten (one
     * deactivated meanwhile, its devices perhaps still live) no longer matches
     * and is not activated; nor is one the caller's criteria no longer select.
     * The check is the level's value, not a version: an account activated and
     * deactivated again in between is back at its listed level and is activated,
     * as if this change had run after both. That deactivation, through this
     * handler, forgot the devices the activation in between allowed, unless
     * its own forget failed; a deactivation goes ahead then, with a warning.
     * One update per listed level and batch of accounts; every batch is tried.
     * The users table is MyISAM, so there is no transaction: a failed batch
     * leaves the others written, and the change is reported as failed.
     *
     * @param array<int, int>      $levels   uid => level as listed
     * @param int                  $level    the new level, not 0
     * @param CriteriaElement|null $criteria the caller's criteria
     * @return bool true when every write ran
     */
    private function writeListedLevels(array $levels, int $level, $criteria): bool
    {
        $byLevel = [];
        foreach ($levels as $uid => $listed) {
            $byLevel[$listed][] = (int) $uid;
        }
        $written = true;
        foreach ($byLevel as $listed => $uids) {
            foreach (array_chunk($uids, self::LEVEL_BATCH) as $batch) {
                $still = new CriteriaCompo(new Criteria('uid', $batch, 'IN'));
                $still->add(new Criteria('level', $listed));
                if ($criteria instanceof CriteriaElement) {
                    $still->add($criteria);
                }
                try {
                    $batchWritten = (bool) $this->userHandler->updateAll('level', $level, $still);
                } catch (\Throwable $e) {
                    // mysqli strict mode throws; the batches after this one still run
                    $batchWritten = false;
                }
                if (!$batchWritten) {
                    self::reportLevelChange('A change of level could not be written to ' . count($batch) . ' of the accounts it was to activate');
                    $written = false;
                }
            }
        }

        return $written;
    }

    /**
     * Activate a user
     * @param XoopsUser $user Reference to the {@link XoopsUser} object
     * @return bool TRUE on success, FALSE on failure
     */
    public function activateUser(XoopsUser $user)
    {
        if ($user->getVar('level') != 0) {
            return true;
        }
        $actkey = $user->getVar('actkey', 'n');
        $user->setVar('level', 1);

        // Clear activation key to make the activation link one-time-use
        $user->setVar('actkey', '');

        // Through insertUser(), which forgets the remembered devices on a change of level.
        if ($this->insertUser($user, true)) {
            return true;
        }
        // Not saved: the object goes back to the stored, inactive state, so a
        // retry with it runs the activation again instead of returning early.
        $user->setVar('level', 0);
        $user->setVar('actkey', $actkey);

        return false;
    }

    /**
     * Get a list of users belonging to certain groups and matching criteria
     * @param int|array $groups IDs of groups
     * @param CriteriaElement|null $criteria {@link CriteriaElement} object
     * @param bool $asobject Return the users as objects?
     * @param bool $id_as_key Use the UID as key for the array if $asobject is TRUE
     * @return array Array of {@link XoopsUser} objects or user IDs
     */
    public function getUsersByGroupLink($groups, $criteria = null, $asobject = false, $id_as_key = false)
    {
        $groups = (array)$groups;
        $validGroups = $this->sanitizeIds($groups);

        // If groups were specified but none are valid, return empty array
        if (!empty($groups) && empty($validGroups)) {
            return [];
        }

        $isDebug = $this->isDebugAllowed() && !$this->isProductionEnvironment();

        /** @var XoopsMySQLDatabase $db */
        $db = $this->userHandler->db;
        $select = $asobject ? 'u.*' : 'u.uid';
        $sql = "SELECT {$select} FROM " . $db->prefix('users') . ' u';
        $whereParts = [];

        if (!empty($validGroups)) {
            $linkTable = $db->prefix('groups_users_link');
            $group_in = '(' . implode(', ', $validGroups) . ')';
            $whereParts[] = "EXISTS (SELECT 1 FROM {$linkTable} m WHERE m.uid = u.uid AND m.groupid IN {$group_in})";
        }

        $limit = 0;
        $start = 0;
        $orderBy = '';

        if (isset($criteria) && is_subclass_of($criteria, 'CriteriaElement')) {
            $criteriaCompo = new CriteriaCompo();
            $criteriaCompo->add($criteria, 'AND');
            $sqlCriteria = preg_replace('/^\s*WHERE\s+/i', '', trim($criteriaCompo->render()));
            if ($sqlCriteria !== '') {
                $whereParts[] = $sqlCriteria;
            }

            $limit = (int)$criteria->getLimit();
            $start = (int)$criteria->getStart();

            // Apply safe sorting
            $sort = trim((string)$criteria->getSort());
            $order = trim((string)$criteria->getOrder());
            if ($sort !== '') {
                $allowed = $this->getAllowedSortFields();
                if (isset($allowed[$sort])) {
                    $orderBy = ' ORDER BY ' . $allowed[$sort];
                    $orderBy .= (strtoupper($order) === 'DESC') ? ' DESC' : ' ASC';
                }
            }
        }

        if (!empty($whereParts)) {
            $sql .= ' WHERE ' . implode(' AND ', $whereParts);
        }
        $sql .= $orderBy;

        $result = $db->query($sql, $limit, $start);
        if (!$db->isResultSet($result)) {
            $this->logDatabaseError('Query failed in getUsersByGroupLink', $sql, [
                'groups_count' => count($validGroups),
                'has_criteria' => isset($criteria)
            ], $isDebug);
            return [];
        }

        $ret = [];
        /** @var array $myrow */
        while (false !== ($myrow = $db->fetchArray($result))) {
            if ($asobject) {
                $user = new XoopsUser();
                $user->assignVars($myrow);
                if ($id_as_key) {
                    $ret[(int)$myrow['uid']] = $user;
                } else {
                    $ret[] = $user;
                }
            } else {
                $ret[] = (int)$myrow['uid'];
            }
        }

        return $ret;
    }

    /**
     * Get count of users belonging to certain groups and matching criteria
     * @param array $groups IDs of groups
     * @param CriteriaElement|null $criteria {@link CriteriaElement} object
     * @return int Count of users
     */
    public function getUserCountByGroupLink(array $groups, $criteria = null)
    {
        $validGroups = $this->sanitizeIds($groups);

        // If groups were specified but none are valid, return 0
        if (!empty($groups) && empty($validGroups)) {
            return 0;
        }

        $isDebug = $this->isDebugAllowed() && !$this->isProductionEnvironment();

        /** @var XoopsMySQLDatabase $db */
        $db = $this->userHandler->db;
        $sql = 'SELECT COUNT(*) FROM ' . $db->prefix('users') . ' u';
        $whereParts = [];

        if (!empty($validGroups)) {
            $linkTable = $db->prefix('groups_users_link');
            $group_in = '(' . implode(', ', $validGroups) . ')';
            $whereParts[] = "EXISTS (SELECT 1 FROM {$linkTable} m WHERE m.uid = u.uid AND m.groupid IN {$group_in})";
        }

        if (isset($criteria) && is_subclass_of($criteria, 'CriteriaElement')) {
            $criteriaCompo = new CriteriaCompo();
            $criteriaCompo->add($criteria, 'AND');
            $sqlCriteria = preg_replace('/^\s*WHERE\s+/i', '', trim($criteriaCompo->render()));
            if ($sqlCriteria !== '') {
                $whereParts[] = $sqlCriteria;
            }
        }

        if (!empty($whereParts)) {
            $sql .= ' WHERE ' . implode(' AND ', $whereParts);
        }

        $result = $db->query($sql);
        if (!$db->isResultSet($result)) {
            $this->logDatabaseError('Query failed in getUserCountByGroupLink', $sql, [
                'groups_count' => count($validGroups),
                'has_criteria' => $criteria instanceof \CriteriaElement,
            ], $isDebug);
            return 0;
        }
        /** @var \mysqli_result $result */
        $row = $db->fetchRow($result);
        return $row ? (int)$row[0] : 0;
    }

    // =========================================================================
    // Private Helper Methods
    // =========================================================================

    /**
     * Create a safe IN criteria for IDs
     * @param string $field Field name
     * @param mixed $value Single value or array of values
     * @return CriteriaElement
     */
    private function createSafeInCriteria($field, $value)
    {
        $ids = $this->sanitizeIds((array)$value);
        // An empty list renders as a constant false predicate, so no '(0)' sentinel is needed.
        return new Criteria($field, $ids, 'IN');
    }

    /**
     * Sanitize an array of IDs
     * @param array $ids Array of potential IDs
     * @return array Array of valid integer IDs
     */
    private function sanitizeIds(array $ids)
    {
        return array_values(array_filter(
            array_map('intval', array_filter($ids, function($v) {
                return is_int($v) || (is_string($v) && ctype_digit($v));
            })),
            function($v) { return $v > 0; }
        ));
    }

    /**
     * Get allowed sort fields for SQL queries
     * @return array Map of allowed field names to SQL columns
     */
    private function getAllowedSortFields()
    {
        return [
            // Non-prefixed (backward compatibility)
            'uid' => 'u.uid',
            'uname' => 'u.uname',
            'email' => 'u.email',
            'user_regdate' => 'u.user_regdate',
            'last_login' => 'u.last_login',
            'user_avatar' => 'u.user_avatar',
            'name' => 'u.name',
            'posts' => 'u.posts',
            'level' => 'u.level',
            // Prefixed (explicit)
            'u.uid' => 'u.uid',
            'u.uname' => 'u.uname',
            'u.email' => 'u.email',
            'u.user_regdate' => 'u.user_regdate',
            'u.last_login' => 'u.last_login',
            'u.user_avatar' => 'u.user_avatar',
            'u.name' => 'u.name',
            'u.posts' => 'u.posts',
            'u.level' => 'u.level'
        ];
    }

    /**
     * Timing-safe string comparison
     * @param string $expected Expected string
     * @param string $actual Actual string
     * @return bool TRUE if strings are equal
     */
    private function hashEquals(string $expected, string $actual): bool
    {
        return hash_equals($expected, $actual);
    }


    /**
     * Check if debug output is allowed
     * @return bool TRUE if debugging is allowed
     */
    private function isDebugAllowed()
    {
        $mode = (int)($GLOBALS['xoopsConfig']['debug_mode'] ?? 0);
        if (!in_array($mode, [1, 2], true)) {
            return false;
        }

        $level = XoopsLogger::debugLevel();
        $user = $GLOBALS['xoopsUser'] ?? null;
        $isAdmin = (bool)($GLOBALS['xoopsUserIsAdmin'] ?? false);

        switch ($level) {
            case 2:
                return $isAdmin;
            case 1:
                return $user !== null;
            default:
                return true;
        }
    }

    /**
     * Check if running in production environment
     * @return bool TRUE if in production
     */
    private function isProductionEnvironment()
    {
        // Check explicit production flag
        if (\defined('XOOPS_PRODUCTION') && \constant('XOOPS_PRODUCTION')) {
            return true;
        }

        // Check environment variable
        if (getenv('XOOPS_ENV') === 'production') {
            return true;
        }

        // Check for development indicators
        if ((\defined('XOOPS_DEBUG') && \constant('XOOPS_DEBUG')) ||
            (PHP_SAPI === 'cli') ||
            (isset($_SERVER['SERVER_ADDR']) && in_array($_SERVER['SERVER_ADDR'], ['127.0.0.1', '::1'], true))) {
            return false;
        }

        // Default to production for safety
        return true;
    }

    /**
     * Redact sensitive information from SQL queries
     * @param string $sql SQL query string
     * @return string Redacted SQL query
     */
    private function redactSql($sql)
    {
        // Redact quoted strings
        $sql = preg_replace("/'[^']*'/", "'?'", $sql);
        $sql = preg_replace('/"[^"]*"/', '"?"', $sql);
        $sql = preg_replace("/x'[0-9A-Fa-f]+'/", "x'?'", $sql);
        return $sql;
    }

    /**
     * Sanitize string for logging
     * @param string $str String to sanitize
     * @return string Sanitized string
     */
    private function sanitizeForLog($str)
    {
        // Remove control characters
        $str = preg_replace('/[\x00-\x1F\x7F]/', '', $str);
        // Remove BIDI control characters
        $str = preg_replace(self::BIDI_CONTROL_REGEX, '', $str);
        // Normalize whitespace
        $str = preg_replace('/\s+/', ' ', $str);
        // Limit length
        if (function_exists('mb_substr')) {
            return mb_substr($str, 0, self::LOG_CONTEXT_MAX_LENGTH);
        }
        return substr($str, 0, self::LOG_CONTEXT_MAX_LENGTH);
    }

    /**
     * Log database errors with context
     * @param string $message Error message
     * @param string $sql     SQL query that failed
     * @param array  $context Additional context
     * @param bool   $isDebug Whether debug mode is enabled
     * @return void
     */
    private function logDatabaseError($message, $sql, array $context, $isDebug)
    {
        /** @var XoopsMySQLDatabase $db */
        $db = $this->userHandler->db;

        $errorInfo = [
            'message' => $message,
            // during a login the global is still the '' that common.php seeds, not an object
            'user_id' => ($GLOBALS['xoopsUser'] ?? null) instanceof XoopsUser ? (int)$GLOBALS['xoopsUser']->getVar('uid') : 'anonymous',
            'timestamp' => date('Y-m-d H:i:s')
        ];

        // Add request context
        if (isset($_SERVER['REQUEST_METHOD'])) {
            $errorInfo['method'] = $this->sanitizeForLog($_SERVER['REQUEST_METHOD']);
            $errorInfo['uri'] = $this->sanitizeRequestUri();
        }

        // Add provided context
        $errorInfo = array_merge($errorInfo, $context);

        // Add database error if available
        if (method_exists($db, 'error')) {
            $errorInfo['db_error'] = $db->error();
        }
        if (method_exists($db, 'errno')) {
            $errorInfo['db_errno'] = $db->errno();
        }

        // Build log message
        $logMessage = $message . ' | Context: ' . json_encode($errorInfo, JSON_UNESCAPED_SLASHES);

        // Add SQL in debug mode only
        if ($isDebug) {
            $logMessage .= ' | SQL: ' . $this->redactSql($sql);
        }

        // Log the error
        if (class_exists('XoopsLogger')) {
            XoopsLogger::getInstance()->handleError(E_USER_WARNING, $logMessage, __FILE__, __LINE__);
        } else {
            error_log($logMessage);
        }
    }

    /**
     * Sanitize request URI for logging
     * @return string Sanitized URI
     */
    private function sanitizeRequestUri()
    {
        if (!isset($_SERVER['REQUEST_URI'])) {
            return 'cli';
        }

        $parts = parse_url($_SERVER['REQUEST_URI']);
        $path = $this->sanitizeForLog($parts['path'] ?? '/');

        if (isset($parts['query'])) {
            parse_str($parts['query'], $queryParams);
            foreach ($queryParams as $key => &$value) {
                if (in_array(strtolower($key), self::SENSITIVE_PARAMS, true)) {
                    $value = 'REDACTED';
                } else {
                    $value = is_array($value) ? '[ARRAY]' : $this->sanitizeForLog((string)$value);
                }
            }
            unset($value);
            $queryString = http_build_query($queryParams);
            return $queryString ? $path . '?' . $queryString : $path;
        }

        return $path;
    }

    /**
     * Log security-related events
     * @param string $event Event description
     * @param array $context Additional context
     */
    private function logSecurityEvent($event, array $context = [])
    {
        $logData = [
            'event' => $event,
            'timestamp' => date('Y-m-d H:i:s'),
            // during a login the global is still the '' that common.php seeds, not an object
            'user_id' => ($GLOBALS['xoopsUser'] ?? null) instanceof XoopsUser ? (int)$GLOBALS['xoopsUser']->getVar('uid') : 'anonymous',
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ];

        $logData = array_merge($logData, $context);
        $message = 'Security Event: ' . json_encode($logData, JSON_UNESCAPED_SLASHES);

        if (class_exists('XoopsLogger')) {
            XoopsLogger::getInstance()->handleError(E_USER_NOTICE, $message, __FILE__, __LINE__);
        } else {
            error_log($message);
        }
    }
}
