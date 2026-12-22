<?php
/**
 * XOOPS generic scoped token handler
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @since     2.7.0
 */

declare(strict_types=1);

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/**
 * Generic scoped token handler for XOOPS.
 *
 * Provides create/verify/revoke/purge for any token-based flow:
 * password reset, account activation, email verification, etc.
 *
 * Recommended scopes: 'lostpass', 'activation', 'emailchange'.
 *
 * Requires PHP 8.2+ (readonly properties, union return types).
 *
 * @author    XOOPS Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class XoopsTokenHandler
{
    /** @var int Minimum TTL floor in seconds */
    private const MIN_TTL = 60;

    /** @var int Most users one statement of revokeByScopeForUids() revokes */
    public const REVOKE_BATCH = 500;

    /**
     * expires_at written for a token that never expires (a null ttl).
     *
     * The largest value the unsigned int column holds, so verify()'s
     * `expires_at > now` test passes for the life of the site and
     * purgeExpired() never sees it as expired. A ttl of 0 is not "never":
     * it is floored to MIN_TTL like any other short ttl, so the default-0
     * rows of older tables keep failing verification.
     *
     * @var int
     */
    private const NO_EXPIRY = 4294967295;

    private readonly \XoopsMySQLDatabase $db;

    /**
     * @param \XoopsMySQLDatabase $db Database connection
     *
     * @return void
     */
    public function __construct(\XoopsMySQLDatabase $db)
    {
        $this->db = $db;
    }

    /**
     * Create a token for a user+scope. Returns the raw token (for email).
     *
     * By default, revokes any previous unused tokens for the same user+scope
     * before inserting, so only the latest link is valid (OWASP recommendation).
     *
     * A caller may supply the raw token instead of having one generated, for
     * tokens the caller shows or formats itself (recovery codes). It is hashed
     * exactly as given: any canonicalisation belongs to the caller, because
     * the generated tokens of other scopes are case-sensitive.
     *
     * @param int         $uid            User ID
     * @param string      $scope          Token scope (e.g. 'lostpass', 'activation')
     * @param int|null    $ttl            Time-to-live in seconds (minimum 60), or null for a token that never expires
     * @param bool        $revokePrevious Revoke unused tokens for same scope first
     * @param string|null $rawToken       Caller-supplied raw token, or null to generate one
     * @param int|null    $expiresAt      Unix time the token expires, in place of $ttl, for a caller
     *                                    that writes the same deadline elsewhere (a cookie, a signed claim)
     *
     * @return string|false Raw token string, or false on DB failure, an empty caller token, an
     *                      $expiresAt that is not in the future or not storable, or a failed revoke
     */
    public function create(
        int $uid,
        string $scope,
        ?int $ttl = 3600,
        bool $revokePrevious = true,
        ?string $rawToken = null,
        ?int $expiresAt = null
    ): string|false
    {
        $now = time();
        if (null !== $expiresAt && ($expiresAt <= $now || $expiresAt > self::NO_EXPIRY)) {
            trigger_error(
                basename(__FILE__) . ': create() requires an expiry in the future',
                E_USER_WARNING
            );
            return false;
        }
        if ($uid <= 0 || trim($scope) === '') {
            trigger_error(
                basename(__FILE__) . ': create() requires uid > 0 and non-empty scope',
                E_USER_WARNING
            );
            return false;
        }
        if ('' === $rawToken) {
            trigger_error(
                basename(__FILE__) . ': create() refuses an empty caller-supplied token',
                E_USER_WARNING
            );
            return false;
        }

        // A revoke that did not run leaves the previous token valid beside
        // the new one, so the new one is not issued.
        if ($revokePrevious && !$this->revokeByScope($uid, $scope)) {
            return false;
        }

        if (null === $rawToken) {
            try {
                $bytes = random_bytes(32);
            } catch (\Throwable $e) {
                trigger_error(
                    sprintf('%s::create() failed to generate secure random token: %s', __CLASS__, $e->getMessage()),
                    E_USER_WARNING
                );
                return false;
            }
            $rawToken = rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
        }
        $hash      = hash('sha256', $rawToken);
        // A ttl past the column's range means "never" as well; without the
        // clamp strict MySQL would refuse the row after the revoke ran.
        $expiresAt ??= null === $ttl ? self::NO_EXPIRY : (int) min(self::NO_EXPIRY, $now + max(self::MIN_TTL, $ttl));

        $table = $this->db->prefix('tokens');
        $sql   = sprintf(
            'INSERT INTO `%s` (`uid`, `scope`, `hash`, `issued_at`, `expires_at`, `used_at`)'
            . ' VALUES (%d, %s, %s, %d, %d, 0)',
            $table,
            $uid,
            $this->db->quote($scope),
            $this->db->quote($hash),
            $now,
            $expiresAt
        );

        return $this->db->exec($sql) ? $rawToken : false;
    }

    /**
     * Atomically verify and consume a token. Single DB round-trip, no race condition.
     *
     * Uses UPDATE with WHERE conditions instead of SELECT-then-UPDATE to prevent
     * TOCTOU (time-of-check-to-time-of-use) double-consumption under concurrency.
     *
     * @param int    $uid      User ID
     * @param string $scope    Token scope
     * @param string $rawToken Raw token from the URL/form
     * @param bool   $strict   Throw on a failed storage write instead of returning false
     *
     * @return bool true if the token was valid and has now been consumed
     * @throws \RuntimeException when strict verification cannot write
     */
    public function verify(int $uid, string $scope, string $rawToken, bool $strict = false): bool
    {
        $hash  = hash('sha256', $rawToken);
        $table = $this->db->prefix('tokens');
        $now   = time();

        $result = $this->db->exec(sprintf(
            'UPDATE `%s` SET `used_at` = %d'
            . ' WHERE `uid` = %d AND `scope` = %s AND `hash` = %s'
            . ' AND `used_at` = 0 AND `expires_at` > %d',
            $table,
            $now,
            $uid,
            $this->db->quote($scope),
            $this->db->quote($hash),
            $now
        ));

        if (!$result && $strict) {
            throw new \RuntimeException('Token consumption failed');
        }

        return $result && $this->db->getAffectedRows() === 1;
    }

    /**
     * Whether a token is live, without consuming it.
     *
     * For a credential presented many times, such as a remembered device's
     * token: verify() would use it up on the first presentation. A storage
     * failure is reported apart from a token that is not live, so a caller can
     * keep the credential for a later request instead of discarding it.
     *
     * @param int    $uid      User ID
     * @param string $scope    Token scope
     * @param string $rawToken Raw token as presented
     *
     * @return bool|null true when an unused, unexpired row matches; false when
     *                   none does; null when the store could not be read
     */
    public function isLive(int $uid, string $scope, string $rawToken): ?bool
    {
        try {
            $result = $this->db->query(sprintf(
                'SELECT 1 AS `live` FROM `%s`'
                . ' WHERE `uid` = %d AND `scope` = %s AND `hash` = %s'
                . ' AND `used_at` = 0 AND `expires_at` > %d LIMIT 1',
                $this->db->prefix('tokens'),
                $uid,
                $this->db->quote($scope),
                $this->db->quote(hash('sha256', $rawToken)),
                time()
            ));
            if (!$this->db->isResultSet($result) || !($result instanceof \mysqli_result)) {
                return null;
            }

            return is_array($this->db->fetchArray($result));
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Revoke all unused tokens for a user+scope.
     *
     * @param int    $uid   User ID
     * @param string $scope Token scope
     *
     * @return bool true when the statement ran (whether or not a row matched), false on DB failure
     */
    public function revokeByScope(int $uid, string $scope): bool
    {
        $table = $this->db->prefix('tokens');
        $now   = time();

        return (bool) $this->db->exec(sprintf(
            'UPDATE `%s` SET `used_at` = %d'
            . ' WHERE `uid` = %d AND `scope` = %s AND `used_at` = 0',
            $table,
            $now,
            $uid,
            $this->db->quote($scope)
        ));
    }

    /**
     * Revoke all unused tokens of one scope for many users, one statement per batch of users.
     *
     * For changes that touch many accounts at once, such as a bulk change of level. Each
     * batch is tried even when an earlier one failed; a batch that fails, or throws as
     * mysqli strict mode does, reports every user in it, since which of its rows were
     * revoked is unknown. Users below 1 are skipped; each user is taken once.
     *
     * @param array<int|string> $uids  User IDs
     * @param string            $scope Token scope
     *
     * @return int[] the users of the batches that failed, empty when every batch ran
     */
    public function revokeByScopeForUids(array $uids, string $scope): array
    {
        $uids   = array_values(array_unique(array_filter(array_map('intval', $uids), static fn (int $uid): bool => $uid > 0)));
        $table  = $this->db->prefix('tokens');
        $now    = time();
        $failed = [];
        foreach (array_chunk($uids, self::REVOKE_BATCH) as $batch) {
            try {
                $revoked = (bool) $this->db->exec(sprintf(
                    'UPDATE `%s` SET `used_at` = %d'
                    . ' WHERE `scope` = %s AND `used_at` = 0 AND `uid` IN (%s)',
                    $table,
                    $now,
                    $this->db->quote($scope),
                    implode(', ', $batch)
                ));
            } catch (\Throwable $e) {
                $revoked = false;
            }
            if (!$revoked) {
                array_push($failed, ...$batch);
            }
        }

        return $failed;
    }

    /**
     * Delete every token of a user, in every scope.
     *
     * For account deletion: an account that is gone must not leave usable
     * tokens behind.
     *
     * @param int $uid User ID
     *
     * @return bool true when the statement ran, false on DB failure or an invalid uid
     * @throws \mysqli_sql_exception If a MySQLi error occurs and MySQLi is configured to throw exceptions.
     */
    public function deleteByUid(int $uid): bool
    {
        if ($uid <= 0) {
            trigger_error(
                basename(__FILE__) . ': deleteByUid() requires uid > 0',
                E_USER_WARNING
            );
            return false;
        }
        $table = $this->db->prefix('tokens');

        return (bool) $this->db->exec(sprintf('DELETE FROM `%s` WHERE `uid` = %d', $table, $uid));
    }

    /**
     * Count tokens issued for a user+scope within a recent time window.
     *
     * Use for cooldown checks: "already requested in the last N minutes".
     *
     * @param int    $uid    User ID
     * @param string $scope  Token scope
     * @param int    $window Lookback window in seconds
     *
     * @return int Number of tokens issued in the window, or 0 on failure
     */
    public function countRecent(int $uid, string $scope, int $window): int
    {
        $table = $this->db->prefix('tokens');
        $since = time() - max(0, $window);

        $result = $this->db->query(sprintf(
            'SELECT COUNT(*) AS `cnt` FROM `%s`'
            . ' WHERE `uid` = %d AND `scope` = %s AND `issued_at` > %d',
            $table,
            $uid,
            $this->db->quote($scope),
            $since
        ));

        if (!$this->db->isResultSet($result) || !($result instanceof \mysqli_result)) {
            return 0;
        }

        $row = $this->db->fetchArray($result);

        return is_array($row) && isset($row['cnt']) ? (int)$row['cnt'] : 0;
    }

    /**
     * Delete tokens old enough to be past the retention window,
     * where they are either expired or already consumed.
     *
     * @param int $maxAge Retention window in seconds (default 7 days)
     *
     * @return void
     */
    public function purgeExpired(int $maxAge = 604800): void
    {
        $table  = $this->db->prefix('tokens');
        $now    = time();
        $cutoff = $now - max(0, $maxAge);

        $this->db->exec(sprintf(
            'DELETE FROM `%s`'
            . ' WHERE `issued_at` < %d'
            . ' AND (`expires_at` < %d OR `used_at` > 0)',
            $table,
            $cutoff,
            $now
        ));
    }

    /**
     * Delete at most $limit rows of one scope issued more than $olderThan seconds ago.
     *
     * Bounded, so it can run from a periodic path such as session garbage
     * collection without a long lock, and limited to one scope, so a scope
     * whose rows never expire (recovery codes) is never deleted. The age is
     * counted from issue, which the issued_at index serves; old rows of other
     * scopes in that range are still read, only not deleted. A caller passes
     * at least the scope's lifetime, so every row it deletes has expired.
     *
     * @param string $scope     Token scope
     * @param int    $olderThan Age in seconds, counted from issue
     * @param int    $limit     Most rows deleted by one call
     *
     * @return bool true when the statement ran, false on a refused argument or DB failure
     */
    public function purgeScope(string $scope, int $olderThan, int $limit = 500): bool
    {
        if ('' === trim($scope) || $olderThan < 0 || $limit < 1) {
            return false;
        }

        try {
            return (bool) $this->db->exec(sprintf(
                'DELETE FROM `%s` WHERE `issued_at` < %d AND `scope` = %s LIMIT %d',
                $this->db->prefix('tokens'),
                time() - $olderThan,
                $this->db->quote($scope),
                $limit
            ));
        } catch (\Throwable $e) {
            // mysqli strict mode reports a failed statement by throwing
            return false;
        }
    }
}
