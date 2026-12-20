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
use Xoops\ModuleTools\Internal\GenerationForm;
use Xoops\ModuleTools\Testdata\FakerAvailability;
use Xoops\ModuleTools\Testdata\FieldMap;
use Xoops\ModuleTools\Testdata\GenerationMode;
use Xoops\ModuleTools\Testdata\Generator;
use Xoops\ModuleTools\Testdata\XoopsDbRowWriter;
use Xoops\ModuleTools\Internal\SampleFolders;
use Xoops\ModuleTools\Internal\SampleSetForm;
use Xoops\ModuleTools\Internal\SampleSets;
use Xoops\ModuleTools\Internal\SampleDataStore;
use Xoops\ModuleTools\Internal\PathContainment;

/**
 * Class TestdataSample
 *
 * @phpstan-import-type ImportResult from SampleDataStore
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

    /** Return the admin form or confirmation. Successful POSTs redirect to the module admin page. */
    public function generateData(): string
    {
        try {
            $method = $_SERVER['REQUEST_METHOD'] ?? '';
            if (!self::runtimeUserIsAdmin() || !in_array($method, ['GET', 'POST'], true) || !FakerAvailability::isAvailable()) {
                throw new \RuntimeException('Test data generation is unavailable.');
            }
            $store = $this->store();
            $tables = array_values($this->modHelper->getModule()->getInfo('tables'));
            $map = FieldMap::load($this->modHelper->path(), $this->moduleDirName, $tables);
            $form = new GenerationForm($map, self::runtimeSecurity(), self::actorUid());
            if ('GET' === $method) {
                return $form->render();
            }

            $engines = [];
            $request = $form->request($_POST);
            if (GenerationMode::Add === $request->mode || !isset($_POST['confirm'])) {
                $form->checkToken($_POST);
            }
            if (GenerationMode::Replace === $request->mode) {
                $generator = new Generator(new XoopsDbRowWriter(\XoopsDatabaseFactory::getDatabaseConnection()));
                $engines = $generator->inspectNonTransactionalTables($map, $request->mode);
                if (!isset($_POST['confirm'])) {
                    $store->checkReplacement($map, $engines);
                }
                $confirmation = $form->confirm(
                    $request,
                    $generator->affectedTablesForReplace($map),
                    $engines,
                    $_POST,
                );
                if (null !== $confirmation) {
                    return $confirmation;
                }
            }
            $result = $store->generate($map, $request, $engines);
            $message = sprintf($this->label('GENERATE_SUCCESS', 'Generated %d rows with seed %d.'), $result->totalRowsInserted(), $result->seed);
            $this->redirect(3, HtmlBuilder::escape(trim($message . ' ' . implode(' ', $result->warnings))));
            return '';
        } catch (\Throwable $error) {
            return '<p role="alert">' . HtmlBuilder::escape($error->getMessage()) . '</p>';
        }
    }

    /** @legacy-global-accessor */
    private static function actorUid(): int
    {
        return (int) $GLOBALS['xoopsUser']->getVar('uid');
    }

    public function loadData(): void
    {
        $this->assertAuthorizedOrThrow();
        try {
            $store = $this->store();
            $import = $store->withModuleLock(fn () => $this->importLocked($store, $this->fixtureDirectory()));
        } catch (\Throwable $error) {
            $this->redirect(5, HtmlBuilder::escape($error->getMessage()));
            return;
        }
        $this->finishImport($import);
    }

    /** Handle the datasets operation before the consumer sends its admin header. */
    public function dataSets(): string
    {
        try {
            $method = $_SERVER['REQUEST_METHOD'] ?? '';
            $selector = 'GET' === $method && 'selector' === ($_GET['view'] ?? '') && !isset($_GET['task']);
            if (!self::runtimeUserIsAdmin() || (!$selector && 'POST' !== $method)) {
                throw new \RuntimeException('Administrator POST required.');
            }
            $store = $this->store();
            $module = $this->modHelper->getModule();
            if (!$module->getInfo('testdata_sets')) {
                throw new \RuntimeException('Data set management is unavailable.');
            }
            $form = new SampleSetForm($this->moduleDirName, self::runtimeSecurity());
            if ($selector) {
                return $form->render(SampleDataStore::catalog($this->modHelper->path('testdata')), rtrim($this->language, '/'), '?op=datasets');
            }
            $version = (string) $module->getVar('version');
            $task = $_POST['task'] ?? null;
            $id = $_POST['dataset'] ?? '';
            if ('export' === $task) {
                $form->authorize($_POST);
                $label = $_POST['label'] ?? '';
                if (!is_string($label) || mb_strlen($label) > 100 || preg_match('/[\x00-\x1F]/', $label)) {
                    throw new \RuntimeException('Invalid export label.');
                }
                $uploads = $module->getInfo('testdata_uploads') ?: [];
                $store->export($this->fixtureDirectory(true), $label, $version, $uploads);
                $this->redirect(1, $this->label('SAVE_SAMPLEDATA_SUCCESS', 'Tables exported.'));
                return '';
            }
            if (!is_string($id) || !is_string($task)) {
                throw new \RuntimeException('Invalid data set request.');
            }
            $catalog = SampleDataStore::catalog($this->modHelper->path('testdata'));
            // Redirects can exit PHP. Release the lock before sending any response.
            $result = $store->withModuleLock(function () use ($store, $form, $catalog, $id, $task, $version) {
                $confirmation = $form->confirm($catalog, $id, $task, $version, $_POST);
                if (null !== $confirmation) {
                    return $confirmation;
                }
                if ('delete' === $task || 'retry' === $task) {
                    $catalog->delete($id);
                    return null;
                }
                $set = $catalog->resolve($id);
                $pairs = $id === $set['language'] ? null : $catalog->uploadPairs($set['path']);

                return $this->importLocked($store, $set['path'], $pairs);
            });
            if (is_string($result)) {
                return $result;
            }
            if (null === $result) {
                $this->redirect(1, $this->label('DATASET_DELETED', 'Data set removed.'));
            } else {
                $this->finishImport($result);
            }
            return '';
        } catch (\Throwable $error) {
            return '<p role="alert">' . HtmlBuilder::escape($error->getMessage()) . '</p>';
        }
    }

    /**
     * @param null|list<array{string, string}> $pairs
     * @return ImportResult
     */
    private function importLocked(SampleDataStore $store, string $directory, ?array $pairs = null): array
    {
        $required = null !== $pairs;
        $pairs ??= (new Configurator($this->modHelper->path()))->copyTestFolders;
        $handler = xoops_getHandler('groupperm');
        if (!is_object($handler)) {
            throw new \RuntimeException('The XOOPS group permission handler is unavailable.');
        }
        $files = [];
        $copy = function () use ($pairs, $required, &$files): void {
            $failed = SampleFolders::copy($pairs, static function (string $path) use (&$files): void {
                $files[] = $path;
            }, $required);
            if ([] !== $failed) {
                throw new \RuntimeException(sprintf(
                    $this->label('IMPORT_UPLOAD_FAILED', 'No rows were changed. Could not copy sample uploads to %s.'),
                    implode(', ', array_column($failed, 1)),
                ));
            }
        };
        try {
            return $store->loadLocked($directory, $handler, $copy);
        } catch (\Throwable $failure) {
            if ([] === $files) {
                throw $failure;
            }
            $recovery = $this->label('IMPORT_FILE_RECOVERY', 'Check these completed file writes against your pre-import backup and restore them if needed: %s');
            throw new \RuntimeException($failure->getMessage() . ' ' . sprintf($recovery, implode(', ', $files)), 0, $failure);
        }
    }

    /** @param ImportResult $import */
    private function finishImport(array $import): void
    {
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
        $this->redirect($notes === '' ? 1 : 5, $this->label('LOAD_SAMPLEDATA_SUCCESS', 'Sample data imported.') . $notes);
    }

    /**
     * Says that the tables were written without a transaction, and why, and which tables' incoming
     * foreign keys could not be read in full.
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
                $this->label('SAMPLEDATA_FOREIGN_KEYS_UNVERIFIED', 'The foreign keys referencing %s could not be read in full. Check whether deleting rows affected other tables.'),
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
            $module = $this->modHelper->getModule();
            $this->store()->export($this->fixtureDirectory(true), '', (string) $module->getVar('version'), $module->getInfo('testdata_uploads') ?: []);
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
                if (@mkdir($path, 0755)) {
                    SampleSets::writeIndexGuard($path);
                } elseif (!is_dir($path)) {
                    throw new \RuntimeException('Cannot create the sample-data directory.');
                }
            }
            if (PathContainment::isLink($path)) {
                throw new \RuntimeException('Linked sample data directories are not permitted.');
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
