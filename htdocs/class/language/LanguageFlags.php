<?php

declare(strict_types=1);

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/**
 * Local flag choices shared by language administration and the switcher.
 * @copyright XOOPS Project (https://xoops.org)
 * @license GNU General Public License 2 (GPL2)
 */
final class LanguageFlags
{
    /** Resolve a display preference without changing the locale or writing registry data. */
    public static function resolve(string $tag, string $folder, string $stored, array $available): string
    {
        if ($stored !== '') {
            return isset($available[$stored]) ? $stored : '';
        }
        $tag = strtolower(str_replace('-', '_', $tag));
        if ($tag === '' || str_starts_with($tag, 'x_')) {
            $aliases = ['gujarati' => 'gu', 'malaysian' => 'ms', 'urdu' => 'ur', 'bosnian' => 'bs', 'brazilian' => 'pt_BR'];
            $tag = strtolower($aliases[strtolower($folder)] ?? \Xmf\I18n\Locale\LegacyCodes::toTag($folder) ?? '');
        }
        // These are editable presentation defaults: countries do not uniquely identify languages.
        $defaults = [
            'af' => 'za', 'am' => 'et', 'ar' => 'sa', 'az' => 'az', 'be' => 'by',
            'bg' => 'bg', 'bn' => 'bd', 'bs' => 'ba', 'ca' => 'catalonia', 'cs' => 'cz',
            'cy' => 'gb', 'da' => 'dk', 'de' => 'de', 'el' => 'gr', 'en' => 'us',
            'es' => 'es', 'et' => 'ee', 'eu' => 'es', 'fa' => 'ir', 'fi' => 'fi',
            'fil' => 'ph', 'fr' => 'fr', 'ga' => 'ie', 'gl' => 'galicia', 'gu' => 'in',
            'he' => 'il', 'hi' => 'in', 'hr' => 'hr', 'hu' => 'hu', 'id' => 'id',
            'is' => 'is', 'it' => 'it', 'ja' => 'jp', 'kk' => 'kz', 'km' => 'kh',
            'kn' => 'in', 'ko' => 'kr', 'lo' => 'la', 'lt' => 'lt', 'lv' => 'lv',
            'mk' => 'mk', 'ml' => 'in', 'mn' => 'mn', 'mr' => 'in', 'ms' => 'my',
            'nb' => 'no', 'nl' => 'nl', 'nn' => 'no', 'no' => 'no', 'pa' => 'in',
            'pl' => 'pl', 'pt' => 'pt', 'ro' => 'ro', 'ru' => 'ru', 'sk' => 'sk',
            'sl' => 'si', 'sr' => 'rs', 'sv' => 'se', 'sw' => 'tz', 'ta' => 'in',
            'te' => 'in', 'th' => 'th', 'tl' => 'ph', 'tr' => 'tr', 'uk' => 'ua',
            'ur' => 'pk', 'uz' => 'uz', 'vi' => 'vn', 'zh' => 'cn',
        ];
        $countries = [
            'ar' => 'Argentina', 'at' => 'Austria', 'au' => 'Australia', 'az' => 'Azerbaijan',
            'ba' => 'Bosnia-and-Herzegovina', 'bd' => 'Bangladesh', 'be' => 'Belgium',
            'bg' => 'Bulgaria', 'br' => 'Brazil', 'by' => 'Belarus', 'ca' => 'Canada',
            'ch' => 'Switzerland', 'cn' => 'China', 'cz' => 'Czech-Republic', 'de' => 'Germany',
            'dk' => 'Denmark', 'ee' => 'Estonia', 'es' => 'Spain', 'et' => 'Ethiopia',
            'fi' => 'Finland', 'fr' => 'France', 'gb' => 'United-Kingdom', 'gr' => 'Greece',
            'hr' => 'Croatia', 'hu' => 'Hungary', 'id' => 'Indonesia', 'ie' => 'Ireland',
            'il' => 'Israel', 'in' => 'India', 'ir' => 'Iran', 'is' => 'Iceland', 'it' => 'Italy',
            'jp' => 'Japan', 'kh' => 'Cambodia', 'kr' => 'South-Korea', 'kz' => 'Kazakhstan',
            'la' => 'Laos', 'lt' => 'Lithuania', 'lv' => 'Latvia', 'mk' => 'Macedonia',
            'mn' => 'Mongolia', 'mx' => 'Mexico', 'my' => 'Malaysia', 'nl' => 'Netherlands',
            'no' => 'Norway', 'nz' => 'New-Zealand', 'ph' => 'Philippines', 'pk' => 'Pakistan',
            'pl' => 'Poland', 'pt' => 'Portugal', 'ro' => 'Romania', 'rs' => 'Serbia',
            'ru' => 'Russia', 'sa' => 'Saudi-Arabia', 'se' => 'Sweden', 'si' => 'Slovenia',
            'sk' => 'Slovakia', 'th' => 'Thailand', 'tr' => 'Turkey', 'tw' => 'Taiwan',
            'tz' => 'Tanzania', 'ua' => 'Ukraine', 'us' => 'United-States', 'uz' => 'Uzbekistan',
            'vn' => 'Vietnam', 'za' => 'South-Africa',
            // Regions with a language of their own
            'catalonia' => 'Catalonia', 'galicia' => 'Galicia',
        ];
        $parts = explode('_', $tag);
        $country = $parts[0] === 'zh' && in_array('hant', $parts, true) ? 'tw' : ($defaults[$parts[0]] ?? '');
        foreach (array_slice($parts, 1) as $part) {
            // A region's own flag also stands for ca_ES and gl_ES.
            if (strlen($part) === 2 && strlen($country) <= 2 && isset($countries[$part], $available[$countries[$part] . '.png'])) {
                $country = $part;
                break;
            }
        }
        $file = isset($countries[$country]) ? $countries[$country] . '.png' : '';
        return isset($available[$file]) ? $file : '';
    }

    /** @return array<string,string> Filename => display name; never accepts uploads or remote URLs. */
    public static function available(string $root): array
    {
        $directory = $root . '/images/flags';
        if (!is_dir($directory) || is_link($directory)) {
            return [];
        }
        $flags = [];
        foreach (glob($directory . '/*') ?: [] as $path) {
            $name = basename($path);
            if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9 _.-]*\.png$/iD', $name)
                || !is_file($path) || is_link($path) || !is_readable($path) || filesize($path) > 262144) {
                continue;
            }
            $size = @getimagesize($path);
            if ($size === false || $size[2] !== IMAGETYPE_PNG || $size[0] > 512 || $size[1] > 512) {
                continue;
            }
            $flags[$name] = str_replace('_', ' ', pathinfo($name, PATHINFO_FILENAME));
        }
        natcasesort($flags);
        return $flags;
    }
}
