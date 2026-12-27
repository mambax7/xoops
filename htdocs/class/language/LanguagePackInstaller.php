<?php

declare(strict_types=1);

/**
 * Secure language-pack download, validation, activation, rollback, and uninstall service.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU General Public License 2 (GPL2)
 * @link      https://xoops.org
 */

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

final class LanguagePackInstaller
{
    /** Path => SHA-256 of each released content, with LF line ends. @var array<string,list<string>> */
    private const FORMER_CORE_FILES = [
        'class/xoopseditor/tinymce7/language/french.php' => [
            '812879cee8d575aa42f62952a3cffa9152e637d3309d0e3a4851386504f3d7eb',
            '1373007c4fbf01b1118e2bb569272481f86406f8bb7c3e090f0651d109bd27a7',
            '370cf566d0380d4ca87129c26fd17c88309156abd17e816bb1b94b5037b8c616',
            '48165343ca85f4c8f3afd456939058805e492535d9cf85046d9cc3933850445c',
            'd15c62f3b9ec85849c52e78728ebd4126567ad45d36bf990694f6af56cb2fd22',
        ],
    ];

    private readonly LanguagePackSecurityPolicy $policy;
    private readonly LanguagePackArchiveInspector $archiveInspector;
    private readonly LanguageRemoteClient $remoteClient;
    private readonly string $liveRoot;
    private readonly string $varRoot;
    private readonly string $trustedPublicKey;

    public function __construct(
        private readonly LanguagePackValidator $validator,
        ?LanguagePackSecurityPolicy $policy = null,
        ?LanguagePackArchiveInspector $archiveInspector = null,
        ?LanguageRemoteClient $remoteClient = null,
        string $liveRoot = '',
        string $varRoot = '',
        string $trustedPublicKey = '',
    ) {
        $this->policy = $policy ?? new LanguagePackSecurityPolicy();
        $this->archiveInspector = $archiveInspector ?? new LanguagePackArchiveInspector($this->policy);
        $this->remoteClient = $remoteClient ?? new LanguageRemoteClient($this->policy);
        $this->liveRoot = rtrim('' !== $liveRoot ? $liveRoot : XOOPS_ROOT_PATH, '/\\');
        $this->varRoot = rtrim('' !== $varRoot ? $varRoot : XOOPS_VAR_PATH, '/\\');
        $this->trustedPublicKey = '' !== $trustedPublicKey ? $trustedPublicKey
            : (defined('XOOPS_LANGUAGE_PACK_PUBLIC_KEY') ? (string) XOOPS_LANGUAGE_PACK_PUBLIC_KEY : '');
    }

    public function canVerifySignatures(): bool
    {
        $key = base64_decode($this->trustedPublicKey, true);
        return function_exists('sodium_crypto_sign_verify_detached') && is_string($key) && strlen($key) === 32;
    }

    /** Component-scoped installation receipt, used to display installed revision/hash. */
    public function installedPackage(LanguagePackInfo $pack): ?array
    {
        if (!$this->policy->isSafeComponent($pack->getLanguage()) || !$this->policy->isSafeComponent($pack->getComponent())) {
            return null;
        }
        return $this->loadJournal($this->journalPath($pack->getLanguage(), $pack->getType(), $pack->getComponent()));
    }

    /**
     * Fetch an official ZIP as inert bytes; this never extracts or activates unsigned PHP.
     * @throws InvalidArgumentException|RuntimeException
     */
    public function downloadArchive(LanguagePackInfo $pack): string
    {
        if (!LanguagePackSecurityPolicy::isOfficialUrl($pack->getDownloadUrl(), $pack->getLanguage())) {
            throw new InvalidArgumentException('Package download must be an official XoopsLanguages release asset.');
        }
        $body = $this->remoteClient->fetch($pack->getDownloadUrl(), LanguagePackSecurityPolicy::MAX_ARCHIVE_BYTES);
        if ($body === null) {
            throw new RuntimeException('The language pack could not be downloaded securely. ' . $this->remoteClient->lastError());
        }
        if ($pack->getSha256() !== '' && (!$pack->hasChecksum() || !hash_equals($pack->getSha256(), hash('sha256', $body)))) {
            throw new RuntimeException('The downloaded ZIP does not match its published checksum.');
        }
        return $body;
    }

    /** Download, verify and activate a package; the compatibility override never bypasses signature checks. */
    public function install(LanguagePackInfo $pack, string $coreVersion, ?callable $beforeActivate = null, bool $allowIncomplete = false): ValidationResult
    {
        $identityError = $this->validatePackIdentity($pack, $coreVersion, $allowIncomplete, true);
        if (null !== $identityError) {
            return $identityError;
        }
        try {
            $body = $this->downloadArchive($pack);
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return ValidationResult::fail($exception->getMessage());
        }

        $downloadDirectory = $this->varRoot . '/language_manager/downloads';
        if (!$this->ensureDirectory($downloadDirectory)) {
            return ValidationResult::fail('The private language-pack download directory is unavailable.');
        }
        $zipPath = $downloadDirectory . '/' . bin2hex(random_bytes(16)) . '.zip';
        if (false === file_put_contents($zipPath, $body, LOCK_EX)) {
            return ValidationResult::fail('The downloaded language pack could not be staged.');
        }

        try {
            return $this->applyArchive($pack, $coreVersion, $zipPath, $beforeActivate, $allowIncomplete, hash('sha256', $body));
        } finally {
            if (is_file($zipPath)) {
                unlink($zipPath);
            }
        }
    }

    /**
     * Install a caller-supplied archive. Used by secure uploads, CLI import, and lifecycle tests.
     */
    public function installFromArchive(
        LanguagePackInfo $pack,
        string $coreVersion,
        string $zipPath,
        ?callable $beforeActivate = null,
        bool $allowIncomplete = false,
    ): ValidationResult {
        return $this->applyArchive($pack, $coreVersion, $zipPath, $beforeActivate, $allowIncomplete);
    }

    /** Only install() supplies a digest of bytes fetched from the official HTTPS source. */
    private function applyArchive(
        LanguagePackInfo $pack,
        string $coreVersion,
        string $zipPath,
        ?callable $beforeActivate,
        bool $allowIncomplete,
        ?string $downloadedChecksum = null,
    ): ValidationResult {
        $identityError = $this->validatePackIdentity($pack, $coreVersion, $allowIncomplete, $downloadedChecksum !== null);
        if (null !== $identityError) {
            return $identityError;
        }

        $actualChecksum = is_file($zipPath) ? hash_file('sha256', $zipPath) : false;
        if (false === $actualChecksum
            || ($downloadedChecksum !== null && !hash_equals($downloadedChecksum, $actualChecksum))
            || ($pack->hasChecksum() && !hash_equals(strtolower($pack->getSha256()), $actualChecksum))) {
            return ValidationResult::fail('The language pack checksum does not match its download or published metadata.');
        }

        $stagingRoot = $this->varRoot . '/language_manager/staging';
        if (!$this->ensureDirectory($stagingRoot)) {
            return ValidationResult::fail('The private language-pack staging directory is unavailable.');
        }
        $stageDirectory = $stagingRoot . '/' . $pack->getLanguage() . '-' . bin2hex(random_bytes(16));
        $activationWarnings = [];

        try {
            $archiveResult = $this->archiveInspector->extract(
                $zipPath,
                $stageDirectory,
                $pack->getLanguage(),
                $pack->getCode()
            );
            if ($archiveResult->failed()) {
                $this->log('Archive rejected for ' . $pack->getLanguage() . ': ' . $archiveResult->getMessage());
                return $archiveResult;
            }

            // The official Italian 2.7.1 ZIP contains UTF-8 bytes with a stale charset declaration.
            // Repair only this accepted legacy release in staging; other encoding failures stay fatal.
            if ($allowIncomplete && $downloadedChecksum !== null && $pack->getType() === 'core'
                && $pack->getLanguage() === 'italian' && $pack->getCoreVersion() === '2.7.1') {
                $global = $stageDirectory . '/htdocs/language/italian/global.php';
                $bytes = is_file($global) ? file_get_contents($global) : false;
                if (is_string($bytes) && preg_match('//u', $bytes) === 1) {
                    $updated = str_replace("define('_CHARSET', 'ISO-8859-1');", "define('_CHARSET', 'UTF-8');", $bytes, $count);
                    if ($count === 1) {
                        if (file_put_contents($global, $updated) !== strlen($updated)) {
                            return ValidationResult::fail('Could not normalize the staged Italian charset declaration.');
                        }
                        $activationWarnings[] = 'Corrected the Italian 2.7.1 _CHARSET declaration to UTF-8; catalog text was already UTF-8.';
                    }
                }
            }
            $quality = $this->validator->validateQuality($stageDirectory, $this->liveRoot, $pack);
            if ($quality->failed()) {
                return $quality;
            }
            $validation = $pack->getType() === 'module'
                ? $this->validator->validateModule($stageDirectory, $this->liveRoot, $pack)
                : $this->validator->validate($stageDirectory, $coreVersion);
            if ($validation->failed() && !($allowIncomplete && $pack->getType() === 'core' && $validation->getMissingCount() > 0)) {
                $this->log('Contract validation failed for ' . $pack->getLanguage());
                return $validation;
            }

            $lock = $this->acquireMutationLock();
            if (false === $lock) {
                return ValidationResult::fail('Another language-pack operation is already running.');
            }
            try {
                if ($beforeActivate !== null && !$beforeActivate()) {
                    return ValidationResult::fail('The installed component version changed. Refresh the package preview.');
                }
                $activationError = $this->activateStage(
                    $stageDirectory,
                    $pack,
                    $actualChecksum,
                    $activationWarnings,
                    $allowIncomplete && $downloadedChecksum !== null,
                );
                if (null !== $activationError) {
                    return ValidationResult::fail($activationError);
                }
            } finally {
                $this->releaseMutationLock($lock);
            }
        } finally {
            $this->removePrivateTree($stageDirectory);
        }

        $this->log('Installed ' . $pack->getLanguage() . ' for core ' . $coreVersion);
        return ValidationResult::pass(
            $validation->getMissingCount() > 0 ? sprintf('Installed. %d texts are not translated yet, XOOPS shows them in English.', $validation->getMissingCount()) : 'Validation passed',
            $validation->getMissingConstants(),
            array_merge($quality->getWarnings(), $activationWarnings),
        );
    }

    /**
     * Remove only files recorded by a successful activation journal and still matching its hashes.
     */
    public function uninstall(string $language, string $langCode): bool
    {
        if (
            'english' === strtolower($language)
            || !$this->policy->isSafeComponent($language)
            || !$this->policy->isSafeComponent($langCode)
        ) {
            return false;
        }

        $journalPath = $this->journalPath($language);
        if (null === $this->loadJournal($journalPath)) {
            return false;
        }

        $lock = $this->acquireMutationLock();
        if (false === $lock) {
            return false;
        }
        try {
            // Read under the lock: an installation that ran meanwhile has written a new receipt.
            $journal = $this->loadJournal($journalPath);
            if (null === $journal || ($journal['locale'] ?? null) !== $langCode) {
                return false;
            }
            /** @var array<string,string> $files */
            $files = $journal['files'];
            foreach ($files as $relative => $expectedHash) {
                if (!$this->policy->isAllowedLivePath($relative, $language, $langCode)) {
                    return false;
                }
                $target = $this->liveRoot . '/' . $relative;
                if (!file_exists($target) && !is_link($target) && $this->belongsToRemovedInstaller($relative)) {
                    unset($files[$relative]);
                    continue;
                }
                if (!is_file($target) || is_link($target)) {
                    return false;
                }
                $actualHash = hash_file('sha256', $target);
                if (false === $actualHash || !hash_equals($expectedHash, $actualHash)) {
                    return false;
                }
            }

            foreach (array_keys($files) as $relative) {
                $target = $this->liveRoot . '/' . $relative;
                if (function_exists('opcache_invalidate')) {
                    opcache_invalidate($target, true);
                }
                if (!unlink($target)) {
                    return false;
                }
                $this->pruneEmptyParents(dirname($target));
            }
            if (!unlink($journalPath)) {
                return false;
            }
        } finally {
            $this->releaseMutationLock($lock);
        }

        $this->log('Uninstalled ' . $language . ' (' . $langCode . ')');
        return true;
    }

    /** Recoverable Core-only deletion, including copied packs and local edits. Module/theme packs stay intact. */
    public function archiveCoreLanguage(string $language, string $locale, string $backupRoot): string
    {
        if (strtolower($language) === 'english' || !$this->policy->isSafeComponent($language)
            || !$this->policy->isSafeComponent($locale)) {
            throw new InvalidArgumentException('Invalid language removal target.');
        }
        $lock = $this->acquireMutationLock();
        if ($lock === false) {
            throw new RuntimeException('Another language-pack operation is running.');
        }
        $moved = [];
        try {
            $paths = ["language/$language", "locale/$locale", "install/language/$language",
                "upgrade/language/$language", "Frameworks/moduleclasses/moduleadmin/language/$language",
                "xoops_lib/modules/protector/language/$language"];
            foreach (['system', 'profile', 'pm', 'protector'] as $module) {
                $paths[] = "modules/$module/language/$language";
                $paths[] = "modules/$module/locale/$locale";
            }
            foreach (glob($this->liveRoot . '/class/xoopseditor/*', GLOB_ONLYDIR) ?: [] as $editor) {
                if ($this->policy->isSafeComponent(basename($editor))) {
                    $paths[] = 'class/xoopseditor/' . basename($editor) . "/language/$language.php";
                }
            }
            // The admin themes are part of the core as well. A pack for 2.7 was copied there without a receipt.
            foreach (glob($this->liveRoot . '/modules/system/themes/*', GLOB_ONLYDIR) ?: [] as $theme) {
                $theme = basename($theme);
                if ($this->policy->isSafeComponent($theme)) {
                    $paths[] = "modules/system/themes/$theme/language/$language";
                    $paths[] = "modules/system/themes/$theme/xotpl/info/$language.tpl";
                }
            }
            $receipt = \Xmf\I18n\Security\PathGuard::resolveTarget($this->varRoot, 'language_manager/files/' . $language . '.json');
            $journal = $this->loadJournal($receipt);
            if ($journal !== null && ($journal['language'] ?? '') === $language && ($journal['locale'] ?? '') === $locale) {
                foreach (array_keys($journal['files']) as $relative) {
                    if (!$this->policy->isAllowedCorePath($relative, $language, $locale)) {
                        throw new RuntimeException('The Core receipt contains an unapproved removal target.');
                    }
                    foreach ($paths as $parent) {
                        if ($relative === $parent || str_starts_with($relative, $parent . '/')) {
                            continue 2;
                        }
                    }
                    // Only Core-receipted theme/editor extras belong to this removal.
                    $paths[] = $relative;
                }
            }
            $targets = [];
            foreach ($paths as $relative) {
                $source = \Xmf\I18n\Security\PathGuard::resolveTarget($this->liveRoot, $relative);
                if (is_link($source)) {
                    throw new RuntimeException('Linked language paths cannot be removed.');
                }
                if (file_exists($source)) {
                    if (strcasecmp(str_replace('\\', '/', (string) realpath($source)), str_replace('\\', '/', $source)) !== 0) {
                        throw new RuntimeException('Aliased language paths cannot be removed.');
                    }
                    $targets[$relative] = $source;
                }
            }
            if ($targets === []) {
                throw new RuntimeException('No installed Core language files were found.');
            }
            if (is_link($receipt)) {
                throw new RuntimeException('Linked receipts cannot be removed.');
            }
            if (is_file($receipt)) {
                $targets['receipt.json'] = $receipt;
            }
            if (!$this->ensureDirectory($backupRoot)) {
                throw new RuntimeException('The recovery directory is unavailable.');
            }
            $live = strtolower(str_replace('\\', '/', (string) realpath($this->liveRoot)));
            $recovery = strtolower(str_replace('\\', '/', (string) realpath($backupRoot)));
            if (is_link($backupRoot) || $recovery === $live || str_starts_with($recovery, $live . '/')) {
                throw new RuntimeException('Recovery backups must be outside the public document root.');
            }
            $backup = \Xmf\I18n\Security\PathGuard::resolve($backupRoot, $language . '-' . bin2hex(random_bytes(16)));
            foreach ($targets as $relative => $source) {
                $destination = $backup . '/' . $relative;
                if (!$this->ensureDirectory(dirname($destination)) || !rename($source, $destination)) {
                    throw new RuntimeException('Could not move the language to its recovery backup.');
                }
                $moved[$source] = $destination;
            }
            return $backup;
        } catch (Throwable $exception) {
            foreach (array_reverse($moved, true) as $source => $destination) {
                if (!rename($destination, $source)) {
                    $this->log('Language removal rollback failed; recover files from ' . $destination);
                }
            }
            throw $exception;
        } finally {
            $this->releaseMutationLock($lock);
        }
    }

    private function validatePackIdentity(LanguagePackInfo $pack, string $coreVersion, bool $allowIncomplete = false, bool $officialDownload = false): ?ValidationResult
    {
        if (
            !$this->policy->isSafeComponent($pack->getLanguage())
            || !$this->policy->isSafeComponent($pack->getCode())
            || !in_array($pack->getType(), ['core', 'module'], true)
            || !$this->policy->isSafeComponent($pack->getComponent())
            || ($pack->getType() === 'core' && $pack->getComponent() !== 'xoops')
            || 1 !== preg_match('/^[0-9]+\.[0-9]+(?:\.[0-9]+)*(?:[-.][A-Za-z0-9]+)*$/D', $coreVersion)
        ) {
            return ValidationResult::fail('Language pack identity or core version is invalid.');
        }
        if (!$pack->supportsVersion($coreVersion) && !($allowIncomplete && $pack->getType() === 'core'
            && preg_match('/^\d+\.\d+\.\d+(?:[-.][A-Za-z0-9]+)*$/D', $pack->getCoreVersion()) === 1
            && version_compare($pack->getCoreVersion(), $coreVersion, '<'))) {
            return ValidationResult::fail('Language pack targets a different component version.');
        }
        if ($officialDownload && !LanguagePackSecurityPolicy::isOfficialUrl($pack->getDownloadUrl(), $pack->getLanguage())) {
            return ValidationResult::fail('Package download must be an official XoopsLanguages release asset.');
        }
        if (!$pack->hasChecksum() && (!$officialDownload || $pack->getSha256() !== '' || $pack->getSignature() !== '')) {
            return ValidationResult::fail('Language pack manifest does not contain a valid SHA-256 checksum.');
        }
        $canonical = \Xmf\I18n\Locale\LocaleTag::normalize($pack->getCode());
        if (null === $canonical || $canonical !== $pack->getCode()) {
            return ValidationResult::fail('Language pack must use a canonical underscore locale tag.');
        }
        if (strlen($pack->getCode()) > 35) {
            return ValidationResult::fail('Language pack locale tag must not exceed 35 characters.');
        }
        if ($officialDownload && $pack->getSignature() === '') {
            return null;
        }
        $signature = base64_decode($pack->getSignature(), true);
        if (!$this->canVerifySignatures() || !is_string($signature) || strlen($signature) !== 64
            || !sodium_crypto_sign_verify_detached($signature, $pack->signaturePayload(), base64_decode($this->trustedPublicKey, true))) {
            return ValidationResult::fail('Language pack signature is invalid or no trusted signing key is configured.');
        }

        return null;
    }

    /**
     * A translation that earlier releases of the core contained, and that was not edited. The pack may
     * replace it; the usual backup is made.
     */
    private function isFormerCoreFile(string $relative, string $target): bool
    {
        $content = isset(self::FORMER_CORE_FILES[$relative]) ? file_get_contents($target) : false;

        return is_string($content) && in_array(
            hash('sha256', str_replace("\r\n", "\n", $content)),
            self::FORMER_CORE_FILES[$relative],
            true
        );
    }

    /**
     * Is the language itself on this site? Without its main files, its texts in the admin themes are
     * only leftovers: Alpha 1 and 2 did not remove them with the language. The pack may replace them;
     * the usual backup is made.
     */
    private function isLanguagePresent(LanguagePackInfo $pack): bool
    {
        return is_file($this->liveRoot . '/language/' . $pack->getLanguage() . '/global.php')
            || is_dir($this->liveRoot . '/locale/' . $pack->getCode());
    }

    /**
     * Texts for the installer or the upgrader, on a site that has removed it. Writing them would bring
     * the folder back, and with it the warning to delete it.
     */
    private function belongsToRemovedInstaller(string $relative): bool
    {
        $folder = strstr($relative, '/', true);

        return in_array($folder, ['install', 'upgrade'], true) && !is_file($this->liveRoot . '/' . $folder . '/index.php');
    }

    private function activateStage(
        string $stageDirectory,
        LanguagePackInfo $pack,
        string $archiveChecksum,
        array &$warnings,
        bool $preserveBundledThemes,
    ): ?string {
        $payloadRoot = $stageDirectory . '/htdocs';
        if (!is_dir($payloadRoot) || !$this->ensureDirectory($this->liveRoot)) {
            return 'Language-pack activation failed and was rolled back.';
        }

        $sources = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($payloadRoot, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $item) {
            if (!$item->isFile() || $item->isLink()) {
                return 'Language-pack activation failed and was rolled back.';
            }
            $relative = str_replace('\\', '/', substr($item->getPathname(), strlen($payloadRoot) + 1));
            if (!$this->policy->isAllowedLivePath($relative, $pack->getLanguage(), $pack->getCode())
                || ($pack->getType() === 'module' && !str_starts_with($relative, 'modules/' . $pack->getComponent() . '/'))
                || ($pack->getType() === 'core' && !$this->policy->isAllowedCorePath($relative, $pack->getLanguage(), $pack->getCode()))) {
                return 'Language-pack activation failed and was rolled back.';
            }
            if ($this->belongsToRemovedInstaller($relative)) {
                continue;
            }
            $sources[$relative] = $item->getPathname();
        }
        if ([] === $sources) {
            return 'Language-pack activation failed and was rolled back.';
        }

        $previous = $this->loadJournal($this->journalPath($pack->getLanguage(), $pack->getType(), $pack->getComponent()));
        $managed = null !== $previous && $previous['locale'] === $pack->getCode()
            ? $previous['files']
            : [];
        $conflicts = [];
        $leftoversOnly = $pack->getType() === 'core' && !$this->isLanguagePresent($pack);
        foreach ($sources as $relative => $source) {
            $target = $this->liveRoot . '/' . $relative;
            if (!file_exists($target)) {
                continue;
            }
            if (!is_file($target) || is_link($target)) {
                return 'Language-pack activation refused an unsafe existing target.';
            }
            $actualHash = hash_file('sha256', $target);
            $sourceHash = hash_file('sha256', $source);
            if (false === $actualHash || false === $sourceHash) {
                return 'Language-pack activation could not verify an existing target.';
            }
            if (hash_equals($sourceHash, $actualHash)) {
                continue;
            }
            if ($preserveBundledThemes && $pack->getType() === 'core' && str_starts_with($relative, 'themes/')
                && (!isset($managed[$relative]) || !hash_equals($managed[$relative], $actualHash))) {
                unset($sources[$relative]);
                $warnings[] = 'Preserved existing theme translation (not overwritten or managed by this pack): ' . $relative;
                continue;
            }
            if (!isset($managed[$relative]) && $this->isFormerCoreFile($relative, $target)) {
                continue;
            }
            if (!isset($managed[$relative]) && $leftoversOnly && str_starts_with($relative, 'modules/system/themes/')) {
                $warnings[] = 'Replaced a file left over from a removed language (backup kept): ' . $relative;
                continue;
            }
            if (!isset($managed[$relative])) {
                $conflicts[] = 'unmanaged existing file: ' . $relative;
            } elseif (!hash_equals($managed[$relative], $actualHash)) {
                $conflicts[] = 'locally modified file: ' . $relative;
            }
        }
        if ($conflicts !== []) {
            return "Language-pack activation refused conflicting files:\n\n- " . implode("\n- ", $conflicts)
                . "\n\nPreserve them with overrides or manual backups first.\nPaths are relative to the XOOPS web root.";
        }

        $transaction = $this->varRoot . '/language_manager/transactions/' . bin2hex(random_bytes(16));
        if (!$this->ensureDirectory($transaction . '/backup')) {
            return 'Language-pack activation failed and was rolled back.';
        }

        /** @var list<array{target:string,backup:?string}> $changes */
        $changes = [];
        $fileHashes = [];
        foreach ($sources as $relative => $source) {
            $target = $this->liveRoot . '/' . $relative;
            $parent = dirname($target);
            if (!$this->ensureDirectory($parent) || is_dir($target) || is_link($target)) {
                $this->rollback($changes);
                $this->removePrivateTree($transaction);
                return 'Language-pack activation failed and was rolled back.';
            }

            $backup = null;
            if (is_file($target)) {
                $backup = $transaction . '/backup/' . $relative;
                if (!$this->ensureDirectory(dirname($backup)) || !copy($target, $backup)) {
                    $this->rollback($changes);
                    $this->removePrivateTree($transaction);
                    return 'Language-pack activation failed and was rolled back.';
                }
            }
            $changes[] = ['target' => $target, 'backup' => $backup];

            $temporaryTarget = $parent . '/.' . basename($target) . '.xoops-language-' . bin2hex(random_bytes(8));
            if (!copy($source, $temporaryTarget)) {
                $this->rollback($changes);
                $this->removePrivateTree($transaction);
                return 'Language-pack activation failed and was rolled back.';
            }
            chmod($temporaryTarget, 0640);
            if (is_file($target) && !unlink($target)) {
                unlink($temporaryTarget);
                $this->rollback($changes);
                $this->removePrivateTree($transaction);
                return 'Language-pack activation failed and was rolled back.';
            }
            if (!rename($temporaryTarget, $target)) {
                if (is_file($temporaryTarget)) {
                    unlink($temporaryTarget);
                }
                $this->rollback($changes);
                $this->removePrivateTree($transaction);
                return 'Language-pack activation failed and was rolled back.';
            }
            $hash = hash_file('sha256', $target);
            if (false === $hash) {
                $this->rollback($changes);
                $this->removePrivateTree($transaction);
                return 'Language-pack activation failed and was rolled back.';
            }
            $fileHashes[$relative] = $hash;
            if (function_exists('opcache_invalidate')) {
                opcache_invalidate($target, true);
            }
        }

        $replaced = [];
        $written  = $fileHashes;
        $root     = str_replace('\\', '/', (string) realpath($this->liveRoot)) . '/';
        foreach (array_diff_key($managed, $written) as $relative => $hash) {
            $target = $this->liveRoot . '/' . $relative;
            if (
                !$this->policy->isAllowedLivePath($relative, $pack->getLanguage(), $pack->getCode())
                || !is_file($target) || is_link($target)
                || !str_starts_with(str_replace('\\', '/', (string) realpath($target)), $root) // behind a linked folder
            ) {
                continue;
            }
            $unchanged = hash_equals($hash, (string) hash_file('sha256', $target));
            if (!$this->isReplaced($relative, $pack, $written)) {
                // What an earlier pack wrote there stays on the receipt, so that it can still be removed.
                if ($unchanged) {
                    $fileHashes[$relative] = $hash;
                }
                continue;
            }
            if (!$unchanged) {
                $warnings[] = 'Kept an edited file whose texts the pack now has in another file: ' . $relative;
                continue;
            }
            $backup = $transaction . '/backup/' . $relative;
            if (!$this->ensureDirectory(dirname($backup)) || !copy($target, $backup)) {
                $this->rollback($changes);
                $this->removePrivateTree($transaction);
                return 'Language-pack activation failed and was rolled back.';
            }
            $replaced[$relative] = $target;
        }

        if (!$this->saveJournal($pack, $fileHashes, $transaction, $archiveChecksum)) {
            $this->rollback($changes);
            $this->removePrivateTree($transaction);
            return 'Language-pack activation failed and was rolled back.';
        }
        // After the receipt: a file that is left here by an interruption is not used, its array comes first.
        $left = [];
        foreach ($replaced as $relative => $target) {
            if (function_exists('opcache_invalidate')) {
                opcache_invalidate($target, true);
            }
            if (!unlink($target)) {
                $warnings[] = 'Could not remove a file that the array file of the pack replaces: ' . $relative;
                $left[$relative] = $managed[$relative];
            }
        }
        if ([] !== $left) {
            $this->saveJournal($pack, $fileHashes + $left, $transaction, $archiveChecksum); // the next update tries again
        }
        // Retain successful-update backups for administrator recovery, never under the public root.
        return null;
    }

    /**
     * Does the new pack have the texts of this file in another file?
     *
     * language/german/user.php belongs to locale/de/user.php. In a module, both belong to the group
     * "user" of the one file locale/de/texts.php. A pack can also change back in each direction.
     *
     * @param array<string,string> $written files of the new pack by path
     */
    private function isReplaced(string $relative, LanguagePackInfo $pack, array $written): bool
    {
        $pattern = '#^((?:.*/)?)(?:language/' . preg_quote($pack->getLanguage(), '#') . '|locale/' . preg_quote($pack->getCode(), '#') . ')/(.+)\.php$#D';
        if (1 !== preg_match($pattern, $relative, $match)) {
            return false;
        }
        $folder   = $match[1] . 'locale/' . $pack->getCode() . '/';
        $legacy   = $match[1] . 'language/' . $pack->getLanguage() . '/';
        $combined = $folder . XoopsLanguageCatalogs::COMBINED;
        if (isset($written[$folder . $match[2] . '.php']) || isset($written[$legacy . $match[2] . '.php'])) {
            return true;
        }
        if ($relative === $combined) {
            // A single array file comes before its group, so the file can stay for the other groups.
            // A define() file comes after it, so the old texts would win.
            $names  = $this->validator->combinedNames($this->liveRoot . '/' . $combined);
            $arrays = array_filter($names, static fn (string $name): bool => isset($written[$folder . $name . '.php']));
            $files  = array_filter($names, static fn (string $name): bool => isset($written[$legacy . $name . '.php']));

            return [] !== $files || ([] !== $names && count($arrays) === count($names));
        }

        // The pages read the one file only in a module.
        return str_starts_with($folder, 'modules/') && isset($written[$combined]) && in_array($match[2], $this->validator->combinedNames($this->liveRoot . '/' . $combined), true);
    }

    /** @param list<array{target:string,backup:?string}> $changes */
    private function rollback(array $changes): void
    {
        foreach (array_reverse($changes) as $change) {
            if (is_file($change['target']) || is_link($change['target'])) {
                unlink($change['target']);
            }
            if (null !== $change['backup'] && is_file($change['backup'])) {
                $this->ensureDirectory(dirname($change['target']));
                copy($change['backup'], $change['target']);
            }
            if (function_exists('opcache_invalidate')) {
                opcache_invalidate($change['target'], true);
            }
        }
    }

    /** @param array<string,string> $fileHashes */
    private function saveJournal(LanguagePackInfo $pack, array $fileHashes, string $transaction, string $archiveChecksum): bool
    {
        $journalPath = $this->journalPath($pack->getLanguage(), $pack->getType(), $pack->getComponent());
        $directory = dirname($journalPath);
        if (!$this->ensureDirectory($directory)) {
            return false;
        }
        $temporaryPath = $directory . '/.' . $pack->getLanguage() . '-' . bin2hex(random_bytes(8)) . '.tmp';
        try {
            $json = json_encode([
                'language' => $pack->getLanguage(),
                'locale' => $pack->getCode(),
                'nativeName' => $pack->getNativeName(),
                'englishName' => $pack->getName(),
                'direction' => $pack->isRtl() ? 'rtl' : 'ltr',
                'coreVersion' => $pack->getCoreVersion(),
                'type' => $pack->getType(),
                'component' => $pack->getComponent(),
                'revision' => $pack->getRevision(),
                'backupTransaction' => basename($transaction),
                'archiveSha256' => $archiveChecksum,
                'downloadUrl' => $pack->getDownloadUrl(),
                'updated' => $pack->getUpdated(),
                'coverage' => max(0, min(100, (int) round($pack->getCoverage()))),
                'files' => $fileHashes,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return false;
        }
        if (false === file_put_contents($temporaryPath, $json, LOCK_EX)) {
            return false;
        }
        if (is_file($journalPath) && !unlink($journalPath)) {
            unlink($temporaryPath);
            return false;
        }
        if (!rename($temporaryPath, $journalPath)) {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
            return false;
        }

        return true;
    }

    /** @return array{locale:string,files:array<string,string>}|null */
    private function loadJournal(string $journalPath): ?array
    {
        if (!is_file($journalPath) || is_link($journalPath)) {
            return null;
        }
        $json = file_get_contents($journalPath);
        if (false === $json) {
            return null;
        }
        try {
            $journal = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (!is_array($journal) || !is_string($journal['locale'] ?? null) || !is_array($journal['files'] ?? null)) {
            return null;
        }
        foreach ($journal['files'] as $path => $hash) {
            if (!is_string($path) || !is_string($hash) || 1 !== preg_match('/^[a-f0-9]{64}$/D', $hash)) {
                return null;
            }
        }

        return $journal;
    }

    private function journalPath(string $language, string $type = 'core', string $component = 'xoops'): string
    {
        return $this->varRoot . '/language_manager/files/'
            . ($type === 'module' ? 'modules/' . $component . '/' : '') . $language . '.json';
    }

    /** @return resource|false */
    private function acquireMutationLock()
    {
        $directory = $this->varRoot . '/language_manager';
        if (!$this->ensureDirectory($directory)) {
            return false;
        }
        $lock = fopen($directory . '/mutation.lock', 'c');
        if (false === $lock) {
            return false;
        }
        if (!flock($lock, LOCK_EX)) {
            fclose($lock);
            return false;
        }

        return $lock;
    }

    /** @param resource $lock */
    private function releaseMutationLock($lock): void
    {
        flock($lock, LOCK_UN);
        fclose($lock);
    }

    private function ensureDirectory(string $directory): bool
    {
        return is_dir($directory) || mkdir($directory, 0750, true);
    }

    private function removePrivateTree(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        $normalizedRoot = str_replace('\\', '/', $this->varRoot) . '/language_manager/';
        $normalizedDirectory = str_replace('\\', '/', $directory);
        if (!str_starts_with($normalizedDirectory . '/', $normalizedRoot)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isLink() || $item->isFile()) {
                unlink($item->getPathname());
                continue;
            }
            rmdir($item->getPathname());
        }
        rmdir($directory);
    }

    private function pruneEmptyParents(string $directory): void
    {
        $root = str_replace('\\', '/', $this->liveRoot);
        while (str_starts_with(str_replace('\\', '/', $directory) . '/', $root . '/') && $directory !== $this->liveRoot) {
            $entries = scandir($directory);
            if (false === $entries || count($entries) > 2 || !rmdir($directory)) {
                return;
            }
            $directory = dirname($directory);
        }
    }

    private function log(string $message): void
    {
        $directory = $this->varRoot . '/language_manager';
        if (!$this->ensureDirectory($directory)) {
            return;
        }
        file_put_contents(
            $directory . '/install.log',
            '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );
    }
}
