<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Common;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

/**
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */

use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\ModuleTools\Internal\PackageLanguage;
use Xoops\ModuleTools\Internal\SampleFolders;
use Xoops\ModuleTools\Internal\SampleDataStore;
use Xoops\ModuleTools\Internal\PathContainment;

/**
 * Class TestdataSample
 *
 * @api Stable Common-tier API (Lab\* is experimental, module-local code is private).
 */
class TestdataSample
{
    public $language;
    public $xoopsConfig;
    public $moduleDirName;
    public $moduleDirNameUpper;

    /**
     * TestdataSample constructor.
     * @param $modHelper
     */
    public function __construct(public $modHelper)
    {
        global $xoopsConfig;
        $this->moduleDirName      = $this->modHelper->dirname();
        $this->moduleDirNameUpper = \mb_strtoupper($this->moduleDirName);
        $this->modHelper->loadLanguage('common');

        // The sample data lives in the consumer's testdata/<language>/; fall back to English.
        // (__DIR__ would be this library's own folder, which never holds sample data.)
        $siteLanguage   = (string) ($xoopsConfig['language'] ?? 'english');
        $this->language = 'english/';
        if (1 === \preg_match('/^[A-Za-z0-9_-]+$/', $siteLanguage) && \is_dir($this->modHelper->path('testdata/' . $siteLanguage))) {
            $this->language = $siteLanguage . '/';
        }
    }

    public function loadData(): void
    {
        $this->assertAuthorizedOrThrow();
        try {
            $store = $this->store();
            $configurator = new Configurator($this->modHelper->path());
            $handler = xoops_getHandler('groupperm');
            if (!is_object($handler)) {
                throw new \RuntimeException('The XOOPS group permission handler is unavailable.');
            }
            $import = $store->load($this->fixtureDirectory(), $handler);
        } catch (\Throwable $error) {
            $this->redirect(5, HtmlBuilder::escape($error->getMessage()));
            return;
        }
        $tables = $import['tables'];
        $notes = match ($import['grants']) {
            'replaced' => '',
            'absent' => ' ' . $this->label('LOAD_SAMPLEDATA_NO_PERMISSIONS', 'The module has no permission sample file; its permissions were left unchanged.'),
            'empty' => ' ' . $this->label('LOAD_SAMPLEDATA_EMPTY_PERMISSIONS', 'The permission sample file holds no valid grant, so it was skipped; the permissions of the module were left unchanged.'),
            'mixed' => ' ' . $this->label('LOAD_SAMPLEDATA_MIXED_PERMISSIONS', 'The permission sample file holds grants of more than one module, so it was skipped; the permissions of the module were left unchanged.'),
        };
        if ($import['skippedGrants'] > 0) {
            $notes .= ' ' . sprintf($this->label('LOAD_SAMPLEDATA_SKIPPED_PERMISSIONS', 'Invalid permission rows skipped: %d.'), $import['skippedGrants']);
        }
        $notes .= $this->replacementNotes($import);
        $files = [];
        try {
            $failed = array_column(SampleFolders::copy($configurator->copyTestFolders, static function (string $path) use (&$files): void {
                $files[] = $path;
            }), 1);
        } catch (\Throwable $error) {
            $failed = [$error->getMessage()];
        }
        if ($failed !== []) {
            $message = sprintf($this->label('LOAD_SAMPLEDATA_COPYFAIL', 'Rows imported, but these folders could not be copied: %s'), HtmlBuilder::escape(implode(', ', $failed)));
            $message .= ' ' . sprintf(
                $this->label('LOAD_SAMPLEDATA_RECOVERY', 'Committed tables: %s. Completed file writes: %s. Retry copying the failed folders, or restore the listed data and files from your pre-import backup. Remove files that were newly created.'),
                HtmlBuilder::escape(implode(', ', $tables)),
                HtmlBuilder::escape(implode(', ', $files)) ?: '0',
            );
            $this->redirect(5, $message . $notes);
            return;
        }
        $this->redirect($notes === '' ? 1 : 5, $this->label('LOAD_SAMPLEDATA_SUCCESS', 'Sample data imported.') . $notes);
    }

    /**
     * Says that the tables were written without a transaction, and why, and which tables' incoming
     * foreign keys could not be read.
     *
     * @param array{untransacted: array<string, null|string>, unverifiedForeignKeys: list<string>} $outcome
     */
    private function replacementNotes(array $outcome): string
    {
        $notes = '';
        if ($outcome['untransacted'] !== []) {
            $notes .= ' ' . sprintf(
                $this->label('SAMPLEDATA_NO_TRANSACTION', 'The tables were changed without a transaction, because %s: a failure could not have been rolled back.'),
                HtmlBuilder::escape(SampleDataStore::engineList($outcome['untransacted'])),
            );
        }
        if ($outcome['unverifiedForeignKeys'] !== []) {
            $notes .= ' ' . sprintf(
                $this->label('SAMPLEDATA_FOREIGN_KEYS_UNVERIFIED', 'The foreign keys referencing %s could not be read, so it was not checked whether deleting their rows changed rows in other tables.'),
                HtmlBuilder::escape(implode(', ', $outcome['unverifiedForeignKeys'])),
            );
        }
        return $notes;
    }

    /**
     * Exports every table and this module's grants, from one consistent read, to a new
     * Exports-<date>-<random> folder of the module's testdata/<language>/ (see
     * SampleDataStore::export()). A failed export publishes nothing and is reported; its unfinished
     * folder is removed, or named in the message when it cannot be.
     */
    public function saveData(): void
    {
        $this->assertAuthorizedOrThrow();
        try {
            $this->store()->export($this->fixtureDirectory(true));
        } catch (\Throwable $error) {
            $this->redirect(5, \sprintf(
                $this->label('SAVE_SAMPLEDATA_FAILURE', 'The export failed, and nothing was exported: %s'),
                HtmlBuilder::escape($error->getMessage()),
            ));
            return;
        }
        $this->redirect(1, $this->label('SAVE_SAMPLEDATA_SUCCESS', 'Export Tables to YAML successfully'));
    }

    /**
     * @deprecated 1.8.0 Never implemented (its button has always been commented out); it now says
     *             so instead of returning an empty page. Kept for the public API.
     */
    public function exportSchema(): void
    {
        $this->assertAuthorized();
        \redirect_header(
            $this->modHelper->url('admin/index.php'),
            3,
            PackageLanguage::label('', 'EXPORT_SCHEMA_UNAVAILABLE', 'Exporting the database schema is not available.'),
        );
    }

    public function clearData(): void
    {
        $this->assertAuthorizedOrThrow();
        try {
            $outcome = $this->store()->clear();
        } catch (\Throwable $error) {
            $this->redirect(5, HtmlBuilder::escape($error->getMessage()));
            return;
        }
        $note = $this->replacementNotes($outcome);
        $this->redirect($note === '' ? 1 : 5, $this->label('CLEAR_SAMPLEDATA_OK', 'Sample data cleared.') . $note);
    }

    /**
     * Every state-changing action needs an administrator session and the one-time
     * token that TestdataButtons puts on the links; a consumer's testdata/index.php
     * dispatch cannot bypass it. redirect_header() exits.
     */
    private function assertAuthorized(): void
    {
        if (!TestdataButtons::isAuthorizedRequest()) {
            // An admin with a used or expired token sees why, not a misleading "no permission".
            $security = self::runtimeSecurity();
            $errors   = self::runtimeUserIsAdmin() && \is_object($security) ? (array) $security->getErrors() : [];
            \redirect_header(
                $this->modHelper->url('admin/index.php'),
                3,
                [] !== $errors ? \implode('<br>', $errors) : (\defined('_NOPERM') ? \_NOPERM : 'Permission denied.'),
            );
        }
    }

    /** @legacy-global-accessor */
    private static function runtimeSecurity(): mixed
    {
        return $GLOBALS['xoopsSecurity'] ?? null;
    }

    /** @legacy-global-accessor */
    private static function runtimeUserIsAdmin(): bool
    {
        return !empty($GLOBALS['xoopsUserIsAdmin']);
    }

    private function store(): SampleDataStore
    {
        $module = $this->modHelper->getModule();
        if (!$module instanceof \XoopsModule || $module->getVar('dirname') !== $this->moduleDirName) {
            throw new \RuntimeException('The consumer module could not be resolved.');
        }
        $id = filter_var($module->getVar('mid'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $tables = $module->getInfo('tables');
        if ($id === false || !is_array($tables)) {
            throw new \RuntimeException('Invalid module id or table manifest.');
        }
        if (!self::canAdminister($id)) {
            throw new \RuntimeException('Permission denied for the requested module.');
        }
        return new SampleDataStore(\XoopsDatabaseFactory::getDatabaseConnection(), $id, $tables);
    }

    private function fixtureDirectory(bool $create = false): string
    {
        $root = realpath($this->modHelper->path());
        $language = rtrim($this->language, '/');
        if ($root === false || !preg_match('/^[A-Za-z0-9_-]+$/D', $language)) {
            throw new \RuntimeException('Invalid module sample-data directory.');
        }
        $path = $root;
        foreach (['testdata', $language] as $part) {
            $path .= DIRECTORY_SEPARATOR . $part;
            if (!is_dir($path) && $create && !PathContainment::isLink($path)) {
                if (!mkdir($path, 0755) && !is_dir($path)) {
                    throw new \RuntimeException('Cannot create the sample-data directory.');
                }
            }
            $real = realpath($path);
            if ($real === false || !is_dir($real) || !PathContainment::isInside($real, $root)) {
                throw new \RuntimeException('Missing or invalid module sample-data directory.');
            }
            $path = $real;
        }
        return $path;
    }

    private function label(string $suffix, string $fallback): string
    {
        return PackageLanguage::label($this->moduleDirNameUpper, $suffix, $fallback);
    }

    private function redirect(int $delay, string $message): void
    {
        if (is_callable([$this->modHelper, 'redirect'])) {
            $this->modHelper->redirect('admin/index.php', $delay, $message);
            return;
        }
        \redirect_header($this->modHelper->url('admin/index.php'), $delay, $message);
    }

    /** @legacy-global-accessor */
    private static function canAdminister(int $moduleId): bool
    {
        $user = $GLOBALS['xoopsUser'] ?? null;
        return $user instanceof \XoopsUser && $user->isAdmin($moduleId);
    }

    /**
     * Every state-changing action needs an administrator session and the one-time
     * token that TestdataButtons puts on the links; a consumer's testdata/index.php
     * dispatch cannot bypass it. redirect_header() exits.
     */
    private function assertAuthorizedOrThrow(): void
    {
        if (!TestdataButtons::isAuthorizedRequest()) {
            // An admin with a used or expired token sees why, not a misleading "no permission".
            $security = self::runtimeSecurity();
            $errors   = self::runtimeUserIsAdmin() && \is_object($security) ? (array) $security->getErrors() : [];
            \redirect_header(
                $this->modHelper->url('admin/index.php'),
                3,
                [] !== $errors ? \implode('<br>', $errors) : (\defined('_NOPERM') ? \_NOPERM : 'Permission denied.'),
            );
            throw new \RuntimeException('Permission denied.');
        }
    }
}
