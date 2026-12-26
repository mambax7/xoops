<?php
/**
 * XOOPS sign-in time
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
 * @package         core
 * @since           2.8.0
 */

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/**
 * The session of an account: signed in, locked, or gone.
 *
 * Members stay signed in for the time of all sessions after their last
 * request, administrators for the time of the preference admin_session_expire.
 * Then the session is locked: it has no account and no rights any more, but it
 * still knows whose it was. The password alone unlocks it
 * (include/unlocksession.php), and a form that was open can still be saved.
 * A locked session ends after a day, that of an administrator after three.
 *
 * All methods work on an array with the contents of the session, so they have
 * no side effects. include/common.php calls them on every request.
 *
 * @category  Core
 * @package   XOOPS
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class XoopsSessionLock
{
    /** Minutes when the preference is missing, for example before the upgrade ran. */
    public const DEFAULT_MINUTES = 240;

    public const MIN_MINUTES = 60;

    /** Seconds that a locked session waits for the password: a day, or longer than a weekend. */
    public const KEEP_MEMBER = 86400;

    public const KEEP_ADMIN = 259200;

    /** Wrong passwords until the locked session ends. */
    public const MAX_ATTEMPTS = 5;

    /** Seconds between two notes of the last request, and between two checks of the rights. */
    private const NOTE_AFTER = 60;

    private const CHECK_AFTER = 300;

    private const STATE = 'xoopsSignInTime';

    private const LOCKED = 'xoopsLockedSession';

    /**
     * How long accounts stay signed in after their last request.
     *
     * @param array<string, mixed> $config the general preferences
     * @param int                  $usual  seconds of all sessions
     *
     * @return array{member: int, admin: int} seconds
     */
    public static function times(array $config, int $usual): array
    {
        $minutes = (int) ($config['admin_session_expire'] ?? 0);

        return ['member' => max(60, $usual), 'admin' => 60 * ($minutes > 0 ? max(self::MIN_MINUTES, $minutes) : self::DEFAULT_MINUTES)];
    }

    /**
     * The time of the account of this session.
     *
     * @param array<string, mixed>           $session contents of the session
     * @param array{member: int, admin: int} $times   see times()
     *
     * @return int seconds
     */
    public static function lifetime(array $session, array $times): int
    {
        return $times[self::isAdministrator($session) ? 'admin' : 'member'];
    }

    /**
     * Lock the session of an account whose time is over; end a lock that waited too long.
     *
     * @param array<string, mixed>           $session contents of the session
     * @param int                            $now
     * @param array{member: int, admin: int} $times   see times()
     *
     * @return array<string, mixed> the new contents
     */
    public static function expire(array $session, int $now, array $times): array
    {
        if (isset($session[self::LOCKED]) && null === self::locked($session, $now)) {
            unset($session[self::LOCKED]);
        }
        $state = $session[self::STATE] ?? null;
        if (empty($session['xoopsUserId']) || !is_array($state) || !isset($state['admin'], $state['seen'])) {
            return $session;
        }
        $seen     = (int) $state['seen'];
        $lifetime = self::lifetime($session, $times);
        // The note can be up to NOTE_AFTER older than the last request: never lock too early.
        if ($now - $seen <= $lifetime + self::NOTE_AFTER) {
            return $session;
        }
        $until = $seen + $lifetime + (self::isAdministrator($session) ? self::KEEP_ADMIN : self::KEEP_MEMBER);
        if ($until <= $now) {
            return [];
        }
        unset($session[self::LOCKED]);

        // Nothing of the account stays where a page could read it.
        return [self::LOCKED => ['uid' => (int) $session['xoopsUserId'], 'until' => $until, 'attempts' => 0, 'session' => $session]];
    }

    /**
     * @param array<string, mixed> $session contents of the session
     * @param int                  $now
     *
     * @return array{uid: int, until: int, attempts: int, session: array<string, mixed>}|null the locked session, if there is one
     */
    public static function locked(array $session, int $now): ?array
    {
        $locked = $session[self::LOCKED] ?? null;

        return is_array($locked)
            && is_int($locked['uid'] ?? null) && $locked['uid'] > 0
            && is_int($locked['until'] ?? null) && $locked['until'] > $now
            && is_int($locked['attempts'] ?? null) && $locked['attempts'] < self::MAX_ATTEMPTS
            && is_array($locked['session'] ?? null)
            ? $locked : null;
    }

    /**
     * Count a wrong password.
     *
     * @param array<string, mixed> $session contents of the session
     *
     * @return array<string, mixed> the new contents, without the lock after MAX_ATTEMPTS
     */
    public static function refuse(array $session): array
    {
        if (isset($session[self::LOCKED]) && ++$session[self::LOCKED]['attempts'] >= self::MAX_ATTEMPTS) {
            unset($session[self::LOCKED]);
        }

        return $session;
    }

    /**
     * The contents of a locked session after the right password.
     *
     * @param array{session: array<string, mixed>} $locked see locked()
     * @param int                                  $now
     *
     * @return array<string, mixed>
     */
    public static function unlock(array $locked, int $now): array
    {
        $session                       = $locked['session'];
        $session[self::STATE]['seen'] = $now;

        return $session;
    }

    /**
     * Give the tokens of open forms to a session that a remember-me cookie opened again.
     *
     * @param array<string, mixed>                           $session the new session
     * @param array{uid: int, session: array<string, mixed>} $locked  see locked()
     *
     * @return array<string, mixed>
     */
    public static function keepTokens(array $session, array $locked): array
    {
        if ((int) ($session['xoopsUserId'] ?? 0) !== $locked['uid']) {
            return $session;
        }

        return $session + array_filter($locked['session'], static fn(mixed $value, int|string $key): bool => is_array($value) && str_ends_with((string) $key, '_SESSION'), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Whether a form that was sent has a token of this session.
     *
     * @param array{session: array<string, mixed>} $locked see locked()
     * @param array<array-key, mixed>              $post   the fields that were sent
     *
     * @return bool
     */
    public static function ownsForm(array $locked, array $post): bool
    {
        foreach ($post as $field => $token) {
            if (!is_string($token) || '' === $token || !str_ends_with((string) $field, '_REQUEST')) {
                continue;
            }
            $known = $locked['session'][substr((string) $field, 0, -strlen('_REQUEST')) . '_SESSION'] ?? [];
            foreach (is_array($known) ? $known : [] as $entry) {
                if (is_array($entry) && is_string($entry['token'] ?? null) && hash_equals($entry['token'], $token)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Note the request of a signed-in account.
     *
     * @param array<string, mixed>        $session  contents of the session
     * @param int                         $now
     * @param list<int|string>            $groups   groups of the account
     * @param callable(list<int|string>): bool $hasRights whether one of the groups may administer something
     *
     * @return array<string, mixed> the new contents
     */
    public static function note(array $session, int $now, array $groups, callable $hasRights): array
    {
        $state = is_array($session[self::STATE] ?? null) ? $session[self::STATE] : [];
        $key   = implode(',', $groups);
        if (($state['groups'] ?? null) !== $key || $now - (int) ($state['checked'] ?? 0) > self::CHECK_AFTER) {
            $state = ['admin' => $hasRights($groups), 'groups' => $key, 'checked' => $now, 'seen' => (int) ($state['seen'] ?? 0)];
        }
        // Not on every request, so that the session is not written each time.
        if ($now - (int) $state['seen'] >= self::NOTE_AFTER) {
            $state['seen'] = $now;
        }
        $session[self::STATE] = $state;

        return $session;
    }

    /**
     * Whether the signed-in account of this session has the time of administrators.
     *
     * @param array<string, mixed> $session contents of the session
     *
     * @return bool
     */
    public static function isAdministrator(array $session): bool
    {
        return !empty($session['xoopsUserId']) && true === ($session[self::STATE]['admin'] ?? null);
    }

    /**
     * How long the session store has to keep this session.
     *
     * @param array<string, mixed>           $session contents of the session
     * @param int                            $now
     * @param array{member: int, admin: int} $times   see times()
     *
     * @return int seconds from now, 0 for the time of all other sessions
     */
    public static function keepFor(array $session, int $now, array $times): int
    {
        $locked = self::locked($session, $now);
        if (null !== $locked) {
            return $locked['until'] - $now;
        }

        if (empty($session['xoopsUserId']) || !isset($session[self::STATE])) {
            return 0;
        }

        return self::lifetime($session, $times) + (self::isAdministrator($session) ? self::KEEP_ADMIN : self::KEEP_MEMBER);
    }
}
