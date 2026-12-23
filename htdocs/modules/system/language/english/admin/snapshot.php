<?php

/**
 * Support Snapshot section: on-screen labels.
 *
 * Finding texts can be translated too: define _DIAG_<ID>_<SEVERITY>, for example
 * _DIAG_SECURITY_INSTALL_DIR_CRITICAL. Exported reports stay in English so they
 * can be compared and quoted by ID.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

define('_AM_SYSTEM_SNAPSHOT_L_TITLE', 'System overview');
define('_AM_SYSTEM_SNAPSHOT_L_INTRO', 'A read-only report. Nothing on this page changes a setting or contacts another server.');
define('_AM_SYSTEM_SNAPSHOT_L_COPY_REPORT', 'Copy report');
define('_AM_SYSTEM_SNAPSHOT_L_RUN_AGAIN', 'Run again');
define('_AM_SYSTEM_SNAPSHOT_L_CRITICAL', 'Critical');
define('_AM_SYSTEM_SNAPSHOT_L_WARNING', 'Warning');
define('_AM_SYSTEM_SNAPSHOT_L_WARNINGS', 'Warnings');
define('_AM_SYSTEM_SNAPSHOT_L_UNKNOWN', 'Unknown');
define('_AM_SYSTEM_SNAPSHOT_L_PASSED', 'Passed');
define('_AM_SYSTEM_SNAPSHOT_L_NOT_APPLICABLE', 'Not applicable');
define('_AM_SYSTEM_SNAPSHOT_L_TAB_OVERVIEW', 'Overview');
define('_AM_SYSTEM_SNAPSHOT_L_TAB_FINDINGS', 'Findings');
define('_AM_SYSTEM_SNAPSHOT_L_TAB_ENVIRONMENT', 'Environment');
define('_AM_SYSTEM_SNAPSHOT_L_TAB_MODULES', 'Modules');
define('_AM_SYSTEM_SNAPSHOT_L_TAB_SHARE', 'Share');
define('_AM_SYSTEM_SNAPSHOT_L_TAB_COMPARE', 'Compare');
define('_AM_SYSTEM_SNAPSHOT_L_ATTENTION', 'Needs attention');
define('_AM_SYSTEM_SNAPSHOT_L_ALL_CLEAR', 'Nothing needs attention.');
define('_AM_SYSTEM_SNAPSHOT_L_MORE', 'more in Findings');
define('_AM_SYSTEM_SNAPSHOT_L_WHY', 'Why it matters');
define('_AM_SYSTEM_SNAPSHOT_L_OPEN', 'Open');
define('_AM_SYSTEM_SNAPSHOT_L_NOT_EXPORTED', 'on screen only, not exported');
define('_AM_SYSTEM_SNAPSHOT_L_FIX', 'Open the setting');
define('_AM_SYSTEM_SNAPSHOT_L_SHOW_PASSED', 'Passed checks');
define('_AM_SYSTEM_SNAPSHOT_L_MODULE', 'Module');
define('_AM_SYSTEM_SNAPSHOT_L_INSTALLED', 'Installed');
define('_AM_SYSTEM_SNAPSHOT_L_FILES', 'Files');
define('_AM_SYSTEM_SNAPSHOT_L_STATUS', 'Status');
define('_AM_SYSTEM_SNAPSHOT_L_REQUIRES', 'Declared minimums');
define('_AM_SYSTEM_SNAPSHOT_L_UP_TO_DATE', 'Up to date');
define('_AM_SYSTEM_SNAPSHOT_L_UPDATE_PENDING', 'Update pending');
define('_AM_SYSTEM_SNAPSHOT_L_INACTIVE', 'Inactive');
define('_AM_SYSTEM_SNAPSHOT_L_LIBRARIES', 'Libraries');
define('_AM_SYSTEM_SNAPSHOT_L_LIBRARY', 'Package');
define('_AM_SYSTEM_SNAPSHOT_L_EXPECTED', 'Expected');
define('_AM_SYSTEM_SNAPSHOT_L_MATCHES', 'Matches');
define('_AM_SYSTEM_SNAPSHOT_L_MISMATCH', 'Does not match');
define('_AM_SYSTEM_SNAPSHOT_L_SHARE_INTRO', 'The boxes show exactly what will be copied or downloaded. Paths, host names, the database name and prefix, and user data are never included.');
define('_AM_SYSTEM_SNAPSHOT_L_COPY', 'Copy');
define('_AM_SYSTEM_SNAPSHOT_L_COPIED', 'Copied');
define('_AM_SYSTEM_SNAPSHOT_L_DOWNLOAD', 'Download JSON');
define('_AM_SYSTEM_SNAPSHOT_L_FOR_GITHUB', 'For GitHub (Markdown)');
define('_AM_SYSTEM_SNAPSHOT_L_FOR_FORUM', 'For the XOOPS forum (BBCode)');
define('_AM_SYSTEM_SNAPSHOT_L_JSON', 'JSON');
define('_AM_SYSTEM_SNAPSHOT_L_COMPARE', 'Compare with an earlier snapshot');
define('_AM_SYSTEM_SNAPSHOT_L_COMPARE_INTRO', 'Paste a JSON snapshot you saved earlier. It is compared with the current state and is not stored.');
define('_AM_SYSTEM_SNAPSHOT_L_COMPARE_GO', 'Compare');
define('_AM_SYSTEM_SNAPSHOT_L_NO_CHANGES', 'No differences found.');
define('_AM_SYSTEM_SNAPSHOT_L_WHAT', 'What changed');
define('_AM_SYSTEM_SNAPSHOT_L_BEFORE', 'Before');
define('_AM_SYSTEM_SNAPSHOT_L_AFTER', 'Now');
define('_AM_SYSTEM_SNAPSHOT_L_SIGNIFICANCE', 'Significance');
define('_AM_SYSTEM_SNAPSHOT_L_HIGH', 'High');
define('_AM_SYSTEM_SNAPSHOT_L_MEDIUM', 'Medium');
define('_AM_SYSTEM_SNAPSHOT_L_LOW', 'Low');
define('_AM_SYSTEM_SNAPSHOT_L_YES', 'Yes');
define('_AM_SYSTEM_SNAPSHOT_L_NO', 'No');
define('_AM_SYSTEM_SNAPSHOT_L_NONE', 'Not declared');
define('_AM_SYSTEM_SNAPSHOT_L_COMPARE_EMPTY', 'Paste a JSON snapshot first.');
// %1$d critical findings, %2$d warnings, among the Control Panel home page checks
define('_AM_SYSTEM_SNAPSHOT_DASHBOARD', 'Critical: %1$d, warnings: %2$d. Open the Support Snapshot');
