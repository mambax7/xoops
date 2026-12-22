<?php

// Prevent direct access
if (basename($_SERVER['SCRIPT_FILENAME']) === 'ComposerInfo.php') {
    http_response_code(403);
    exit('Access Denied');
}

require_once __DIR__ . '/ComposerUpdates.php';

class ComposerInfo
{
    /**
     * Assign the bundled packages, with the advisories that cover them, to the template.
     *
     * @param XoopsTpl      $xoopsTpl
     * @param callable|null $fetch    replaces the advisory request (tests); see ComposerAdvisories::forPackages()
     *
     * @return void
     */
    public static function getComposerInfo(XoopsTpl $xoopsTpl, ?callable $fetch = null)
    {
        global $xoopsLogger;

        try {
            $composerPackages = self::installedPackages();
            // Published advisories that cover an installed version (cached, see ComposerAdvisories)
            include_once __DIR__ . '/ComposerAdvisories.php';
            $check    = ComposerAdvisories::forPackages($composerPackages, $fetch);
            $updates  = ComposerUpdates::cached($composerPackages);
            $affected = 0;
            foreach ($composerPackages as $i => $package) {
                $composerPackages[$i]['advisories'] = $check['advisories'][$package['name']] ?? [];
                $composerPackages[$i]['newer'] = $updates['updates'][$package['name']] ?? '';
                $affected += [] === $composerPackages[$i]['advisories'] ? 0 : 1;
            }
            // Assign the $composerPackages array to the Smarty template
            xoops_loadLanguage('composer', 'system');
            $xoopsTpl->assign('composerPackages', $composerPackages);
            $xoopsTpl->assign('composerPackagesTemplate', __DIR__ . '/composer_packages.tpl');
            $xoopsTpl->assign('composerReleaseCheck', $updates);
            $xoopsTpl->assign('composerAdvisoriesAvailable', $check['available']);
            $xoopsTpl->assign('composerAdvisoriesAffected', $affected);
        } catch (Exception $e) {
            // Handle any exception and log the error using XOOPS Logger
            $xoopsLogger->handleError(E_USER_ERROR, $e->getMessage(), __FILE__, __LINE__);
            echo 'An error occurred. Please try again later.';
        }
    }

    /**
     * Check for newer releases of the packages installed on this site.
     *
     * @return array{complete: bool, updates: array<string, string>}
     * @throws \RuntimeException If installed package metadata is unreadable or has the wrong structure.
     * @throws \JsonException If installed package metadata is not valid JSON.
     */
    public static function refreshUpdates(): array
    {
        return ComposerUpdates::refresh(self::installedPackages());
    }

    private static function installedPackages(): array
    {
        // The local lockfile can predate a bundled vendor update.
        $installedFile = XOOPS_TRUST_PATH . '/vendor/composer/installed.json';
        set_error_handler(static fn(): bool => true, E_WARNING);
        try {
            $installedData = file_get_contents($installedFile);
        } finally {
            restore_error_handler();
        }
        if (false === $installedData) {
            throw new RuntimeException('Failed to read Composer installed.json.');
        }

        $data = json_decode($installedData, false, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data->packages ?? null)) {
            throw new RuntimeException('Composer installed.json has no package list.');
        }
        // A development install also lists the tools; show the runtime libraries only.
        $devPackages = array_flip(array_filter((array) ($data->{'dev-package-names'} ?? []), 'is_string'));
        $packages = [];
        foreach ($data->packages as $package) {
            if (!is_string($package->name ?? null) || !is_string($package->version ?? null)) {
                throw new RuntimeException('Composer installed.json contains invalid package metadata.');
            }
            if (!isset($devPackages[$package->name])) {
                $packages[] = ['name' => $package->name, 'version' => $package->version];
            }
        }

        return $packages;
    }
}
