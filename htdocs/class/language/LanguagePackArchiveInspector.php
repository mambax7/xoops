<?php

declare(strict_types=1);

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/**
 * Validates and streams an untrusted language-pack archive into a private staging directory.
 */
final class LanguagePackArchiveInspector
{
    public function __construct(private readonly LanguagePackSecurityPolicy $policy)
    {
    }

    /**
     * Inspect every entry before writing any entry, then extract only the approved plan.
     */
    public function extract(string $zipPath, string $stageDirectory, string $language, string $locale): ValidationResult
    {
        if (!class_exists(ZipArchive::class)) {
            return ValidationResult::fail('ZipArchive is required to install language packs.');
        }
        if (!$this->policy->isSafeComponent($language) || !$this->policy->isSafeComponent($locale)) {
            return ValidationResult::fail('Language pack identity is invalid.');
        }
        if (!is_file($zipPath) || filesize($zipPath) > LanguagePackSecurityPolicy::MAX_ARCHIVE_BYTES) {
            return ValidationResult::fail('Language pack archive is missing or exceeds the compressed-size limit.');
        }

        $zip = new ZipArchive();
        if (true !== $zip->open($zipPath)) {
            return ValidationResult::fail('Language pack archive is not a readable ZIP file.');
        }

        try {
            $plan = $this->buildExtractionPlan($zip, $language, $locale);
            if ($plan instanceof ValidationResult) {
                return $plan;
            }
            if (is_dir($stageDirectory) || is_file($stageDirectory)) {
                return ValidationResult::fail('Language pack staging destination already exists.');
            }
            if (!mkdir($stageDirectory, 0750, true)) {
                return ValidationResult::fail('Language pack staging destination could not be created.');
            }

            foreach ($plan as $entry) {
                $target = $stageDirectory . '/htdocs/' . $entry['relative'];
                $parent = dirname($target);
                if (!is_dir($parent) && !mkdir($parent, 0750, true)) {
                    return ValidationResult::fail('A language pack staging directory could not be created.');
                }

                $input = $zip->getStream($entry['name']);
                if (false === $input) {
                    return ValidationResult::fail('A language pack archive entry could not be read.');
                }
                $output = fopen($target, 'xb');
                if (false === $output) {
                    fclose($input);
                    return ValidationResult::fail('A language pack staging file could not be created.');
                }
                $written = stream_copy_to_stream($input, $output, LanguagePackSecurityPolicy::MAX_FILE_BYTES + 1);
                fclose($input);
                fclose($output);
                if (false === $written || $written !== $entry['size']) {
                    return ValidationResult::fail('A language pack archive entry changed while being extracted.');
                }
                chmod($target, 0640);
            }
        } finally {
            $zip->close();
        }

        return ValidationResult::pass();
    }

    /**
     * @return list<array{name:string,relative:string,size:int}>|ValidationResult
     */
    private function buildExtractionPlan(ZipArchive $zip, string $language, string $locale): array|ValidationResult
    {
        if ($zip->numFiles < 1 || $zip->numFiles > LanguagePackSecurityPolicy::MAX_ENTRIES) {
            return ValidationResult::fail('Language pack archive has an invalid entry count.');
        }

        $plan = [];
        $expandedBytes = 0;
        $seen = [];
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = $zip->getNameIndex($index);
            $stat = $zip->statIndex($index);
            if (false === $name || false === $stat) {
                return ValidationResult::fail('Language pack archive metadata is unreadable.');
            }

            $normalized = $this->policy->normalizeArchivePath($name);
            if (null === $normalized) {
                return ValidationResult::fail('Language pack archive contains an unsafe path.');
            }
            if ($this->isSymbolicLink($zip, $index)) {
                return ValidationResult::fail('Language pack archive contains a symbolic link.');
            }
            // Directories carry no payload and are never extracted independently.
            if (str_ends_with($normalized, '/')) {
                continue;
            }

            $relative = $this->relativeToHtdocs($normalized);
            // Official Core releases ship upgrade alongside htdocs. Keep writes inside the live root.
            if ($relative === null && str_starts_with($normalized, 'upgrade/language/' . $language . '/')) {
                $relative = $normalized;
            }
            if (null === $relative) {
                return ValidationResult::fail('Language pack archive contains a file outside its htdocs payload: ' . $normalized);
            }
            if ('' === $relative || str_ends_with($relative, '/')) {
                continue;
            }
            // Known published Core layouts; normalize only within the selected language's roots.
            $originalRelative = $relative;
            if ($language === 'brazilian' && $relative === 'class/xoopseditor/tinymce5/brazilian.php') {
                $relative = 'class/xoopseditor/tinymce5/language/brazilian.php';
            }
            if ($language === 'croatian' && str_starts_with($relative, 'install/language/hrvatski/')) {
                $relative = 'install/language/croatian/' . substr($relative, strlen('install/language/hrvatski/'));
            }
            if ($this->policy->isBundledCoreFile($relative)) {
                continue;
            }
            if (!$this->policy->isAllowedLivePath($relative, $language, $locale)) {
                return ValidationResult::fail('Language pack archive contains an unapproved destination: ' . $relative);
            }

            $size = (int) ($stat['size'] ?? -1);
            $compressedSize = (int) ($stat['comp_size'] ?? -1);
            if ($size < 0 || $size > LanguagePackSecurityPolicy::MAX_FILE_BYTES || $compressedSize < 0) {
                return ValidationResult::fail('Language pack archive contains an oversized or invalid entry.');
            }
            if ($size > 0 && 0 === $compressedSize) {
                return ValidationResult::fail('Language pack archive contains an invalid compressed entry.');
            }
            if ($compressedSize > 0 && ($size / $compressedSize) > LanguagePackSecurityPolicy::MAX_COMPRESSION_RATIO) {
                return ValidationResult::fail('Language pack archive exceeds the compression-ratio limit.');
            }

            $expandedBytes += $size;
            if ($expandedBytes > LanguagePackSecurityPolicy::MAX_EXPANDED_BYTES) {
                return ValidationResult::fail('Language pack archive exceeds the expanded-size limit.');
            }

            // Some official ZIPs also contain the correctly placed file. Prefer that copy;
            // it is independently validated, and ordinary path collisions still fail below.
            if ($relative !== $originalRelative
                && $zip->locateName(substr($normalized, 0, strlen($normalized) - strlen($originalRelative)) . $relative) !== false) {
                continue;
            }

            $collisionKey = strtolower($relative);
            if (isset($seen[$collisionKey])) {
                return ValidationResult::fail('Language pack archive contains duplicate or case-colliding paths.');
            }
            $seen[$collisionKey] = true;
            $plan[] = ['name' => $name, 'relative' => $relative, 'size' => $size];
        }

        return [] === $plan
            ? ValidationResult::fail('Language pack archive contains no installable files.')
            : $plan;
    }

    private function relativeToHtdocs(string $path): ?string
    {
        $trimmed = rtrim($path, '/');
        $segments = explode('/', $trimmed);
        $htdocsIndex = array_search('htdocs', $segments, true);
        if (false === $htdocsIndex || $htdocsIndex > 1) {
            return null;
        }

        return implode('/', array_slice($segments, $htdocsIndex + 1)) . (str_ends_with($path, '/') ? '/' : '');
    }

    private function isSymbolicLink(ZipArchive $zip, int $index): bool
    {
        $operatingSystem = 0;
        $attributes = 0;
        if (!$zip->getExternalAttributesIndex($index, $operatingSystem, $attributes)) {
            return false;
        }

        return 0120000 === (($attributes >> 16) & 0170000);
    }
}
