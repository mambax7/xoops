<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics;

use Xoops\Diagnostics\Check\AnonymousAdminCheck;
use Xoops\Diagnostics\Check\AvatarFilesCheck;
use Xoops\Diagnostics\Check\ClockDriftCheck;
use Xoops\Diagnostics\Check\CookieDomainCheck;
use Xoops\Diagnostics\Check\DatabaseCharsetCheck;
use Xoops\Diagnostics\Check\DebugModeCheck;
use Xoops\Diagnostics\Check\DirectoryWritableCheck;
use Xoops\Diagnostics\Check\DiskSpaceCheck;
use Xoops\Diagnostics\Check\DisplayErrorsCheck;
use Xoops\Diagnostics\Check\ExtensionsCheck;
use Xoops\Diagnostics\Check\FileNotWritableCheck;
use Xoops\Diagnostics\Check\HttpsCheck;
use Xoops\Diagnostics\Check\LeftoverDirectoryCheck;
use Xoops\Diagnostics\Check\LibraryVersionCheck;
use Xoops\Diagnostics\Check\MailFromCheck;
use Xoops\Diagnostics\Check\ModuleFilesCheck;
use Xoops\Diagnostics\Check\ModuleRequirementsCheck;
use Xoops\Diagnostics\Check\ModuleUpdatePendingCheck;
use Xoops\Diagnostics\Check\PathOutsideDocrootCheck;
use Xoops\Diagnostics\Check\PhpIniCheck;
use Xoops\Diagnostics\Check\PhpSupportCheck;
use Xoops\Diagnostics\Check\PhpVersionCheck;
use Xoops\Diagnostics\Check\ProtectorCheck;
use Xoops\Diagnostics\Check\SqlStrictModeCheck;
use Xoops\Diagnostics\Check\TableEngineCheck;
use Xoops\Diagnostics\Check\TemplateSetCheck;
use Xoops\Diagnostics\Check\TwoFactorReadinessCheck;
use Xoops\Diagnostics\Check\UploadsIndexCheck;
use Xoops\Diagnostics\Check\UrlConsistencyCheck;

final class CheckRegistry
{
    /**
     * The eight conditions admin.php has always warned about, in banner order.
     *
     * @return list<Check>
     */
    public static function legacyBannerChecks(Context $context): array
    {
        $var = $context->varPath;

        return [
            new PhpVersionCheck(Rules::MIN_RECOMMENDED_PHP),
            new LeftoverDirectoryCheck('security.install_dir', 'install*', Severity::Critical, '_AD_WARNINGINSTALL'),
            new FileNotWritableCheck('security.mainfile_writable', $context->rootPath . '/mainfile.php', '_AD_WARNINGWRITEABLE'),
            new DirectoryWritableCheck('storage.cache', $var . '/caches/xoops_cache', '_AD_WARNINGNOTWRITEABLE'),
            new DirectoryWritableCheck('storage.uploads', $context->rootPath . '/uploads', '_AD_WARNINGNOTWRITEABLE'),
            new DirectoryWritableCheck('storage.compile', $var . '/caches/smarty_compile', '_AD_WARNINGNOTWRITEABLE'),
            new PathOutsideDocrootCheck('security.lib_in_docroot', $context->libPath, '_AD_WARNINGXOOPSLIBINSIDE'),
            new PathOutsideDocrootCheck('security.data_in_docroot', $context->varPath, '_AD_WARNINGXOOPSLIBINSIDE'),
        ];
    }

    /**
     * @return list<Check>
     */
    public static function all(Context $context): array
    {
        return [
            ...self::legacyBannerChecks($context),
            new LeftoverDirectoryCheck('security.upgrade_dir', 'upgrade*', Severity::Warning),
            new FileNotWritableCheck('security.secure_writable', $context->varPath . '/data/secure.php', null, true),
            new DebugModeCheck(),
            new DisplayErrorsCheck(),
            new PhpIniCheck('security.allow_url_include', 'allow_url_include', false, Severity::Critical),
            new PhpIniCheck('security.session_trans_sid', 'session.use_trans_sid', false, Severity::Warning),
            new PhpIniCheck('security.expose_php', 'expose_php', false, Severity::Warning),
            new PhpIniCheck('php.log_errors', 'log_errors', true, Severity::Warning),
            new AnonymousAdminCheck(),
            PhpSupportCheck::fromDataFile(__DIR__ . '/data/support-dates.php'),
            new ProtectorCheck(),
            new HttpsCheck(),
            new TwoFactorReadinessCheck(),
            new ExtensionsCheck('php.extensions_required', Rules::REQUIRED_EXTENSIONS, Severity::Critical),
            new ExtensionsCheck('php.extensions_recommended', Rules::RECOMMENDED_EXTENSIONS, Severity::Warning),
            new DirectoryWritableCheck('storage.var_data', $context->varPath . '/data'),
            new UploadsIndexCheck(),
            new AvatarFilesCheck(),
            new DiskSpaceCheck(),
            new SqlStrictModeCheck(),
            new DatabaseCharsetCheck(),
            new TableEngineCheck(),
            new ClockDriftCheck(),
            new UrlConsistencyCheck(),
            new CookieDomainCheck(),
            new MailFromCheck(),
            new TemplateSetCheck(),
            new ModuleFilesCheck(),
            new ModuleUpdatePendingCheck(),
            new ModuleRequirementsCheck(),
            new LibraryVersionCheck(),
        ];
    }
}
