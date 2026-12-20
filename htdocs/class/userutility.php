<?php
/**
 *  Xoops Form Class Elements
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright       (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license             GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package             kernel
 * @since               2.3.0
 * @author              Taiwen Jiang <phppp@users.sourceforge.net>
 */

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/**
 * XoopsUserUtility
 *
 * @package Kernel
 * @author  Taiwen Jiang <phppp@users.sourceforge.net>
 */
class XoopsUserUtility
{
    /**
     * Errors held back during key storage calls: PHP's own warnings carry a
     * full filesystem path, and the storage's warnings would report a failure
     * that the caller reports once, after the error handler is restored.
     */
    private const QUIET_KEY_ERRORS = E_WARNING | E_NOTICE | E_USER_WARNING | E_USER_NOTICE;

    /** Seconds a remember-me cookie, its token row and its signed expiry last from the password sign-in. */
    public const REMEMBER_LIFETIME = 60 * 60 * 24 * 30;

    /**
     * One snapshot of the remember-me signing key, shared by the token's
     * fingerprint claim and its signature.
     *
     * The stored key is read once; the returned key object holds those bytes in
     * memory, so handing it to both rememberFingerprint() and
     * \Xmf\Jwt\TokenFactory::build() guarantees the two never see different
     * bytes, whatever happens to the key file between them.
     *
     * XMF writes the key as a SHA-512 hex digest, and reads a key file that is
     * empty, cut off or otherwise damaged as no key. Stored contents that are
     * not 64 or more lowercase hex characters cannot have signed a valid token.
     * An intact key is read without a lock. A missing key, or a readable key
     * file that holds no key, goes to Xmf\Key\FileStorage::replaceIfDamaged(),
     * which checks it again under a lock and replaces it once: concurrent
     * requests keep the one replacement where the lock can be taken, and the
     * key then read is the one stored, which another request may have
     * written. A lock file stays beside the key. Replacing a damaged key
     * revokes every remember-me cookie and raises an E_USER_NOTICE; deleting
     * the key file likewise revokes them, and a new key is created on next use
     * without a notice. (With OPcache timestamp validation off, a key file
     * deleted by hand still serves its cached copy until OPcache is reset.)
     * A key file that cannot be read (a folder in its place,
     * a file PHP may not read) is not taken for a damaged one, and one that
     * cannot be written (a read-only file) keeps its access mode: neither is
     * replaced. Other key storage (tests pass an Xmf\Key\ArrayStorage) gets a
     * new key through save(), without a lock.
     *
     * When no usable bytes can be read (the key could not be created, the file
     * is unreadable, the read throws, or a damaged key could not be replaced)
     * an E_USER_WARNING is raised and null is returned, and the caller must
     * issue nothing: a fingerprint keyed with '' would be an offline verifier
     * for a legacy unsalted hash. This runs during login and session restore,
     * so neither the read, the repair nor the report of a failure may throw.
     *
     * A key object, which callers passed before 2.7.5, is still accepted: its
     * signing bytes are read and checked as in 2.7.4.1, but a damaged key is
     * not replaced, since the storage behind it cannot be reached.
     *
     * @param \Xmf\Key\StorageInterface|\Xmf\Key\KeyAbstract|null $stored key storage, or the key
     *                                                itself; null for the site's own key files
     * @return \Xmf\Key\KeyAbstract|null null when no signing bytes are available
     */
    public static function rememberKey(\Xmf\Key\StorageInterface|\Xmf\Key\KeyAbstract|null $stored = null): ?\Xmf\Key\KeyAbstract
    {
        if ($stored instanceof \Xmf\Key\KeyAbstract) {
            $signing = self::readRememberSigning(static fn (): mixed => $stored->getSigning());
            if ($signing instanceof \Throwable) {
                self::warnRememberKey(self::describeRememberKeyFailure($signing));

                return null;
            }
            if (false === $signing) {
                self::warnRememberKey('the stored key is damaged or empty');

                return null;
            }

            return self::rememberKeySnapshot($signing);
        }
        $storage = $stored;
        if (null === $storage) {
            set_error_handler(static fn (): bool => true, self::QUIET_KEY_ERRORS);
            try {
                $storage = new \Xmf\Key\FileStorage();
            } catch (\Throwable $e) {
                $storage = $e;
            } finally {
                restore_error_handler();
            }
            if ($storage instanceof \Throwable) {
                self::warnRememberKey(self::describeRememberKeyFailure($storage));

                return null;
            }
        }

        $read     = static fn (): mixed => $storage->fetch('rememberme');
        $signing  = self::readRememberSigning($read);
        $state    = null;
        $replaced = false;
        if (false === $signing) {
            $state = self::rememberKeyState($storage);
            if ('unreadable' !== $state) {
                $replaced = self::replaceRememberKey($storage);
                $signing  = self::readRememberSigning($read);
                // The write revoked every cookie, whether or not the key reads back now.
                if ('damaged' === $state && true === $replaced) {
                    self::warnRememberKey('the stored key was damaged and has been replaced', E_USER_NOTICE);
                }
                if (false === $signing && $replaced instanceof \Throwable) {
                    $signing = $replaced; // no key, and generating or storing one threw
                }
            }
        }
        if ($signing instanceof \Throwable) {
            self::warnRememberKey(self::describeRememberKeyFailure($signing));

            return null;
        }
        if (!is_string($signing)) {
            self::warnRememberKey('damaged' === $state && true !== $replaced
                ? 'the stored key is damaged and could not be replaced'
                : 'no signing bytes in key storage');

            return null;
        }

        return self::rememberKeySnapshot($signing);
    }

    /**
     * A key that holds the given signing bytes in memory only.
     *
     * @param string $signing the signing bytes
     * @return \Xmf\Key\KeyAbstract
     */
    private static function rememberKeySnapshot(string $signing): \Xmf\Key\KeyAbstract
    {
        $snapshot = new \Xmf\Key\ArrayStorage();
        $snapshot->save('rememberme', $signing);

        return new \Xmf\Key\Basic($snapshot, 'rememberme');
    }

    /**
     * Read the stored signing bytes and classify the result.
     *
     * The storage's file calls can warn with a full filesystem path, and a
     * storage that prints is contained, so both are kept from the page.
     *
     * @param callable(): mixed $read reads the signing bytes from the storage or the key
     * @return string|false|\Throwable the signing bytes; false when no
     *                                 well-formed key is stored; the error
     *                                 when the read failed
     */
    private static function readRememberSigning(callable $read): string|false|\Throwable
    {
        $signing = self::readRememberBytes($read);
        if ($signing instanceof \Throwable) {
            return $signing;
        }

        if (!is_string($signing) || !self::isRememberKeyBytes($signing)) {
            return false;
        }

        return $signing;
    }

    /**
     * Read from key storage with its warnings and output held back.
     *
     * @param callable(): mixed $read reads the signing bytes from the storage or the key
     * @return mixed what the read returned, or what was thrown
     */
    private static function readRememberBytes(callable $read): mixed
    {
        set_error_handler(static fn (): bool => true, self::QUIET_KEY_ERRORS);
        $level = ob_get_level();
        ob_start();
        try {
            $bytes = $read();
        } catch (\Throwable $e) {
            $bytes = $e;
        }
        try {
            while (ob_get_level() > $level && ob_end_clean()) {
                // discarded
            }
        } catch (\Throwable $e) {
            $bytes = $e; // a buffer whose handler throws
        } finally {
            restore_error_handler();
        }

        return $bytes;
    }

    /**
     * What stands where no well-formed key was read.
     *
     * Only a key file that can be read and holds no key is damaged: a folder
     * in its place, or a file PHP may not read, is unreadable and must not be
     * replaced, since the key in it can be intact. Other storage reports a
     * failed read as false (StorageInterface::fetch()), so there only stored
     * bytes that are not a key are damaged; a key that exists but reads as
     * false, or reads as a key on this second look, is unreadable for now.
     *
     * @param \Xmf\Key\StorageInterface $storage the key storage
     * @return string 'missing', 'damaged' or 'unreadable'
     */
    private static function rememberKeyState(\Xmf\Key\StorageInterface $storage): string
    {
        set_error_handler(static fn (): bool => true, self::QUIET_KEY_ERRORS);
        try {
            if (!($storage instanceof \Xmf\Key\FileStorage)) {
                if (true !== $storage->exists('rememberme')) {
                    return 'missing';
                }

                $bytes = self::readRememberBytes(static fn (): mixed => $storage->fetch('rememberme'));

                // A key that reads well now failed only for a moment: it is not replaced.
                return is_string($bytes) && !self::isRememberKeyBytes($bytes) ? 'damaged' : 'unreadable';
            }
            $file = (string) (new \ReflectionMethod($storage, 'fileName'))->invoke($storage, 'rememberme');
            clearstatcache(true, $file);

            return match (true) {
                !file_exists($file)                  => 'missing',
                is_file($file) && is_readable($file) => 'damaged',
                default                              => 'unreadable',
            };
        } catch (\Throwable) {
            return 'unreadable';
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Store a new key in place of a missing or damaged one.
     *
     * File storage replaces it under its lock and keeps a key that another
     * request stored meanwhile, or that is intact on disk. The storage's own
     * warnings are held back: the caller reads the key again and reports the
     * outcome once.
     *
     * @param \Xmf\Key\StorageInterface $storage the key storage
     * @return bool|\Throwable true when this call stored a new key; what was
     *                         thrown when generating or storing it failed
     */
    private static function replaceRememberKey(\Xmf\Key\StorageInterface $storage): bool|\Throwable
    {
        set_error_handler(static fn (): bool => true, self::QUIET_KEY_ERRORS);
        try {
            $key = \Xmf\Random::generateKey();

            return true === ($storage instanceof \Xmf\Key\FileStorage
                ? $storage->replaceIfDamaged('rememberme', $key, self::isRememberKeyBytes(...))
                : $storage->save('rememberme', $key));
        } catch (\Throwable $e) {
            return $e;
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Whether stored key bytes have the form XMF writes: a hex digest, 64 or
     * more lowercase hex characters.
     *
     * @param mixed $bytes what the key storage returned
     * @return bool
     */
    private static function isRememberKeyBytes(mixed $bytes): bool
    {
        return is_string($bytes) && 1 === preg_match('/^[0-9a-f]{64,}$/D', $bytes);
    }

    /**
     * Describe a key storage failure by class and location only: the message
     * can carry a filesystem path, and so can the name of an anonymous class,
     * which is cut at "@anonymous".
     *
     * @param \Throwable $failure what was thrown
     * @return string
     */
    private static function describeRememberKeyFailure(\Throwable $failure): string
    {
        $class = get_class($failure);
        if (str_contains($class, '@anonymous')) {
            $class = strstr($class, '@anonymous', true) . '@anonymous';
        }

        return sprintf('%s at %s:%d', $class, basename($failure->getFile()), $failure->getLine());
    }

    /**
     * Report a remember-me key problem without letting the report itself fail.
     *
     * A module or an error-screen provider may install an error handler that
     * converts warnings into an ErrorException. Such an exception would end
     * the login or restore the report was meant to explain, so the report is
     * contained the way modules/system/preloads/core.php contains its
     * online-tracking report.
     *
     * @param string $detail what happened; must not carry a message or full path
     * @param int    $level  E_USER_WARNING, or E_USER_NOTICE for a replaced key
     * @return void
     */
    private static function warnRememberKey(string $detail, int $level = E_USER_WARNING): void
    {
        try {
            trigger_error('Remember-me signing key: ' . $detail, $level);
        } catch (\Throwable $ignored) {
            // The caller already handles the outcome.
        }
    }

    /**
     * Fingerprint of the stored password hash, carried in the remember-me token.
     *
     * Any change to the persisted hash (a password change through any path, the
     * rehash on login, a directory sync that writes a new hash) changes the value
     * and so revokes every token issued before it. It is keyed with the token's
     * own signing key because the token payload is readable by the client, and an
     * unkeyed digest of a legacy unsalted hash would be an offline verifier.
     *
     * @param XoopsUser $user       the account the token is issued for
     * @param string    $signingKey rememberKey()->getSigning()
     * @return string 64 lowercase hex characters
     */
    public static function rememberFingerprint(XoopsUser $user, string $signingKey): string
    {
        // 'n' returns the stored value as is; the default format HTML-escapes.
        return hash_hmac('sha256', 'xoops-remember-pfp:' . (string) $user->getVar('pass', 'n'), $signingKey);
    }

    /**
     * The name of the remember-me cookie, or '' when the feature is disabled.
     *
     * @return string
     */
    public static function rememberCookieName(): string
    {
        $name = $GLOBALS['xoopsConfig']['usercookie'] ?? '';

        // The login forms and the sign-in treat any falsy setting, '0' included, as off.
        return (is_string($name) && '' !== $name && '0' !== $name) ? $name : '';
    }

    /**
     * Verify and decode a remember-me token without letting a malformed one end the request.
     *
     * firebase/php-jwt reads header fields before it checks the signature, and
     * some malformed headers raise a TypeError the XMF reader does not catch.
     * Such a token is simply not a credential.
     *
     * @param \Xmf\Key\KeyAbstract $key   snapshot from rememberKey()
     * @param mixed                $token raw cookie value
     * @return object|false the verified claims, or false
     */
    public static function readRememberClaims(\Xmf\Key\KeyAbstract $key, mixed $token): object|false
    {
        if (!is_string($token) || '' === $token) {
            return false;
        }
        try {
            /** @var object|false $claims XMF's documented result; checked below all the same */
            $claims = \Xmf\Jwt\TokenReader::fromString($key, $token);
        } catch (\Throwable $e) {
            // Refused without a report: a report could itself throw under a strict error handler.
            return false;
        }

        return is_object($claims) ? $claims : false;
    }

    /**
     * The account a remember-me cookie may sign in, before any session is touched.
     *
     * The token's signature and expiry are checked by the JWT reader. Then it
     * must carry an integer uid and exp, as the issuer writes them, and a
     * fingerprint matching the account's current password hash, and the
     * account must exist and be active. A token issued before a password
     * change, for a deactivated account, or with a malformed claim is refused.
     * It must also carry its device credential (rt), the raw value of its
     * token row: a token issued before 2.7.5 has none and is refused once.
     * Whether that row is still live is the caller's check. The factor
     * generation is returned for the caller's factor check.
     *
     * @param mixed                          $token         raw cookie value
     * @param XoopsMemberHandler             $memberHandler loads the claimed account with lookupUser(), or
     *                                                      with getUser() on a handler without it
     * @param \Xmf\Key\StorageInterface|\Xmf\Key\KeyAbstract|null $stored storage of the key to verify with,
     *                                                      or the key itself (as before 2.7.5); null for the site's own
     * @return array{user: XoopsUser, fgen: string, rt: string}|false|null the
     *         account, its token's factor generation and device credential;
     *         false when the cookie is refused and should be removed; null
     *         when no signing key is available or the account cannot be read
     *         right now, so the cookie is kept for a later request
     */
    public static function rememberedUser(mixed $token, object $memberHandler, \Xmf\Key\StorageInterface|\Xmf\Key\KeyAbstract|null $stored = null): array|false|null
    {
        if (!is_string($token) || '' === $token) {
            return false;
        }
        $key = self::rememberKey($stored);
        if (null === $key) {
            return null;
        }
        $claims = self::readRememberClaims($key, $token);
        if (false === $claims
            || !isset($claims->uid, $claims->exp, $claims->pfp)
            || !is_int($claims->uid) || $claims->uid < 1 || !is_int($claims->exp) || !is_string($claims->pfp)
            || false === ($rt = self::rememberCredential($claims))
        ) {
            return false;
        }
        // Absent on tokens issued before the claim existed; when present, a string.
        $fgen = property_exists($claims, 'fgen') ? $claims->fgen : '';
        if (!is_string($fgen)) {
            return false;
        }
        // lookupUser() tells a failed read (null) from a missing account (false);
        // getUser() returns null for both, so only a throw counts as a failed read there.
        $distinguishes = is_callable([$memberHandler, 'lookupUser']);
        try {
            $user = $distinguishes ? $memberHandler->lookupUser($claims->uid) : $memberHandler->getUser($claims->uid);
        } catch (\Throwable) {
            // The account cannot be read right now: the cookie waits for a later request.
            return null;
        }
        if (null === $user && $distinguishes) {
            return null;
        }
        if (!($user instanceof XoopsUser) || (int) $user->getVar('uid') !== $claims->uid || !$user->isActive()
            || !hash_equals(self::rememberFingerprint($user, $key->getSigning()), $claims->pfp)
        ) {
            return false;
        }

        return ['user' => $user, 'fgen' => $fgen, 'rt' => $rt];
    }

    /**
     * The device credential a token's claims carry: the raw value of its row,
     * 43 base64url characters as XoopsTokenHandler::create() generates them.
     *
     * @param object $claims verified claims
     * @return string|false the credential, or false when it is missing or malformed
     */
    private static function rememberCredential(object $claims): string|false
    {
        $rt = $claims->rt ?? null;

        return is_string($rt) && 1 === preg_match('/^[A-Za-z0-9_-]{43}$/D', $rt) ? $rt : false;
    }

    /**
     * Issue a remember-me cookie for an account that has just signed in with its password.
     *
     * One deadline is computed and written three times: into the token row,
     * as the signed token's exp, and as the cookie's expiry, so the three
     * cannot disagree. The token carries the row's raw value (rt); logout
     * and "forget remembered devices" retire the row, and a restore requires
     * it to be live. When the row is stored but the cookie cannot be signed
     * or sent, the row is retired again: an unsent credential must not stay
     * usable.
     *
     * rememberKey() explains a missing key itself with a warning.
     *
     * @param XoopsUser          $user             the account
     * @param string             $factorGeneration its factor row's generation ('' when none)
     * @param XoopsMemberHandler $memberHandler    provides the token store
     * @param \Xmf\Key\StorageInterface|null $storage storage of the key to sign with; null for the site's own
     * @return bool whether the cookie was sent
     */
    public static function issueRememberCookie(XoopsUser $user, string $factorGeneration, object $memberHandler, ?\Xmf\Key\StorageInterface $storage = null): bool
    {
        $name = self::rememberCookieName();
        $tokens = $memberHandler->getTokenHandler();
        if ('' === $name || null === $tokens) {
            return false;
        }
        $key = self::rememberKey($storage);
        if (null === $key) {
            return false;
        }
        $uid = (int) $user->getVar('uid');
        $deadline = time() + self::REMEMBER_LIFETIME;
        try {
            $rt = $tokens->create($uid, XoopsMemberHandler::REMEMBER_SCOPE, null, false, null, $deadline);
        } catch (\Throwable $e) {
            $rt = false;
        }
        if (false === $rt) {
            return false;
        }
        try {
            $claims = [
                'uid'  => $uid,
                'pfp'  => self::rememberFingerprint($user, $key->getSigning()),
                'fgen' => $factorGeneration,
                'rt'   => $rt,
                'exp'  => $deadline,
            ];
            // Offset 0: the library keeps the exp given here instead of computing its own.
            $token = \Xmf\Jwt\TokenFactory::build($key, $claims, 0);
            $sent = is_string($token) && '' !== $token
                && xoops_setcookie($name, $token, $deadline, '/', XOOPS_COOKIE_DOMAIN, XOOPS_PROT === 'https://', true);
        } catch (\Throwable $e) {
            $sent = false;
        }
        if (!$sent) {
            try {
                $tokens->verify($uid, XoopsMemberHandler::REMEMBER_SCOPE, $rt);
            } catch (\Throwable $e) {
                // Best effort: the row expires at the deadline either way.
            }
        }

        return $sent;
    }

    /**
     * Retire the remember-me credential this browser presents.
     *
     * Called before a password sign-in issues a new cookie (or none) and by
     * logout, so the cookie this browser held stops working everywhere, also
     * where a copy of it was taken. Logout retires only the account's own
     * cookie. A sign-in ($anyAccount) also retires another account's: the
     * browser loses that cookie to the new sign-in either way, and whoever
     * presents a cookie signed with the site key could restore that account
     * and log out, which retires it too. Only the one row the cookie names is
     * retired, under the account the signed cookie names, never that
     * account's other devices. An unsigned or expired cookie, one without a
     * credential, or (for logout) one of another account is nothing to
     * retire, and that is no failure. A retired row and a row that was no
     * longer live are both success.
     *
     * Failure means the server could not confirm the retirement: the signing
     * key could not be read (a live row may exist once it returns) or the
     * token store could not be written. The caller still clears the cookie
     * locally and tells the visitor.
     *
     * @param int                            $uid           the account signing in or out (0 for none)
     * @param XoopsMemberHandler             $memberHandler provides the token store
     * @param \Xmf\Key\StorageInterface|null $storage       storage of the key to verify with; null for the site's own
     * @param bool                           $anyAccount    also retire a cookie of another account (a sign-in)
     * @return bool true when nothing presented is left live, false when that is unconfirmed
     */
    public static function retirePresentedRemember(int $uid, object $memberHandler, ?\Xmf\Key\StorageInterface $storage = null, bool $anyAccount = false): bool
    {
        $name = self::rememberCookieName();
        if ('' === $name || $uid < 1) {
            return true;
        }
        $token = \Xmf\Request::getString($name, '', 'COOKIE');
        if ('' === $token) {
            return true;
        }
        $key = self::rememberKey($storage);
        if (null === $key) {
            return false;
        }
        $claims = self::readRememberClaims($key, $token);
        if (false === $claims || false === ($rt = self::rememberCredential($claims))) {
            return true;
        }
        $owner = $claims->uid ?? null;
        if (!is_int($owner) || $owner < 1 || (!$anyAccount && $owner !== $uid)) {
            return true;
        }
        $tokens = $memberHandler->getTokenHandler();
        if (null === $tokens) {
            return false;
        }
        try {
            $tokens->verify($owner, XoopsMemberHandler::REMEMBER_SCOPE, $rt, true);
        } catch (\Throwable $e) {
            return false;
        }

        return true;
    }

    /**
     * Remove the remember-me cookie from the browser.
     *
     * The cookie is issued on path '/' for XOOPS_COOKIE_DOMAIN; both that and
     * the host-only variant are removed, with the Secure flag it was issued
     * with (a browser ignores a deletion of a __Secure- cookie without it).
     * Does nothing when the feature is disabled: setcookie() rejects an empty
     * name.
     *
     * @return void
     */
    public static function clearRememberCookie(): void
    {
        $name = self::rememberCookieName();
        if ('' === $name) {
            return;
        }
        $secure = (XOOPS_PROT === 'https://');
        xoops_setcookie($name, null, time() - 3600, '/', XOOPS_COOKIE_DOMAIN, $secure, true);
        xoops_setcookie($name, null, time() - 3600, '/', '', $secure, true);
    }

    /**
     * Fingerprint of the stored password hash, kept in the server-side session.
     *
     * include/common.php ends a session whose stored fingerprint no longer
     * matches the account, so a password change through any path (recovery,
     * profile, administrator, directory sync) signs out the sessions that were
     * established with the old password. Unkeyed: the value never leaves the
     * server.
     *
     * @param XoopsUser $user the account the session belongs to
     * @return string 64 lowercase hex characters
     */
    public static function sessionFingerprint(XoopsUser $user): string
    {
        return hash('sha256', 'xoops-session-pfp:' . (string) $user->getVar('pass', 'n'));
    }

    /**
     * Re-stamp the current session after its own account's password changed.
     *
     * Keeps the browser that made the change signed in while every other
     * session of the account ends on its next request. Does nothing when the
     * changed account is not the one signed in here.
     *
     * @param XoopsUser $user the account whose password was just saved
     * @return void
     */
    public static function refreshSessionFingerprint(XoopsUser $user): void
    {
        if (isset($_SESSION['xoopsUserId']) && (int) $_SESSION['xoopsUserId'] === (int) $user->getVar('uid')) {
            $_SESSION['xoopsUserPfp'] = self::sessionFingerprint($user);
        }
    }

    /**
     * XoopsUserUtility::sendWelcome
     *
     * @param mixed $user
     *
     * @return bool
     */
    public static function sendWelcome($user)
    {
        global $xoopsConfigUser, $xoopsConfig;

        if (empty($xoopsConfigUser)) {
            /** @var XoopsConfigHandler $config_handler */
            $config_handler  = xoops_getHandler('config');
            $xoopsConfigUser = $config_handler->getConfigsByCat(XOOPS_CONF_USER);
        }
        if (empty($xoopsConfigUser['welcome_type'])) {
            return true;
        }

        if (!empty($user) && !is_object($user)) {
            /** @var XoopsMemberHandler $member_handler */
            $member_handler = xoops_getHandler('member');
            $user           = $member_handler->getUser($user);
        }
        if (!is_object($user)) {
            return false;
        }

        xoops_loadLanguage('user');
        $xoopsMailer = xoops_getMailer();
        if ($xoopsConfigUser['welcome_type'] == 1 || $xoopsConfigUser['welcome_type'] == 3) {
            $xoopsMailer->useMail();
        }
        if ($xoopsConfigUser['welcome_type'] == 2 || $xoopsConfigUser['welcome_type'] == 3) {
            $xoopsMailer->usePM();
        }
        $xoopsMailer->setTemplate('welcome.tpl');
        $xoopsMailer->setSubject(sprintf(_US_WELCOME_SUBJECT, $xoopsConfig['sitename']));
        $xoopsMailer->setToUsers($user);
        if ($xoopsConfigUser['reg_dispdsclmr'] && $xoopsConfigUser['reg_disclaimer']) {
            $xoopsMailer->assign('TERMSOFUSE', $xoopsConfigUser['reg_disclaimer']);
        } else {
            $xoopsMailer->assign('TERMSOFUSE', '');
        }

        return $xoopsMailer->send();
    }

    /**
     * Say why a new password cannot be stored.
     *
     * password_hash() throws on a NUL byte, so every page that stores a
     * password chosen in a form asks here first and reports the answer the way
     * it reports its other errors. Sign-in and directory synchronisation do not
     * call this: they test the NUL byte themselves and take no further rule.
     *
     * @param string $password the password as typed
     * @return string an error message, or an empty string when the password can be stored
     */
    public static function passwordProblem(string $password): string
    {
        if (str_contains($password, "\0")) {
            // A page may not have loaded language/<lang>/user.php, and a translation may predate the constant.
            return defined('_US_PWDBADCHAR') ? _US_PWDBADCHAR : 'The password contains a character that cannot be used.';
        }

        return '';
    }

    /**
     * $uname, $email, $pass = null, $vpass = null
     */
    /**
     * XoopsUserUtility::validate
     *
     * @return bool|string
     */
    public static function validate()
    {
        global $xoopsUser;

        $args     = func_get_args();
        $args_num = func_num_args();

        $user  = null;
        $uname = null;
        $email = null;
        $pass  = null;
        $vpass = null;

        switch ($args_num) {
            case 1:
                $user = $args[0];
                break;
            case 2:
                [$uname, $email] = $args;
                break;
            case 3:
                [$user, $pass, $vpass] = $args;
                break;
            case 4:
                [$uname, $email, $pass, $vpass] = $args;
                break;
            default:
                return false;
        }
        if (is_object($user)) {
            $uname = $user->getVar('uname', 'n');
            $email = $user->getVar('email', 'n');
        }
        /** @var XoopsConfigHandler $config_handler */
        $config_handler  = xoops_getHandler('config');
        $xoopsConfigUser = $config_handler->getConfigsByCat(XOOPS_CONF_USER);

        xoops_loadLanguage('user');
        $myts = \MyTextSanitizer::getInstance();

        $xoopsUser_isAdmin = is_object($xoopsUser) && $xoopsUser->isAdmin();
        $stop              = '';
        // Invalid email address
        if (!checkEmail($email)) {
            $stop .= _US_INVALIDMAIL . '<br>';
        }
        if (strrpos($email, ' ') > 0) {
            $stop .= _US_EMAILNOSPACES . '<br>';
        }
        // Check forbidden email address if current operator is not an administrator
        if (!$xoopsUser_isAdmin) {
            foreach ($xoopsConfigUser['bad_emails'] as $be) {
                if (!empty($be) && preg_match('/' . $be . '/i', $email)) {
                    $stop .= _US_INVALIDMAIL . '<br>';
                    break;
                }
            }
        }
        $uname = xoops_trim($uname);
        switch ($xoopsConfigUser['uname_test_level']) {
            case 0:
                // strict
                $restriction = '/[^a-zA-Z0-9\_\-]/';
                break;
            case 1:
                // medium
                $restriction = '/[^a-zA-Z0-9\_\-\<\>\,\.\$\%\#\@\!\\\'\']/';
                break;
            case 2:
                // loose
                $restriction = '/[\000-\040]/';
                break;
        }
        if (empty($uname) || preg_match($restriction, $uname)) {
            $stop .= _US_INVALIDNICKNAME . '<br>';
        }
        // Check uname settings if current operator is not an administrator
        if (!$xoopsUser_isAdmin) {
            if (strlen($uname) > $xoopsConfigUser['maxuname']) {
                $stop .= sprintf(_US_NICKNAMETOOLONG, $xoopsConfigUser['maxuname']) . '<br>';
            }
            if (strlen($uname) < $xoopsConfigUser['minuname']) {
                $stop .= sprintf(_US_NICKNAMETOOSHORT, $xoopsConfigUser['minuname']) . '<br>';
            }
            foreach ($xoopsConfigUser['bad_unames'] as $bu) {
                if (!empty($bu) && preg_match('/' . $bu . '/i', $uname)) {
                    $stop .= _US_NAMERESERVED . '<br>';
                    break;
                }
            }
            /**
             * if (strrpos($uname, ' ') > 0) {
             * $stop .= _US_NICKNAMENOSPACES . '<br>';
             * }
             */
        }
        /** @var XoopsMySQLDatabase $xoopsDB */
        $xoopsDB = XoopsDatabaseFactory::getDatabaseConnection();
        // Check if uname/email already exists if the user is a new one
        $uid    = is_object($user) ? $user->getVar('uid') : 0;
        $sql    = 'SELECT COUNT(*) FROM `' . $xoopsDB->prefix('users') . '` WHERE `uname` = ' . $xoopsDB->quote($uname) . (($uid > 0) ? " AND `uid` <> {$uid}" : '');
        $result = $xoopsDB->query($sql);
        if (!$xoopsDB->isResultSet($result)) {
            throw new \RuntimeException(
                \sprintf(_DB_QUERY_ERROR, $sql) . $xoopsDB->error(),
                E_USER_ERROR,
            );
        }
        [$count] = ($xoopsDB->fetchRow($result) ?: null);
        if ((int) $count > 0) {
            $stop .= _US_NICKNAMETAKEN . '<br>';
        }
        $sql    = 'SELECT COUNT(*) FROM `' . $xoopsDB->prefix('users') . '` WHERE `email` = ' . $xoopsDB->quote($email) . (($uid > 0) ? " AND `uid` <> {$uid}" : '');
        $result = $xoopsDB->query($sql);
        if (!$xoopsDB->isResultSet($result)) {
            throw new \RuntimeException(
                \sprintf(_DB_QUERY_ERROR, $sql) . $xoopsDB->error(),
                E_USER_ERROR,
            );
        }
        [$count] = ($xoopsDB->fetchRow($result) ?: null);
        if ((int) $count > 0) {
            $stop .= _US_EMAILTAKEN . '<br>';
        }
        // If password is not set, skip password validation
        if ($pass === null && $vpass === null) {
            return $stop;
        }

        if (!isset($pass) || $pass == '' || !isset($vpass) || $vpass == '') {
            $stop .= _US_ENTERPWD . '<br>';
        }
        if (isset($pass) && ($pass !== $vpass)) {
            $stop .= _US_PASSNOTSAME . '<br>';
        } elseif (($pass != '') && (strlen($pass) < $xoopsConfigUser['minpass'])) {
            $stop .= sprintf(_US_PWDTOOSHORT, $xoopsConfigUser['minpass']) . '<br>';
        } elseif ($pass !== '' && $pass !== null && $uname !== null && mb_strtolower($pass, 'UTF-8') === mb_strtolower($uname, 'UTF-8')) {
            $stop .= _US_PWDEQUALSUNAME . '<br>';
        }
        if (is_string($pass) && '' !== ($problem = self::passwordProblem($pass))) {
            $stop .= $problem . '<br>';
        }

        return $stop;
    }

    /**
     * Get client IP
     *
     * Adapted from PMA_getIp() [phpmyadmin project]
     *
     * @param  bool $asString requiring integer or dotted string
     * @return mixed string or integer value for the IP
     */
    public static function getIP($asString = false)
    {
        // Gets the proxy ip sent by the user
        $proxy_ip = '';
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $proxy_ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED'])) {
            $proxy_ip = $_SERVER['HTTP_X_FORWARDED'];
        } elseif (!empty($_SERVER['HTTP_FORWARDED_FOR'])) {
            $proxy_ip = $_SERVER['HTTP_FORWARDED_FOR'];
        } elseif (!empty($_SERVER['HTTP_FORWARDED'])) {
            $proxy_ip = $_SERVER['HTTP_FORWARDED'];
        } elseif (!empty($_SERVER['HTTP_VIA'])) {
            $proxy_ip = $_SERVER['HTTP_VIA'];
        } elseif (!empty($_SERVER['HTTP_X_COMING_FROM'])) {
            $proxy_ip = $_SERVER['HTTP_X_COMING_FROM'];
        } elseif (!empty($_SERVER['HTTP_COMING_FROM'])) {
            $proxy_ip = $_SERVER['HTTP_COMING_FROM'];
        }
        if (!empty($proxy_ip)) {
            $ip = new \Xmf\IPAddress($proxy_ip);
            if (false === $ip->asReadable()) {
                $ip = \Xmf\IPAddress::fromRequest();
            }
        } else {
            $ip = \Xmf\IPAddress::fromRequest();
        }

        // this really should return $ip->asBinary() instead of ip2long, but for IPv6, this will
        // return false when the ip2long() fails. Callers are not expecting binary strings.
        $the_IP = $asString ? $ip->asReadable() : ip2long($ip->asReadable());

        return $the_IP;
    }

    /**
     * XoopsUserUtility::getUnameFromIds()
     *
     * @param  mixed $uid
     * @param  mixed $usereal
     * @param  mixed $linked
     * @return array
     */
    public static function getUnameFromIds($uid, $usereal = false, $linked = false)
    {
        if (!is_array($uid)) {
            $uid = [$uid];
        }
        $userid = array_map('intval', array_filter($uid));

        $myts  = \MyTextSanitizer::getInstance();
        $users = [];
        if (count($userid) > 0) {
            /** @var XoopsMySQLDatabase $xoopsDB */
            $xoopsDB = XoopsDatabaseFactory::getDatabaseConnection();
            $sql     = 'SELECT uid, uname, name FROM ' . $xoopsDB->prefix('users') . ' WHERE level > 0 AND uid IN(' . implode(',', array_unique($userid)) . ')';
            $result = $xoopsDB->query($sql);
            if (!$xoopsDB->isResultSet($result)) {
                return $users;
            }

            while (false !== ($row = $xoopsDB->fetchArray($result))) {
                $uid = $row['uid'];
                if ($usereal && $row['name']) {
                    $users[$uid] = $myts->htmlSpecialChars($row['name']);
                } else {
                    $users[$uid] = $myts->htmlSpecialChars($row['uname']);
                }
                if ($linked) {
                    $users[$uid] = '<a href="' . XOOPS_URL . '/userinfo.php?uid=' . $uid . '" title="' . $users[$uid] . '">' . $users[$uid] . '</a>';
                }
            }
        }
        if (in_array(0, $users, true)) {
            $users[0] = $myts->htmlSpecialChars($GLOBALS['xoopsConfig']['anonymous']);
        }

        return $users;
    }

    /**
     * XoopsUserUtility::getUnameFromId()
     *
     * @param  mixed $userid
     * @param  mixed $usereal
     * @param  mixed $linked
     * @return string
     */
    public static function getUnameFromId($userid, $usereal = false, $linked = false)
    {
        $myts     = \MyTextSanitizer::getInstance();
        $userid   = (int) $userid;
        $username = '';
        if ($userid > 0) {
            /** @var XoopsMemberHandler $member_handler */
            $member_handler = xoops_getHandler('member');
            $user           = $member_handler->getUser($userid);
            if (is_object($user)) {
                if ($usereal && $user->getVar('name')) {
                    $username = $user->getVar('name');
                } else {
                    $username = $user->getVar('uname');
                }
                if (!empty($linked)) {
                    $username = '<a href="' . XOOPS_URL . '/userinfo.php?uid=' . $userid . '" title="' . $username . '">' . $username . '</a>';
                }
            }
        }
        if (empty($username)) {
            $username = $myts->htmlSpecialChars($GLOBALS['xoopsConfig']['anonymous']);
        }

        return $username;
    }
}
