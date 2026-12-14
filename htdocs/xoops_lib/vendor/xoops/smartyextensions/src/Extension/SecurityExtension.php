<?php

declare(strict_types=1);

namespace Xoops\SmartyExtensions\Extension;

use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\SmartyExtensions\AbstractExtension;

/**
 * Security-related Smarty functions, modifiers, and block handlers.
 *
 * Provides CSRF token generation/validation, permission checks,
 * string/URL/filename sanitization, email masking, text obfuscation, and hashing.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 */
final class SecurityExtension extends AbstractExtension
{
    public function __construct(
        private readonly ?\XoopsSecurity $security = null,
        private readonly ?\XoopsGroupPermHandler $grouppermHandler = null,
    ) {
    }

    /** @return array<string, callable> */
    public function getFunctions(): array
    {
        return [
            'generate_csrf_token' => $this->generateCsrfToken(...),
            'validate_csrf_token' => $this->validateCsrfToken(...),
            'has_user_permission' => $this->hasUserPermission(...),
            'is_user_logged_in' => $this->isUserLoggedIn(...),
            'user_has_role' => $this->userHasRole(...),
        ];
    }

    /** @return array<string, callable> */
    public function getModifiers(): array
    {
        return [
            'sanitize_string' => $this->sanitizeString(...),
            'sanitize_url' => $this->sanitizeUrl(...),
            'sanitize_filename' => $this->sanitizeFilename(...),
            'sanitize_string_for_xml' => $this->sanitizeStringForXml(...),
            'mask_email' => $this->maskEmail(...),
            'obfuscate_text' => $this->obfuscateText(...),
            'hash_string' => $this->hashString(...),
        ];
    }

    /** @return array<string, callable> */
    public function getBlockHandlers(): array
    {
        return [
            'xo_permission' => $this->xoPermission(...),
        ];
    }

    // ──────────────────────────────────────────────
    // Functions
    // ──────────────────────────────────────────────

    /**
     * Generate a CSRF token using the XOOPS security system.
     */
    public function generateCsrfToken(array $params, object $template): string
    {
        $name = $params['name'] ?? 'XOOPS_TOKEN';
        $html = $this->security !== null && \is_string($name) && self::isValidTokenName($name)
            ? $this->security->getTokenHTML($name)
            : '';

        if (!empty($params['assign'])) {
            $template->assign($params['assign'], $html);
            return '';
        }

        return $html;
    }

    /**
     * Validate a CSRF token using the XOOPS security system.
     */
    public function validateCsrfToken(array $params, object $template): string
    {
        if ($this->security === null) {
            return '';
        }
        $name = $params['name'] ?? 'XOOPS_TOKEN';
        $result = \is_string($name) && self::isValidTokenName($name) && $this->security->check(true, false, $name);

        if (!empty($params['assign'])) {
            $template->assign($params['assign'], $result);
            return '';
        }

        return $result ? '1' : '';
    }

    /**
     * Check if the current user has a specific permission.
     *
     * Uses the injected XoopsGroupPermHandler to check group permissions
     * via the XOOPS permission API, falling back to admin check only.
     */
    public function hasUserPermission(array $params, object $template): string
    {
        global $xoopsUser;

        $permission = $params['permission'] ?? '';
        $moduleId = (int) ($params['module_id'] ?? 1);
        $itemId = (int) ($params['item_id'] ?? 0);
        $result = false;

        if ($xoopsUser instanceof \XoopsUser && $permission !== '') {
            if ($xoopsUser->isAdmin($moduleId)) {
                $result = true;
            } elseif ($this->grouppermHandler !== null) {
                $groups = $xoopsUser->getGroups();
                $result = $this->grouppermHandler->checkRight($permission, $itemId, $groups, $moduleId);
            }
        }

        if (!empty($params['assign'])) {
            $template->assign($params['assign'], $result);
            return '';
        }

        return $result ? '1' : '';
    }

    /**
     * Check if a XOOPS user is currently logged in.
     */
    public function isUserLoggedIn(array $params, object $template): string
    {
        global $xoopsUser;

        $result = isset($xoopsUser) && $xoopsUser instanceof \XoopsUser;

        if (!empty($params['assign'])) {
            $template->assign($params['assign'], $result);
            return '';
        }

        return $result ? '1' : '';
    }

    /**
     * Check if the current user belongs to a specific group (by group ID).
     */
    public function userHasRole(array $params, object $template): string
    {
        global $xoopsUser;

        $role = $params['role'] ?? '';
        $result = false;

        if ($xoopsUser instanceof \XoopsUser && $role !== '') {
            $groups = $xoopsUser->getGroups();
            $result = \in_array($role, $groups, false);
        }

        if (!empty($params['assign'])) {
            $template->assign($params['assign'], $result);
            return '';
        }

        return $result ? '1' : '';
    }

    // ──────────────────────────────────────────────
    // Modifiers
    // ──────────────────────────────────────────────

    /**
     * Escape a string for safe HTML output (XSS protection).
     */
    public function sanitizeString(string $string): string
    {
        return HtmlBuilder::escape($string);
    }

    /**
     * Sanitize a URL, removing illegal characters and blocking unsafe schemes.
     *
     * Decodes HTML entities once before checking the scheme so that entity-encoded
     * bypass attempts like "javascript&#58;alert(1)" are correctly blocked, then
     * HTML-escapes the result for direct use in an attribute: href="<{$url|sanitize_url}>".
     * The browser decodes the attribute exactly once, back to the validated value,
     * so leftover entities (javascript&amp;#58;) and quotes cannot change it.
     */
    public function sanitizeUrl(string $url): string
    {
        $decoded = \html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (!\mb_check_encoding($decoded, 'UTF-8') || \preg_match('/[\x00-\x1f\x7f]/', $decoded)) {
            return '';
        }
        return self::isSafeUrl($decoded) ? HtmlBuilder::escape($decoded) : '';
    }

    /**
     * Remove unsafe characters from a filename.
     *
     * - Strips directory components via basename() first (eliminates traversal)
     * - Removes all characters outside the safe allowlist
     * - Trims leading dots to prevent hidden-file names (.htaccess, etc.)
     */
    public function sanitizeFilename(string $filename): string
    {
        // Strip any directory component before character filtering
        $filename = \basename($filename);

        // Keep only safe characters
        $filename = (string) \preg_replace('/[^A-Za-z0-9\-_.]/', '', $filename);

        // Trim leading dots (prevents .htaccess-style hidden files from surviving)
        return \ltrim($filename, '.');
    }

    /**
     * Escape a string for safe inclusion in XML content.
     */
    public function sanitizeStringForXml(string $string): string
    {
        return \htmlspecialchars($string, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Partially hide an email address for privacy.
     */
    public function maskEmail(string $email): string
    {
        $parts = \explode('@', $email, 2);
        if (\count($parts) !== 2) {
            return HtmlBuilder::escape($email);
        }

        $local = $parts[0];
        $domain = $parts[1];

        // Count characters, not bytes: a cut multibyte character makes htmlspecialchars() return ''
        $length = \mb_strlen($local, 'UTF-8');
        $visibleChars = \max(1, (int) \ceil($length / 3));
        $masked = \mb_substr($local, 0, $visibleChars, 'UTF-8') . \str_repeat('*', \max(3, $length - $visibleChars));

        return HtmlBuilder::escape($masked . '@' . $domain);
    }

    /**
     * Convert characters to HTML entities to defeat email harvesters.
     */
    public function obfuscateText(string $string): string
    {
        $result = '';
        foreach (\mb_str_split($string, 1, 'UTF-8') as $char) {
            $code = \mb_check_encoding($char, 'UTF-8') ? \mb_ord($char, 'UTF-8') : 0xFFFD;
            $result .= '&#' . $code . ';';
        }

        return $result;
    }

    /**
     * Hash a string using the specified algorithm.
     */
    public function hashString(string $string, string $algo = 'sha256'): string
    {
        if (!\in_array($algo, \hash_algos(), true)) {
            return '';
        }

        return \hash($algo, $string);
    }

    // ──────────────────────────────────────────────
    // Block handlers
    // ──────────────────────────────────────────────

    /**
     * Apply every supplied login, group and named-right gate to the current viewer.
     * Core interprets an omitted item as any item. An explicit zero checks the grant at zero.
     */
    public function xoPermission(array $params, ?string $content, object $template, bool &$repeat): string
    {
        // Only process on the closing tag
        if ($repeat || $content === null) {
            return '';
        }

        $user = $GLOBALS['xoopsUser'] ?? null;
        if (\array_diff(\array_keys($params), ['logged_in', 'group', 'require', 'module_id', 'item_id'])) {
            return '';
        }
        if (!\array_intersect(['logged_in', 'group', 'require'], \array_keys($params))) {
            return '';
        }
        if (\array_key_exists('logged_in', $params) && (!self::booleanParam($params['logged_in']) || !$user instanceof \XoopsUser)) {
            return '';
        }
        $groups = $user instanceof \XoopsUser
            ? self::groupIds($user->getGroups())
            : (\defined('XOOPS_GROUP_ANONYMOUS') ? [(int) XOOPS_GROUP_ANONYMOUS] : []);
        if (\array_key_exists('group', $params)) {
            $group = self::permissionId($params['group'], 1);
            if ($group === null || !\in_array($group, $groups, true)) {
                return '';
            }
        }
        if (\array_key_exists('require', $params)) {
            $permission = $params['require'];
            $moduleId = self::permissionId(\array_key_exists('module_id', $params) ? $params['module_id'] : 1, 1);
            $itemId = self::permissionId(\array_key_exists('item_id', $params) ? $params['item_id'] : 0, 0);
            if (!\is_string($permission) || \trim($permission) === '' || $moduleId === null || $itemId === null) {
                return '';
            }
            $admin = $user instanceof \XoopsUser && ($user->isAdmin($moduleId)
                || (\defined('XOOPS_GROUP_ADMIN') && \in_array((int) XOOPS_GROUP_ADMIN, $groups, true)));
            if (!$admin && !$this->hasNamedRight($permission, $itemId, $moduleId, $groups, \array_key_exists('item_id', $params))) {
                return '';
            }
        } elseif (\array_key_exists('module_id', $params) || \array_key_exists('item_id', $params)) {
            return '';
        }

        return $content;
    }

    /** @param list<int> $groups */
    private function hasNamedRight(string $permission, int $itemId, int $moduleId, array $groups, bool $explicitItem): bool
    {
        if ($this->grouppermHandler === null || $groups === []) {
            return false;
        }
        if ($itemId === 0 && $explicitItem) {
            return \array_intersect($groups, self::groupIds($this->grouppermHandler->getGroupIds($permission, 0, $moduleId))) !== [];
        }

        return $this->grouppermHandler->checkRight($permission, $itemId, $groups, $moduleId, false);
    }

    /**
     * @param array<array-key, mixed> $values
     * @return list<int>
     */
    private static function groupIds(array $values): array
    {
        $groups = [];
        foreach ($values as $value) {
            $id = self::permissionId($value, 1);
            if ($id !== null) {
                $groups[] = $id;
            }
        }
        return $groups;
    }

    private static function permissionId(mixed $value, int $minimum): ?int
    {
        if (!\is_int($value) && !\is_string($value)) {
            return null;
        }
        $id = \filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum]]);
        return $id === false ? null : $id;
    }
}
