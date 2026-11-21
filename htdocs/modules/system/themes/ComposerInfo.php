<?php

// Prevent direct access
if (basename($_SERVER['SCRIPT_FILENAME']) === 'ComposerInfo.php') {
    header('HTTP/1.0 403 Forbidden');
    exit('Access Denied');
}

class ComposerInfo
{
    public static function getComposerInfo(XoopsTpl $xoopsTpl)
    {
        global $xoopsLogger;

        try {
            // Composer's own record of what is installed. It exists wherever vendor does;
            // a release ZIP has no composer.lock, and a checkout keeps the lock outside htdocs.
            $packages = self::readInstalledPackages(XOOPS_TRUST_PATH . '/vendor/composer/installed.json');
            // Extract package name and version
            $composerPackages = self::extractPackageNamesAndVersions($packages);
            // Assign the $composerPackages array to the Smarty template
            $xoopsTpl->assign('composerPackages', $composerPackages);
        } catch (Exception $e) {
            // Handle any exception and log the error using XOOPS Logger
            $xoopsLogger->handleError(E_USER_ERROR, $e->getMessage(), __FILE__, __LINE__);
            echo 'An error occurred. Please try again later.';
        }
    }

    // Read the installed runtime packages from vendor/composer/installed.json
    private static function readInstalledPackages(string $installedFile): array
    {
        if (!is_file($installedFile)) {
            throw new InvalidArgumentException('Failed to read the file: ' . $installedFile);
        }

        $installedData = file_get_contents($installedFile);

        if ($installedData === false) {
            throw new RuntimeException('Failed to read the file: ' . $installedFile);
        }

        $composerData = json_decode($installedData, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new JsonException('Failed to decode JSON data: ' . json_last_error_msg());
        }

        // A development install also lists the tools; show the runtime libraries only.
        $devPackages = array_flip($composerData['dev-package-names'] ?? []);

        return array_values(array_filter(
            $composerData['packages'] ?? [],
            static fn(array $package): bool => !isset($devPackages[$package['name']]),
        ));
    }

    // Function to extract package name and version (using array_map for optimization)
    private static function extractPackageNamesAndVersions(array $packages): array
    {
        return array_map(
            static fn($package) => [
                'name'    => $package['name'],
                'version' => $package['version'],
            ],
            $packages,
        );
    }
}
