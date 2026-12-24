<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics;

/**
 * Wording for findings.
 *
 * Exported reports always use the English text here, so two reports from sites
 * in different languages can be compared and quoted by ID. On screen the site
 * language is used: every text has a constant in the System language file
 * admin/snapshot.php, listed by catalog().
 */
final class Messages
{
    private const TITLES = [
        'php.minimum_recommended'    => 'PHP version',
        'security.install_dir'       => 'Installer directory',
        'security.upgrade_dir'       => 'Upgrade wizard directory',
        'security.mainfile_writable' => 'mainfile.php permissions',
        'security.secure_writable'   => 'secure.php permissions',
        'security.lib_in_docroot'    => 'xoops_lib location',
        'security.data_in_docroot'   => 'xoops_data location',
        'security.debug_mode'        => 'XOOPS debug mode',
        'security.display_errors'    => 'PHP display_errors',
        'security.protector'         => 'Protector',
        'security.https'             => 'HTTPS',
        'security.two_factor_ready'  => 'Two-factor readiness',
        'php.extensions_required'    => 'Required PHP extensions',
        'php.extensions_recommended' => 'Recommended PHP extensions',
        'storage.cache'              => 'Cache directory',
        'storage.uploads'            => 'Uploads directory',
        'storage.compile'            => 'Template compile directory',
        'storage.var_data'           => 'xoops_data/data directory',
        'db.strict_mode'             => 'Database strict mode',
        'db.charset'                 => 'Database character set',
        'db.table_engines'           => 'Table storage engines',
        'time.clock_drift'           => 'PHP and database clocks',
        'site.url_consistency'       => 'Site URL',
        'site.cookie_domain'         => 'Cookie domain',
        'mail.from_address'          => 'Mail From address',
        'theme.template_set'         => 'Template set',
        'module.files'               => 'Module files',
        'module.update_pending'      => 'Module updates',
        'module.requirements'        => 'Module requirements',
        'library.version'            => 'Library versions',
        'security.allow_url_include' => 'PHP allow_url_include',
        'security.session_trans_sid' => 'Session IDs in URLs',
        'security.expose_php'        => 'PHP version header',
        'php.log_errors'             => 'PHP error logging',
        'php.security_support'       => 'PHP security support',
        'access.anonymous_admin'     => 'Rights of anonymous visitors',
        'storage.uploads_index'      => 'Upload folder listing',
        'storage.avatar_files'       => 'Avatar files',
        'storage.disk_space'         => 'Disk space',
    ];

    /** Why a finding matters, shown when the administrator opens it. */
    private const WHY = [
        'security.install_dir'       => 'The installer can overwrite the site configuration. Anyone who can reach it can try to run it again.',
        'security.upgrade_dir'       => 'The upgrade wizard has its own login and can change the database. It should not stay reachable after an upgrade.',
        'security.mainfile_writable' => 'If a flaw in any module lets an attacker write files, a writable mainfile.php lets them take over every request.',
        'security.secure_writable'   => 'secure.php holds the database credentials. It should be read-only like mainfile.php.',
        'security.lib_in_docroot'    => 'Library files inside the web root can be requested directly. Outside it, they can only be loaded by XOOPS.',
        'security.data_in_docroot'   => 'xoops_data holds configuration, caches and keys. Outside the web root, a web server mistake cannot expose it.',
        'security.debug_mode'        => 'Debug output shows queries, paths and errors to whoever triggers them.',
        'security.display_errors'    => 'PHP error messages reveal file paths and code details to visitors.',
        'security.https'             => 'Without https, passwords and session cookies can be read on the network.',
        'security.protector'         => 'Protector filters common attacks before a request reaches XOOPS.',
        'security.allow_url_include' => 'It lets PHP include code from a remote address, which turns many small flaws into remote code execution.',
        'security.session_trans_sid' => 'Session IDs in links leak through referrers, logs and shared URLs.',
        'security.expose_php'        => 'It announces the exact PHP version to every visitor in a response header.',
        'php.log_errors'             => 'Without a log, errors on a production site leave no trace to diagnose.',
        'php.security_support'       => 'A PHP branch past its support date no longer receives fixes for newly found vulnerabilities.',
        'access.anonymous_admin'     => 'An administration right for the Anonymous group gives every visitor that right without logging in.',
        'storage.uploads_index'      => 'Where the web server lists directories, visitors can browse every uploaded file.',
        'storage.avatar_files'       => 'An avatar without its file shows as a broken image. XOOPS 2.7.0 to 2.7.5 and the 2.8.0 alphas up to Alpha 3 created avatar file names that were too long for the database; where the name was cut off, the entry has to be deleted and the image uploaded again.',
        'storage.disk_space'         => 'A full disk stops sessions, caches, uploads and database writes at once.',
        'db.strict_mode'             => 'Outside strict mode an oversized value is cut off silently. For the session table this ends in lost logins.',
        'db.charset'                 => 'Older character sets cannot store every character, such as emoji, and can corrupt text on conversion.',
        'db.table_engines'           => 'MyISAM tables have no transactions and lock the whole table on write. Mixed engines also complicate backups.',
        'time.clock_drift'           => 'Tokens and sessions are stamped by one clock and checked by the other.',
        'site.url_consistency'       => 'Cookies are set for the configured address. A visitor on another address appears logged out.',
        'site.cookie_domain'         => 'The browser refuses a cookie whose domain does not match the site it came from.',
        'mail.from_address'          => 'Mail servers reject or flag messages without a valid sender.',
        'theme.template_set'         => 'It explains why editing or updating a .tpl file seems to have no effect.',
        'module.files'               => 'A module that is installed but cannot be read fails on the pages that use it, and its version cannot be checked.',
        'module.update_pending'      => 'New files with an old database schema is a common cause of errors after copying a module update.',
        'module.requirements'        => 'A module below its declared minimum may fail in ways that look like unrelated bugs.',
        'library.version'            => 'Core and its libraries are released together. A mismatch means part of an update was not copied.',
    ];

    private const TEXT = [
        'php.minimum_recommended' => [
            'warning' => 'PHP {running} is older than the recommended minimum {minimum}. Plan a PHP upgrade.',
            'passed'  => 'PHP {running} meets the recommended minimum {minimum}.',
        ],
        'security.install_dir' => [
            'critical' => 'An installer directory is still inside the web root. Remove it.',
            'passed'   => 'No installer directory found.',
        ],
        'security.upgrade_dir' => [
            'warning' => 'An upgrade wizard directory is still inside the web root. Remove it once the upgrade is complete.',
            'passed'  => 'No upgrade wizard directory found.',
        ],
        'security.mainfile_writable' => [
            'warning' => 'mainfile.php is writable by the web server. Make it read-only.',
            'passed'  => 'mainfile.php is read-only.',
        ],
        'security.secure_writable' => [
            'warning' => 'secure.php is writable by the web server. Make it read-only.',
            'passed'  => 'secure.php is read-only.',
        ],
        'security.lib_in_docroot' => [
            'warning' => 'xoops_lib is inside the document root. Move it outside.',
            'passed'  => 'xoops_lib is outside the document root.',
        ],
        'security.data_in_docroot' => [
            'warning' => 'xoops_data is inside the document root. Move it outside.',
            'passed'  => 'xoops_data is outside the document root.',
        ],
        'security.debug_mode' => [
            'warning' => 'XOOPS debug mode is on (mode {debug_mode}). Turn it off on a production site.',
            'passed'  => 'XOOPS debug mode is off.',
        ],
        'security.display_errors' => [
            'warning' => 'PHP shows errors to visitors (display_errors is on). Turn it off on a production site and log errors instead.',
            'passed'  => 'PHP does not display errors to visitors.',
        ],
        'security.protector' => [
            'critical' => 'Protector is installed but globally disabled.',
            'warning'  => 'Protector is not protecting this site ({state}).',
            'passed'   => 'Protector is active.',
        ],
        'security.https' => [
            'warning' => 'The site URL uses http. Logins and cookies travel unencrypted.',
            'passed'  => 'The site URL uses https.',
        ],
        'security.two_factor_ready' => [
            'warning' => 'The sodium extension is not loaded or lacks the functions two-factor uses. Enrollment and code verification will not work.',
            'passed'  => 'The sodium extension is loaded.',
        ],
        'php.extensions_required' => [
            'critical' => 'Required PHP extension {extension} is not loaded or is incomplete.',
            'passed'   => 'All {checked} required PHP extensions are loaded.',
        ],
        'php.extensions_recommended' => [
            'warning' => 'Recommended PHP extension {extension} is not loaded.',
            'passed'  => 'All {checked} recommended PHP extensions are loaded.',
        ],
        'storage.cache'    => ['warning' => 'The cache directory is not writable.', 'passed' => 'The cache directory is writable.'],
        'storage.uploads'  => ['warning' => 'The uploads directory is not writable.', 'passed' => 'The uploads directory is writable.'],
        'storage.compile'  => ['warning' => 'The template compile directory is not writable.', 'passed' => 'The template compile directory is writable.'],
        'storage.var_data' => ['warning' => 'xoops_data/data is not writable.', 'passed' => 'xoops_data/data is writable.'],
        'db.strict_mode' => [
            'warning' => 'The database is not in strict mode. Oversized values are truncated silently, which can corrupt session data and log users out.',
            'passed'  => 'The database is in strict mode.',
        ],
        'db.charset' => [
            'warning' => 'The database character set is {charset}. utf8mb4 is recommended.',
            'passed'  => 'The database character set is utf8mb4.',
        ],
        'db.table_engines' => [
            'warning' => 'Tables use more than one storage engine ({engines}).',
            'passed'  => 'All tables use one storage engine ({engines}).',
        ],
        'time.clock_drift' => [
            'warning' => 'PHP and the database disagree about the time by {drift_seconds} seconds. Tokens and sessions can expire early.',
            'passed'  => 'PHP and the database agree about the time.',
        ],
        'site.url_consistency' => [
            'warning' => 'This request does not match XOOPS_URL (scheme or host differs). Logins may not persist.',
            'passed'  => 'This request matches XOOPS_URL.',
        ],
        'site.cookie_domain' => [
            'critical' => 'XOOPS_COOKIE_DOMAIN does not cover the site host. Logins cannot persist.',
            'passed'   => 'The cookie domain covers the site host.',
        ],
        'mail.from_address' => [
            'warning' => 'No From address is set for outgoing mail ({method}). Password and notification mail may be rejected.',
            'passed'  => 'A From address is set for outgoing mail ({method}).',
        ],
        'theme.template_set' => [
            'warning' => 'Template set "{template_set}" is active. Templates are served from the database, so template files changed on disk have no effect.',
            'passed'  => 'The default template set is active. Templates are read from files.',
        ],
        'module.files' => [
            'critical' => 'This active module cannot be read ({state}). Restore its files, or deactivate and uninstall it.',
            'warning'  => 'This inactive module cannot be read ({state}). Restore its files, or uninstall it.',
            'passed'   => 'The files of all {checked} installed modules can be read.',
        ],
        'module.update_pending' => [
            'warning' => 'Files are newer than the database ({version_db} installed, {version_files} on disk). Update this module.',
            'passed'  => 'All {checked} modules are up to date with their files.',
        ],
        'module.requirements' => [
            'critical' => 'Requires at least {requires}.',
            'passed'   => '{checked} active modules meet their declared PHP and XOOPS minimums. Database minimums are not compared, and declared minimums do not prove compatibility with newer versions.',
        ],
        'security.allow_url_include' => [
            'critical' => 'PHP allow_url_include is on. Turn it off in php.ini.',
            'passed'   => 'PHP allow_url_include is off.',
        ],
        'security.session_trans_sid' => [
            'warning' => 'PHP puts session IDs into URLs (session.use_trans_sid). Turn it off.',
            'passed'  => 'Session IDs are not put into URLs.',
        ],
        'security.expose_php' => [
            'warning' => 'PHP announces its version in a response header (expose_php). Turn it off.',
            'passed'  => 'PHP does not announce its version.',
        ],
        'php.log_errors' => [
            'warning' => 'PHP error logging is off (log_errors). Errors leave no trace.',
            'passed'  => 'PHP errors are logged.',
        ],
        'php.security_support' => [
            'critical' => 'PHP {branch} stopped receiving security fixes on {until} (support dates as of {as_of}).',
            'warning'  => 'PHP {branch} receives security fixes only until {until} (support dates as of {as_of}). Plan an upgrade.',
            'passed'   => 'PHP {branch} receives security fixes until {until}.',
        ],
        'access.anonymous_admin' => [
            'critical' => 'The Anonymous group holds {rights} administration rights. Remove them.',
            'passed'   => 'The Anonymous group holds no administration right.',
        ],
        'storage.uploads_index' => [
            'warning' => '{without_index} of {folders_checked} upload folders have no index file.',
            'passed'  => 'All {folders_checked} upload folders have an index file.',
        ],
        'storage.avatar_files' => [
            'warning' => '{missing} of {checked} avatars have no file in uploads; {cut_off} of them have a name that was probably cut off. Delete these entries under System > Avatars. The members concerned get the blank avatar and can upload their image again.',
            'passed'  => 'All {checked} checked avatars have their file. The check reads the newest 5,000 entries.',
        ],
        'storage.disk_space' => [
            'critical' => 'The disk is {used_percent}% full ({free_gb} GB free).',
            'warning'  => 'The disk is {used_percent}% full ({free_gb} GB free).',
            'passed'   => 'The disk is {used_percent}% full ({free_gb} GB free).',
        ],
        'library.version' => [
            'warning' => 'Installed {installed}, this XOOPS release expects {expected}.',
            'passed'  => '{checked} libraries match what this XOOPS release expects.',
        ],
    ];

    private const UNDECIDED = 'Not enough information to decide.';

    private const REASONS = [
        'development_site'                  => 'Not applied: this site declares itself a development site.',
        'disk_space_unreadable'             => 'Free disk space could not be read on this server.',
        'released_after_support_table'      => 'PHP {branch} was released after the support dates in this XOOPS release ({as_of}).',
        'time_budget_exceeded'              => 'Not run: the time budget for the report was used up.',
        'check_failed'                      => 'The check could not complete.',
        'check_returned_nothing'            => 'The check returned no result.',
        'check_returned_invalid_result'     => 'The check returned an invalid result.',
        'database_unavailable'              => 'The database could not be queried.',
        'config_unavailable'                => 'The setting could not be read.',
        'file_not_found'                    => 'The file was not found.',
        'ini_unreadable'                    => 'The PHP setting could not be read.',
        'site_url_unreadable'               => 'XOOPS_URL could not be parsed.',
        'no_request_on_cli'                 => 'Needs a web request; not available on the command line.',
        'no_document_root_on_cli'           => 'Needs the web server document root; not available on the command line.',
        'web_setting_not_visible_on_cli'    => 'The web server setting is not visible from the command line.',
        'web_extensions_not_visible_on_cli' => 'The web server extensions are not visible from the command line.',
        'module_list_unavailable'           => 'The module list could not be read.',
        'version_unreadable'                => 'Version could not be read for {count} modules: {modules}.',
        'no_declared_minimums'              => 'No minimum PHP or XOOPS version declared by {count} modules: {modules}.',
        'php_minimum_not_visible_on_cli'    => 'The PHP minimum of {count} modules was not compared, because the command line may use another PHP than the web server: {modules}.',
        'folder_missing'                    => 'The files of the Protector module are missing.',
        'metadata_error'                    => 'The Protector module could not be read.',
        'library_metadata_unavailable'      => 'Library metadata could not be read.',
        'no_expected_versions'              => 'The {count} installed libraries are listed, but not compared: xoops_lib has no composer.dist.json with the expected versions. The release packages contain that file.',
        'constraint_not_evaluated'          => 'Version constraint not evaluated for {count} packages: {packages}.',
    ];

    public static function title(string $id): string
    {
        return self::TITLES[$id] ?? $id;
    }

    public static function why(string $id): string
    {
        return self::WHY[$id] ?? '';
    }

    /** English, for exported reports. */
    public static function message(Finding $finding): string
    {
        return self::fill(self::template($finding), $finding);
    }

    /** Site language, for the screen only. */
    public static function localized(Finding $finding): string
    {
        $english = self::template($finding);
        if ($finding->severity === Severity::Unknown || $finding->severity === Severity::NotApplicable) {
            $reason = (string) ($finding->evidence['reason'] ?? '');
            $name   = isset(self::REASONS[$reason]) ? 'R_' . self::constantPart($reason) : 'R_UNDECIDED';
        } else {
            $name = 'M_' . self::constantPart($finding->id) . '_' . strtoupper($finding->severity->value);
        }

        return self::fill(Text::named($name, $english), $finding);
    }

    public static function localizedTitle(string $id): string
    {
        return Text::named('T_' . self::constantPart($id), self::title($id));
    }

    public static function localizedWhy(string $id): string
    {
        return Text::named('W_' . self::constantPart($id), self::why($id));
    }

    /**
     * Every on-screen text of this class, as constant name (without the prefix) => English.
     * The English language file is checked against this list by a test.
     *
     * @return array<string, string>
     */
    public static function catalog(): array
    {
        $catalog = [];
        foreach (self::TITLES as $id => $text) {
            $catalog['T_' . self::constantPart($id)] = $text;
        }
        foreach (self::WHY as $id => $text) {
            $catalog['W_' . self::constantPart($id)] = $text;
        }
        foreach (self::TEXT as $id => $texts) {
            foreach ($texts as $severity => $text) {
                $catalog['M_' . self::constantPart($id) . '_' . strtoupper($severity)] = $text;
            }
        }
        foreach (self::REASONS as $reason => $text) {
            $catalog['R_' . self::constantPart($reason)] = $text;
        }
        $catalog['R_UNDECIDED'] = self::UNDECIDED;

        return $catalog;
    }

    private static function constantPart(string $id): string
    {
        return strtoupper(str_replace('.', '_', $id));
    }

    private static function template(Finding $finding): string
    {
        if ($finding->severity === Severity::Unknown || $finding->severity === Severity::NotApplicable) {
            return self::REASONS[(string) ($finding->evidence['reason'] ?? '')] ?? self::UNDECIDED;
        }

        return self::TEXT[$finding->id][$finding->severity->value] ?? '';
    }

    private static function fill(string $template, Finding $finding): string
    {
        $replace = [];
        foreach ($finding->evidence as $key => $value) {
            $replace['{' . $key . '}'] = is_bool($value) ? ($value ? 'yes' : 'no') : (string) $value;
        }

        return strtr($template, $replace);
    }
}
