<?php

declare(strict_types=1);

/**
 * Early-wizard adapter for the shared language-pack services; no database bootstrap.
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license GNU GPL 2.0 or later
 */
defined('XOOPS_ROOT_PATH') || exit('Restricted access');

final class InstallerLanguagePacks
{
    // Temporary testing exception. Empty this at release; stable versions also reject it automatically.
    public const TEST_CORE_VERSION = '2.7.1';

    private readonly LanguageManager $manager;
    private readonly LanguagePackInstaller $installer;

    public function __construct(
        private readonly string $liveRoot,
        private readonly string $privateRoot,
        private readonly string $version,
        ?LanguageManifestFetcher $fetcher = null,
        private readonly string $testVersion = self::TEST_CORE_VERSION,
    ) {
        require_once dirname(__DIR__, 2) . '/class/language/language_manager.php';
        $validator = new LanguagePackValidator();
        $this->installer = new LanguagePackInstaller($validator, liveRoot: $liveRoot, varRoot: $privateRoot);
        $this->manager = new LanguageManager($fetcher ?? new LanguageManifestFetcher($privateRoot . '/cache'), $validator, $this->installer);
    }

    /** Offline discovery must work even before Composer/XMF can be loaded. */
    public static function localLanguages(string $liveRoot): array
    {
        $directory = $liveRoot . '/install/language';
        if (!is_dir($directory)) {
            return [];
        }
        $languages = [];
        foreach (new DirectoryIterator($directory) as $entry) {
            $name = $entry->getFilename();
            if ($entry->isDir() && !$entry->isLink() && preg_match('/^[a-zA-Z0-9_-]+$/D', $name) === 1
                && is_readable($entry->getPathname() . '/install.php') && !is_link($entry->getPathname() . '/install.php')) {
                $languages[] = $name;
            }
        }
        sort($languages, SORT_STRING);
        return $languages;
    }

    /** Reuse the official directory, excluding copied as well as manager-installed languages. */
    public function directory(): array
    {
        $local = self::localLanguages($this->liveRoot);
        return array_values(array_filter($this->manager->availableLanguages(), static fn (array $entry): bool => !in_array($entry['language'], $local, true)));
    }

    /** @throws InvalidArgumentException|RuntimeException */
    public function preview(string $language): ?array
    {
        $pack = $this->resolve($language);
        return $pack === null ? null : ['language' => $language, 'name' => $pack->getName(),
            'nativeName' => $pack->getNativeName(), 'code' => $pack->getCode(), 'version' => $pack->getCoreVersion(),
            'older' => $pack->getCoreVersion() !== $this->version];
    }

    /** Re-resolve on submission: the browser never supplies a URL or target version. */
    public function install(string $language, bool $acceptOlder): ValidationResult
    {
        $pack = $this->resolve($language);
        if ($pack === null) {
            return ValidationResult::fail('No matching, not-yet-installed Core language pack is available.');
        }
        $older = $pack->getCoreVersion() !== $this->version;
        if ($older && !$acceptOlder) {
            return ValidationResult::fail('Explicit acceptance of the older testing pack is required.');
        }
        return $this->installer->install($pack, $this->version,
            fn (): bool => !in_array($language, self::localLanguages($this->liveRoot), true), $older && $acceptOlder);
    }

    private function resolve(string $language): ?LanguagePackInfo
    {
        if (in_array($language, self::localLanguages($this->liveRoot), true)) {
            return null;
        }
        $component = ['type' => 'core', 'component' => 'xoops', 'version' => $this->version];
        $pack = $this->manager->getComponentPacks($language, [$component], exactVersionOnly: true)[0]['pack'];
        if ($pack === null && $this->testVersion === '2.7.1'
            && preg_match('/^2\.8\.\d+-(?:alpha|beta|rc)\d*$/iD', $this->version) === 1) {
            $component['version'] = $this->testVersion;
            $pack = $this->manager->getComponentPacks($language, [$component], exactVersionOnly: true)[0]['pack'];
        }
        return $pack;
    }

    public static function token(array &$session): string
    {
        if (!isset($session['language_pack_token']) || !is_string($session['language_pack_token'])) {
            $session['language_pack_token'] = bin2hex(random_bytes(32));
        }
        return $session['language_pack_token'];
    }

    public static function validToken(array $session, mixed $submitted): bool
    {
        return is_string($submitted) && $submitted !== '' && is_string($session['language_pack_token'] ?? null)
            && hash_equals($session['language_pack_token'], $submitted);
    }

    /** Site-scoped private staging: all wizard sessions must share the service's mutation lock. */
    public static function privateRoot(array &$session, string $liveRoot): string
    {
        $parent = realpath(sys_get_temp_dir());
        if ($parent === false) {
            throw new RuntimeException('A private temporary directory is required for language downloads.');
        }
        self::assertPrivate($parent, $liveRoot);
        $siteRoot = realpath($liveRoot);
        $siteKey = str_replace('\\', '/', $siteRoot);
        if (DIRECTORY_SEPARATOR === '\\') {
            $siteKey = strtolower($siteKey);
        }
        $path = $parent . '/xoops-install-languages-' . substr(hash('sha256', $siteKey), 0, 32);
        if (!isset($session['language_pack_workspace'])) {
            if (!file_exists($path) && !mkdir($path, 0700) && !is_dir($path)) {
                throw new RuntimeException('Could not create private language staging.');
            }
            $session['language_pack_workspace'] = ['path' => $path, 'root' => $siteRoot];
        }
        $workspace = $session['language_pack_workspace'];
        if (!is_array($workspace) || ($workspace['root'] ?? null) !== realpath($liveRoot)
            || ($workspace['path'] ?? null) !== $path || is_link($workspace['path'])
            || realpath(dirname($workspace['path'])) !== $parent || !is_dir($workspace['path'])
            || preg_match('/^xoops-install-languages-[a-f0-9]{32}$/D', basename($workspace['path'])) !== 1) {
            throw new RuntimeException('The installer language workspace is unavailable. Restart language selection.');
        }
        self::assertPrivate($workspace['path'], $liveRoot);
        if (DIRECTORY_SEPARATOR !== '\\') {
            $permissions = fileperms($workspace['path']);
            if ($permissions === false || ($permissions & 0077) !== 0
                || !is_readable($workspace['path']) || !is_writable($workspace['path'])
                || (function_exists('posix_geteuid') && fileowner($workspace['path']) !== posix_geteuid())) {
                throw new RuntimeException('The installer language workspace must be owned by the PHP user with private (0700) permissions.');
            }
        }
        return $workspace['path'];
    }

    /** Copy receipts AND rollback data across volumes. Existing differing files are never overwritten. */
    public static function adopt(string $sourceRoot, string $dataRoot, string $liveRoot): void
    {
        self::assertPrivate($sourceRoot, $liveRoot);
        $source = \Xmf\I18n\Security\PathGuard::resolve($sourceRoot, 'language_manager');
        if (!is_dir($source)) {
            return;
        }
        $lockPath = \Xmf\I18n\Security\PathGuard::resolveTarget($sourceRoot, 'language_manager/mutation.lock');
        if (is_link($lockPath) || ($lock = fopen($lockPath, 'c')) === false) {
            throw new RuntimeException('Could not lock the installer language receipts.');
        }
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('Could not lock the installer language receipts.');
            }
            // Browsing or a failed download creates no installed state to carry forward.
            if ((glob($source . '/files/*.json') ?: []) === []) {
                return;
            }
            self::assertPrivate($dataRoot, $liveRoot);
            self::copyState($sourceRoot, $dataRoot, $source);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private static function copyState(string $sourceRoot, string $dataRoot, string $source): void
    {
        $copies = [];
        $entries = new AppendIterator();
        // Do not even traverse transient directories: downloads/extraction run outside the mutation lock.
        foreach (['files', 'transactions'] as $kind) {
            $directory = \Xmf\I18n\Security\PathGuard::resolveTarget($sourceRoot, 'language_manager/' . $kind);
            if (is_link($directory)) {
                throw new RuntimeException('Unsafe language receipt or recovery directory.');
            }
            if (is_dir($directory)) {
                $entries->append(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)));
            }
        }
        foreach ($entries as $entry) {
            $relative = 'language_manager/' . str_replace('\\', '/', substr($entry->getPathname(), strlen($source) + 1));
            if (!$entry->isFile() || $entry->isLink()) {
                throw new RuntimeException('Unsafe language receipt or recovery path.');
            }
            $from = \Xmf\I18n\Security\PathGuard::resolve($sourceRoot, $relative);
            $to = \Xmf\I18n\Security\PathGuard::resolveTarget($dataRoot, $relative);
            if (file_exists($to)) {
                if (!is_file($to) || is_link($to) || hash_file('sha256', $from) !== hash_file('sha256', $to)) {
                    throw new RuntimeException('Existing language-manager data conflicts with installer receipts: ' . $relative);
                }
                continue;
            }
            $copies[$to] = $from;
        }
        $created = [];
        try {
            foreach ($copies as $to => $from) {
                if (!is_dir(dirname($to)) && !mkdir(dirname($to), 0700, true)) {
                    throw new RuntimeException('Could not create the private language receipt directory.');
                }
                $out = fopen($to, 'xb');
                if ($out === false) {
                    throw new RuntimeException('Could not preserve language receipts in the selected data directory.');
                }
                $created[] = $to;
                try {
                    $in = fopen($from, 'rb');
                    if ($in === false) {
                        throw new RuntimeException('Could not read the private language recovery data.');
                    }
                    try {
                        if (stream_copy_to_stream($in, $out) !== filesize($from)) {
                            throw new RuntimeException('Incomplete language recovery data copy.');
                        }
                    } finally {
                        fclose($in);
                    }
                } finally {
                    fclose($out);
                }
                if (hash_file('sha256', $from) !== hash_file('sha256', $to)) {
                    throw new RuntimeException('Language recovery data verification failed.');
                }
            }
        } catch (Throwable $exception) {
            foreach (array_reverse($created) as $path) {
                unlink($path);
            }
            throw $exception;
        }
    }

    private static function assertPrivate(string $path, string $liveRoot): void
    {
        $real = realpath($path);
        $live = realpath($liveRoot);
        if ($real === false || $live === false || !is_dir($real) || is_link($path)) {
            throw new RuntimeException('The language-pack private directory is unavailable.');
        }
        $real = strtolower(str_replace('\\', '/', $real));
        $live = strtolower(str_replace('\\', '/', $live));
        if ($real === $live || str_starts_with($real . '/', $live . '/')) {
            throw new RuntimeException('Language receipts and staging require a data directory outside the public document root.');
        }
    }
}
