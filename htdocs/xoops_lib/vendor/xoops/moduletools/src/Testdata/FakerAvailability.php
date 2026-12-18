<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Testdata;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

/**
 * Checks whether Faker and locale-specific Faker Text providers can be loaded cleanly.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */
final class FakerAvailability
{
    /** @var callable(class-string|string): bool */
    private $classExists;

    /**
     * @param null|callable(string): bool $classExists Optional class-loader probe for testing.
     */
    public function __construct(?callable $classExists = null)
    {
        $this->classExists = $classExists ?? \class_exists(...);
    }

    /**
     * Whether Faker can be loaded in the current PHP runtime. Never throws.
     */
    public static function isAvailable(): bool
    {
        return (new self())->isLoadable();
    }

    /**
     * Whether Faker ships a Text provider class for the given locale (e.g. en_US, ar_EG).
     * Never throws.
     */
    public static function supportsTextLocale(string $locale): bool
    {
        return (new self())->hasTextProvider($locale);
    }

    /**
     * Filter a XOOPS-language => Faker-locale map to only locales with their own Text provider.
     *
     * @param array<string, string> $localeMap
     *
     * @return array<string, string>
     */
    public static function supportedLocales(array $localeMap): array
    {
        return (new self())->filterSupportedLocales($localeMap);
    }

    /**
     * Instance form of {@see isAvailable()} for injectable callers and tests. Never throws.
     */
    public function isLoadable(): bool
    {
        return $this->probeClass(\Faker\Factory::class) && $this->probeClass(\Faker\Generator::class);
    }

    /**
     * Instance form of {@see supportsTextLocale()} for injectable callers and tests. Never throws.
     */
    public function hasTextProvider(string $locale): bool
    {
        if (1 !== \preg_match('/^[a-z]{2,3}_[A-Z]{2}$/D', $locale)) {
            return false;
        }
        if (!$this->isLoadable()) {
            return false;
        }

        return $this->probeClass('Faker\\Provider\\' . $locale . '\\Text');
    }

    /**
     * Instance form of {@see supportedLocales()} for injectable callers and tests.
     *
     * @param array<string, string> $localeMap
     *
     * @return array<string, string>
     */
    public function filterSupportedLocales(array $localeMap): array
    {
        $supported = [];
        foreach ($localeMap as $language => $locale) {
            if (!\is_string($language) || '' === $language || !\is_string($locale)) {
                continue;
            }
            if ($this->hasTextProvider($locale)) {
                $supported[$language] = $locale;
            }
        }

        return $supported;
    }

    private function probeClass(string $class): bool
    {
        try {
            return true === ($this->classExists)($class);
        } catch (\Throwable) {
            return false;
        }
    }
}
