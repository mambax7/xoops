<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal;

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

use Xmf\Yaml;
use Xoops\Helpers\Utility\Filesystem;

/**
 * @internal The client selects an id, never a filesystem path.
 * @phpstan-type Entry array{path: string, language: string, label: string, created: string, version: string, count: int, local: bool, fingerprint: string}
 */
final readonly class SampleSets
{
    private const INDEX_GUARD = "<?php\nhttp_response_code(404);\nexit;\n";

    public function __construct(private string $root, private string $receipts)
    {
        if (
            !PathContainment::isSafePath($root) || PathContainment::isLink($root)
            || (!is_dir($root) && (file_exists($root) || !is_dir(dirname($root)) || basename($root) !== 'testdata'))
        ) {
            throw new \RuntimeException('Invalid testdata directory.');
        }
    }

    /** @return array<string, Entry> */
    public function scan(): array
    {
        if (PathContainment::isLink($this->root)) {
            throw new \RuntimeException('Invalid testdata directory.');
        }
        if (!file_exists($this->root)) {
            return [];
        }
        $sets = [];
        foreach ($this->directories($this->root) as $language => $directory) {
            if (!is_string($language) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_-]*$/D', $language)) {
                continue;
            }
            $this->collect($sets, $directory, $language, $language);
        }

        return $sets;
    }

    /** @return array<int|string, string> */
    private function directories(string $parent): array
    {
        $paths = [];
        foreach (scandir($parent) ?: [] as $name) {
            $path = $parent . '/' . $name;
            if (
                !str_starts_with($name, '.') && !str_contains($name, '..') && !str_contains($name, '\\')
                && strtolower($name) !== 'uploads' && is_dir($path) && $this->safe($path)
            ) {
                $paths[$name] = $path;
            }
        }

        return $paths;
    }

    private function safe(string $path): bool
    {
        return !PathContainment::isLink($path) && Filesystem::isWithin($path, $this->root);
    }

    public static function writeIndexGuard(string $directory): void
    {
        $path = $directory . '/index.php';
        $file = @fopen($path, 'xb');
        if (false === $file) {
            if (!PathContainment::isLink($path) && self::isIndexGuard($path)) {
                return;
            }
            throw new \RuntimeException('Cannot create the sample export index guard.');
        }
        try {
            if (fwrite($file, self::INDEX_GUARD) !== strlen(self::INDEX_GUARD)) {
                throw new \RuntimeException('Cannot write the sample export index guard.');
            }
        } finally {
            fclose($file);
        }
    }

    private static function isIndexGuard(string $path): bool
    {
        return basename($path) === 'index.php' && is_file($path)
            && file_get_contents($path, false, null, 0, strlen(self::INDEX_GUARD) + 1) === self::INDEX_GUARD;
    }

    /** @return array<string, string> Actual file names keyed by table, preferring .yml over .yaml. */
    public static function fixtureFiles(string $directory): array
    {
        $files = [];
        foreach (scandir($directory) ?: [] as $name) {
            if (preg_match('/^(.+)\.(ya?ml)$/iD', $name, $match)) {
                $table = $match[1];
                if (!isset($files[$table]) || strtolower($match[2]) === 'yml') {
                    $files[$table] = $directory . '/' . $name;
                }
            }
        }

        return $files;
    }

    /** @param array<string, Entry> $sets */
    private function collect(array &$sets, string $path, string $id, string $language): void
    {
        foreach (scandir($path) ?: [] as $name) {
            if ('.' !== $name && '..' !== $name && !$this->safe($path . '/' . $name)) {
                return;
            }
        }
        $files = array_values(array_filter(self::fixtureFiles($path), is_file(...)));
        if ([] !== $files) {
            $manifest = $path . '/manifest.json';
            $raw = is_file($manifest) && filesize($manifest) <= 65536 ? (string) file_get_contents($manifest) : '';
            $meta = json_decode($raw, true);
            $created = is_string($meta['created'] ?? null) ? $meta['created'] : gmdate('Y-m-d\TH:i:s\Z', (int) filemtime($files[0]));
            $label = is_string($meta['label'] ?? null) ? trim($meta['label']) : '';
            $rows = $meta['rows'] ?? null;
            if (!is_array($rows) || [] === $rows || count(array_filter($rows, is_int(...))) !== count($rows)) {
                $rows = [];
                foreach ($files as $file) {
                    $data = filesize($file) <= 2097152 ? Yaml::readWrapped($file) : null;
                    $rows[] = is_array($data) ? count($data) : 0;
                }
            }
            $receipt = $this->receipt($id);
            $fingerprint = hash('sha256', $raw);
            $local = 1 === preg_match('~^[^/]+/Exports-\d{4}(?:-\d{2}){5}-[a-f0-9]{8}$~D', $id)
                && '' !== $raw && is_file($receipt) && !PathContainment::isLink($receipt)
                && hash_equals($fingerprint, (string) file_get_contents($receipt));
            if ('' === $label) {
                $label = str_starts_with(basename($path), 'Exports-') ? $created : basename($path);
            }
            $sets[$id] = [
                'path' => $path, 'language' => $language, 'created' => $created,
                'label' => $label,
                'version' => is_string($meta['module_version'] ?? null) ? $meta['module_version'] : '',
                'count' => (int) array_sum($rows), 'local' => $local, 'fingerprint' => $fingerprint,
            ];
        }
        foreach ($this->directories($path) as $name => $subdir) {
            $this->collect($sets, $subdir, $id . '/' . $name, $language);
        }
    }

    /** @return Entry */
    public function resolve(string $id): array
    {
        clearstatcache(true);
        if (str_contains($id, '..') || PathContainment::isLink($this->root)) {
            throw new \RuntimeException('Invalid sample data set.');
        }
        return $this->scan()[$id] ?? throw new \RuntimeException('Unknown sample data set.');
    }

    /** @param Entry $set */
    public function importFingerprint(array $set): string
    {
        $path = $set['path'];
        $files = [];
        foreach (self::fixtureFiles($path) as $file) {
            $files[basename($file)] = $this->checksum($file);
        }
        $uploads = [];
        if ($path !== $this->root . '/' . $set['language'] && is_dir($path . '/uploads')) {
            $this->validateAssets($path . '/uploads', '', $uploads);
        }
        $manifest = $path . '/manifest.json';
        $raw = is_file($manifest) ? file_get_contents($manifest) : '';
        if (false === $raw || !hash_equals($set['fingerprint'], hash('sha256', $raw))) {
            throw new \RuntimeException('The sample manifest changed or cannot be read.');
        }
        $meta = json_decode($raw, true);
        foreach (['checksums' => $files, 'uploads' => $uploads] as $key => $actual) {
            if (is_array($meta) && array_key_exists($key, $meta)) {
                $expected = $meta[$key];
                if (is_array($expected)) {
                    ksort($expected);
                    ksort($actual);
                }
                if ($expected !== $actual) {
                    throw new \RuntimeException('Sample files do not match the export manifest.');
                }
            }
        }

        return hash('sha256', serialize([$set['fingerprint'], $files, $uploads]));
    }

    private function checksum(string $file): string
    {
        if (!$this->safe($file) || !is_file($file) || false === ($hash = hash_file('sha256', $file))) {
            throw new \RuntimeException('Cannot verify a sample file.');
        }

        return $hash;
    }

    private function receipt(string $id): string
    {
        if (PathContainment::isLink($this->receipts)) {
            throw new \RuntimeException('Invalid local receipt directory.');
        }
        return $this->receipts . '/moduletools-' . hash('sha256', realpath($this->root) . '/' . $id) . '.sha256';
    }

    /**
     * Capture referenced uploads alongside the fixtures and return the manifest fingerprint.
     *
     * @param array<string, array<string, string>> $uploads Table => column => relative upload folder.
     */
    public function stageManifest(string $staging, string $label, string $version, array $uploads = []): string
    {
        $rows = [];
        $parent = dirname($staging);
        $language = basename($parent);
        // Some consumers create the language folder themselves before staging their first set.
        $entries = scandir($parent);
        if (is_array($entries) && [] === array_diff($entries, ['.', '..', basename($staging)])) {
            self::writeIndexGuard($parent);
        }
        self::writeIndexGuard($staging);
        $files = [];
        $checksums = [];
        foreach (scandir($staging) ?: [] as $name) {
            if (!str_ends_with($name, '.yml')) {
                continue;
            }
            $table = substr($name, 0, -4);
            $records = Yaml::readWrapped($staging . '/' . $name);
            if (!is_array($records)) {
                throw new \RuntimeException('Cannot count the exported rows.');
            }
            $rows[$table] = count($records);
            $checksums[$name] = hash_file('sha256', $staging . '/' . $name);
            foreach ($uploads[$table] ?? [] as $column => $folder) {
                foreach (array_unique(array_column($records, $column)) as $filename) {
                    if (is_string($filename) && '' !== $filename) {
                        $relative = ltrim($folder . '/' . $filename, '/');
                        $files[$relative] = $this->exportFile($relative, $staging);
                    }
                }
            }
        }
        $manifest = json_encode([
            'label' => trim($label), 'language' => $language, 'created' => gmdate('Y-m-d\TH:i:s\Z'),
            'module_version' => $version, 'rows' => $rows, 'uploads' => $files, 'checksums' => $checksums,
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
        if ([] === $rows || strlen($manifest) > 65536 || file_put_contents($staging . '/manifest.json', $manifest) !== strlen($manifest)) {
            throw new \RuntimeException('Cannot write the export manifest.');
        }
        return hash('sha256', $manifest);
    }

    /** Publish only once the read transaction or table locks have closed successfully. */
    public function publish(string $staging, string $published, string $fingerprint): void
    {
        $id = basename(dirname($published)) . '/' . basename($published);
        $receipt = $this->receipt($id);
        if (!is_dir($this->receipts) && !@mkdir($this->receipts, 0700) && !is_dir($this->receipts)) {
            throw new \RuntimeException('Cannot create the sample export receipt directory.');
        }
        if (PathContainment::isLink($this->receipts) || !Filesystem::isWithin($this->receipts, dirname($this->receipts))) {
            throw new \RuntimeException('Invalid local receipt directory.');
        }
        $handle = fopen($receipt, 'xb');
        if (!$handle) {
            throw new \RuntimeException('Cannot register the local export.');
        }
        try {
            try {
                if (fwrite($handle, $fingerprint) !== 64) {
                    throw new \RuntimeException('Cannot register the local export.');
                }
            } finally {
                fclose($handle);
            }
            if (!@rename($staging, $published)) {
                throw new \RuntimeException('Unable to publish the sample export.');
            }
        } catch (\Throwable $failure) {
            // The exclusive open above guarantees this attempt owns the receipt.
            if (!unlink($receipt)) {
                throw new \RuntimeException('Unable to remove the unfinished export receipt.', 0, $failure);
            }
            throw $failure;
        }
    }

    private function exportFile(string $relative, string $staging): string
    {
        $source = XOOPS_UPLOAD_PATH . '/' . basename(dirname($this->root));
        $file = $source . '/' . $relative;
        $target = $staging . '/uploads/' . $relative;
        $reason = match (true) {
            !Webmaster::isCurrentUser() => 'WEBMASTER',
            !self::validAsset($relative) => 'INVALID',
            !is_file($file) => 'MISSING',
            !Filesystem::isWithin($file, $source) => 'OUTSIDE',
            PathContainment::isLink($source), PathContainment::isLink($file) => 'LINK',
            !$this->safe($target) => 'TARGET',
            !$this->createUploadDirectory(dirname($target)) => 'FOLDER',
            false === ($hash = hash_file('sha256', $file)), !copy($file, $target) => 'COPY',
            $hash !== hash_file('sha256', $target), $hash !== hash_file('sha256', $file) => 'CHANGED',
            default => null,
        };
        if (null !== $reason) {
            $folder = 'uploads/' . basename(dirname($this->root)) . '/' . $relative;
            $message = sprintf(PackageLanguage::label('', 'EXPORT_UPLOAD_' . $reason), $folder);
            self::logUploadFailure($message, $file, $target);
            throw new \RuntimeException($message);
        }

        return $hash;
    }

    private function createUploadDirectory(string $directory): bool
    {
        if (is_dir($directory)) {
            return true;
        }
        if (!$this->createUploadDirectory(dirname($directory)) || !mkdir($directory, 0755)) {
            return false;
        }
        self::writeIndexGuard($directory);

        return true;
    }

    /** @legacy-global-accessor */
    private static function logUploadFailure(string $message, string $file, string $target): void
    {
        $logger = $GLOBALS['xoopsLogger'] ?? null;
        if (is_object($logger) && is_callable([$logger, 'addExtra'])) {
            // A file name comes from stored records. Keep it on one log line.
            $entry = preg_replace('/[\x00-\x1F\x7F]+/', ' ', "$message Source: $file. Destination: $target.");
            $logger->addExtra('ModuleTools sample export', (string) $entry);
        }
    }

    /** @return list<array{string, string}> */
    public function uploadPairs(string $directory): array
    {
        $source = $directory . '/uploads';
        if (!file_exists($source) && !PathContainment::isLink($source)) {
            return [];
        }
        if (!$this->safe($source) || !is_dir($source)) {
            throw new \RuntimeException('Unsafe upload directory.');
        }
        $this->validateAssets($source, '');
        $target = XOOPS_UPLOAD_PATH . '/' . basename(dirname($this->root));
        if (PathContainment::isLink($target) || !Filesystem::isWithin($target, XOOPS_UPLOAD_PATH)) {
            throw new \RuntimeException('Unsafe upload destination.');
        }

        return [[$source, $target]];
    }

    /** @param null|array<string, string> $hashes */
    private function validateAssets(string $source, string $prefix, ?array &$hashes = null): void
    {
        $directory = $source . '/' . $prefix;
        if (!$this->safe(rtrim($directory, '/')) || false === ($entries = scandir($directory))) {
            throw new \RuntimeException('Cannot inspect sample uploads.');
        }
        foreach ($entries as $name) {
            if ('.' === $name || '..' === $name) {
                continue;
            }
            $relative = $prefix . $name;
            $path = $source . '/' . $relative;
            if (!$this->safe($path)) {
                throw new \RuntimeException('Unsafe sample upload path.');
            }
            if (self::isIndexGuard($path)) {
                continue;
            }
            if (is_dir($path)) {
                $this->validateAssets($source, $relative . '/', $hashes);
            } elseif (!is_file($path) || !self::validAsset($relative)) {
                throw new \RuntimeException('Unexpected sample upload.');
            } elseif (null !== $hashes) {
                $hashes[$relative] = $this->checksum($path);
            }
        }
    }

    private static function validAsset(string $relative): bool
    {
        return 1 === preg_match('~^(?:[\w-]+/)*[\w -]+(?:\.[\w -]+)*\.(?:jpg|jpeg|png|webp|gif|pdf|txt|zip)$~iuD', $relative)
            && 0 === preg_match('~\.(?:php\d*|phtml|phar|cgi|pl|shtml)\.~i', $relative);
    }

    private function pendingPath(string $id): string
    {
        if (!preg_match('~^[a-zA-Z][a-zA-Z0-9_-]*/Exports-\d{4}(?:-\d{2}){5}-[a-f0-9]{8}$~D', $id)) {
            throw new \RuntimeException('Only a local export can be deleted.');
        }

        return $this->receipt($id) . '.deleting.' . str_replace('/', '.', $id);
    }

    /** @return array<string, string> Original set id to private receipt fingerprint. */
    public function pendingDeletions(): array
    {
        $pending = [];
        if (!is_dir($this->receipts) || PathContainment::isLink($this->receipts)) {
            return [];
        }
        foreach (scandir($this->receipts) ?: [] as $name) {
            if (!preg_match('/^moduletools-[a-f0-9]{64}\.sha256\.deleting\.([a-zA-Z][a-zA-Z0-9_-]*)\.(Exports-\d{4}(?:-\d{2}){5}-[a-f0-9]{8})$/D', $name, $match)) {
                continue;
            }
            $id = $match[1] . '/' . $match[2];
            $path = $this->receipts . '/' . $name;
            $receipt = $this->receipt($id);
            if (
                $this->pendingPath($id) !== $path || PathContainment::isLink($path) || !is_dir($path)
                || PathContainment::isLink($receipt) || !is_file($receipt)
            ) {
                continue;
            }
            $hash = (string) file_get_contents($receipt);
            if (preg_match('/^[a-f0-9]{64}$/D', $hash)) {
                $pending[$id] = $hash;
            }
        }

        return $pending;
    }

    /**
     * Inspect the entire tree before the first unlink. A receipt authenticates the manifest,
     * which identifies the original files, including every upload.
     */
    public function delete(string $id): void
    {
        $receipt = $this->receipt($id);
        $pending = $this->pendingPath($id);
        // Earlier exports staged without the ID can still be resumed by their original ID.
        if (!is_dir($pending) && is_dir($receipt . '.deleting')) {
            $pending = $receipt . '.deleting';
        }
        if (PathContainment::isLink($pending) || PathContainment::isLink($receipt)) {
            throw new \RuntimeException('Invalid export cleanup path.');
        }
        if (!is_dir($pending)) {
            $set = $this->resolve($id);
            if (!$set['local']) {
                throw new \RuntimeException('Only a local export can be deleted.');
            }
            $this->verifiedPaths($set['path'], $set['fingerprint'], true);
            if (!@rename($set['path'], $pending)) {
                throw new \RuntimeException('Cannot move the export to private storage. No files were removed.');
            }
        }

        if (!is_file($receipt) || !preg_match('/^[a-f0-9]{64}$/D', $fingerprint = (string) file_get_contents($receipt))) {
            throw new \RuntimeException('Invalid export receipt.');
        }
        $entries = scandir($pending);
        if (false === $entries) {
            throw new \RuntimeException('Cannot inspect the pending export.');
        }
        if (array_diff($entries, ['.', '..'])) {
            $paths = $this->verifiedPaths($pending, $fingerprint, false);
            foreach ($paths as $path) {
                if (
                    PathContainment::isLink($path) || !Filesystem::isWithin($path, $pending)
                    || !(is_dir($path) ? rmdir($path) : unlink($path))
                ) {
                    throw new \RuntimeException("Unable to finish deleting export $id. Retry cleanup after restoring access.");
                }
            }
        }
        if (!rmdir($pending) || !unlink($receipt)) {
            throw new \RuntimeException("Unable to finish removing export $id.");
        }
    }

    /** @return list<string> Delete the authenticated manifest last so cleanup can resume. */
    private function verifiedPaths(string $directory, string $fingerprint, bool $requireComplete): array
    {
        $manifest = $directory . '/manifest.json';
        if (
            PathContainment::isLink($manifest) || !is_file($manifest)
            || !hash_equals($fingerprint, (string) hash_file('sha256', $manifest))
        ) {
            throw new \RuntimeException('Invalid export manifest or receipt.');
        }
        $data = json_decode((string) file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR);
        $expected = ['manifest.json' => $fingerprint];
        foreach ($data['rows'] as $name => $count) {
            $expected[$name . '.yml'] = $data['checksums'][$name . '.yml'];
        }
        foreach ($data['uploads'] ?? [] as $name => $hash) {
            $expected['uploads/' . $name] = $hash;
        }
        $paths = [];
        $this->inspect($directory, '', $expected, $paths);
        if ($requireComplete && [] !== $expected) {
            throw new \RuntimeException('The export is incomplete.');
        }
        $paths[] = $manifest;

        return $paths;
    }

    /**
     * @param array<string, ?string> $expected
     * @param list<string> $paths
     */
    private function inspect(string $root, string $prefix, array &$expected, array &$paths): void
    {
        $entries = scandir($root . '/' . $prefix);
        if (false === $entries) {
            throw new \RuntimeException('Cannot inspect the export.');
        }
        foreach ($entries as $name) {
            if ('.' === $name || '..' === $name) {
                continue;
            }
            $relative = $prefix . $name;
            $path = $root . '/' . $relative;
            if (PathContainment::isLink($path) || !Filesystem::isWithin($path, $root)) {
                throw new \RuntimeException('Linked files and folders are not permitted.');
            }
            if (is_dir($path) && str_starts_with($relative . '/', 'uploads/')) {
                $this->inspect($root, $relative . '/', $expected, $paths);
            } elseif (is_file($path) && array_key_exists($relative, $expected)) {
                if (null !== $expected[$relative] && $expected[$relative] !== hash_file('sha256', $path)) {
                    throw new \RuntimeException('Unexpected export file contents.');
                }
                unset($expected[$relative]);
            } elseif (!self::isIndexGuard($path)) {
                throw new \RuntimeException('Unexpected entry in the export.');
            }
            if ('manifest.json' !== $relative) {
                $paths[] = $path;
            }
        }
    }
}
