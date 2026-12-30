<?php

/**
 * The line icons of the admin theme Modern, as one inline SVG sprite.
 *
 * @copyright   (c) 2000-2026 XOOPS Project (www.xoops.org)
 * @license     GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
class ModernIcons
{
    private const PATHS = [
        'home'     => 'M4 11l8-7 8 7v9H4zM10 20v-6h4v6',
        'search'   => 'M11 4a7 7 0 100 14 7 7 0 000-14M20 20l-4-4',
        'plus'     => 'M12 5v14M5 12h14',
        'menu'     => 'M4 7h16M4 12h16M4 17h16',
        'chevron'  => 'M9 6l6 6-6 6',
        'pin'      => 'M9 4h6l-1 6 3 3v2H7v-2l3-3zM12 15v5',
        'close'    => 'M6 6l12 12M18 6L6 18',
        'sun'      => 'M12 8a4 4 0 100 8 4 4 0 000-8M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.500 1.500M17.500 17.500L19 19M19 5l-1.500 1.500M6.500 17.500L5 19',
        'half'     => 'M12 4a8 8 0 100 16 8 8 0 000-16M12 4v16M15 5v14M18 7v10',
        'moon'     => 'M20 14A8 8 0 1110 4a6.500 6.500 0 0010 10z',
        'exit'     => 'M10 4H5v16h5M14 8l4 4-4 4M18 12H9',
        'eye'      => 'M3 12s3-6 9-6 9 6 9 6-3 6-9 6-9-6-9-6zM12 9.500a2.500 2.500 0 100 5 2.500 2.500 0 000-5',
        'panel'    => 'M4 5h16v14H4zM9 5v14',
        'palette'  => 'M12 4a8 8 0 100 16c1.500 0 2-1 1.500-2.200-.6-1.500.5-2.800 2-2.800H18a2 2 0 002-2c0-5-4-9-8-9zM8 12h.01M10 8h.01M15 8h.01',
        'user'     => 'M12 11a3.500 3.500 0 100-7 3.500 3.500 0 000 7M5 20c0-4 3-6 7-6s7 2 7 6',
        'users'    => 'M9 11a3 3 0 100-6 3 3 0 000 6M3 20c0-4 3-6 6-6s6 2 6 6M16 5a3 3 0 010 6M18 14c2 1 3 3 3 6',
        'smile'    => 'M12 4a8 8 0 100 16 8 8 0 000-16M9 10h.01M15 10h.01M8.500 14c1 1.500 2 2 3.500 2s2.500-.5 3.500-2',
        'megaphone' => 'M4 10v4h3l8 4V6l-8 4zM18 9c1 1 1 5 0 6',
        'blocks'   => 'M5 5h6v6H5zM13 5h6v6h-6zM5 13h6v6H5zM13 13h6v6h-6z',
        'chat'     => 'M4 5h16v11H9l-5 4z',
        'image'    => 'M4 5h16v14H4zM4 16l5-5 4 4 3-3 4 4M15 9h.01',
        'mail'     => 'M4 6h16v12H4zM4 7l8 6 8-6',
        'tool'     => 'M14 6a4 4 0 005 5l-9 9-4-4 9-9z',
        'list'     => 'M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01',
        'box'      => 'M4 8l8-4 8 4v8l-8 4-8-4zM4 8l8 4 8-4M12 12v8',
        'sliders'  => 'M4 7h9M17 7h3M4 17h3M11 17h9M15 5v4M9 15v4',
        'code'     => 'M8 7l-5 5 5 5M16 7l5 5-5 5',
        'star'     => 'M12 4l2.500 5 5.500.8-4 3.900 1 5.300-5-2.600L7 19l1-5.300-4-3.900 5.500-.8z',
        'article'  => 'M5 4h14v16H5zM8 8h8M8 12h8M8 16h5',
        'calendar' => 'M5 6h14v14H5zM5 10h14M9 3v4M15 3v4',
        'bag'      => 'M5 8h14l-1 12H6zM9 8V6a3 3 0 016 0v2',
        'case'     => 'M4 8h16v11H4zM9 8V5h6v3M4 13h16',
        'download' => 'M12 4v11M7 11l5 5 5-5M5 20h14',
        'install'  => 'M12 15V4M7 8l5-5 5 5M5 20h14',
        'cap'      => 'M2 9l10-5 10 5-10 5zM6 11v5c3 3 9 3 12 0v-5',
        'quote'    => 'M5 7h5v6l-2 4H5l2-4H5zM14 7h5v6l-2 4h-3l2-4h-2z',
        'tag'      => 'M4 4h8l8 8-8 8-8-8zM8 8h.01',
        'play'     => 'M4 5h16v14H4zM10 9l5 3-5 3z',
        'poll'     => 'M5 20V11M12 20V4M19 20v-6',
        'help'     => 'M12 4a8 8 0 100 16 8 8 0 000-16M9.500 10a2.500 2.500 0 115 0c0 2-2.500 2-2.500 3.500M12 16.500h.01',
        'handshake' => 'M3 8l5-2 4 2 4-2 5 2v7l-3 1-6 4-6-4-3-1zM12 8l-3 4 2 1 3-2 4 4',
        'shield'   => 'M12 3l8 3v6c0 5-4 8-8 9-4-1-8-4-8-9V6z',
        'info'     => 'M12 4a8 8 0 100 16 8 8 0 000-16M12 11v5M12 8h.01',
        'map'      => 'M4 6l5-2 6 2 5-2v14l-5 2-6-2-5 2zM9 4v14M15 6v14',
        'globe'    => 'M12 4a8 8 0 100 16 8 8 0 000-16M4 12h16M12 4c3 3 3 13 0 16M12 4c-3 3-3 13 0 16',
        'bug'      => 'M8 9a4 4 0 018 0v5a4 4 0 01-8 0zM4 8l4 2M20 8l-4 2M3 14h5M21 14h-5M5 20l3-3M19 20l-3-3M9 5l1 1M15 5l-1 1',
    ];

    private const SERVICES = [
        'avatars' => 'user', 'banners' => 'megaphone', 'blocksadmin' => 'blocks', 'comments' => 'chat', 'groups' => 'users',
        'images' => 'image', 'mailusers' => 'mail', 'maintenance' => 'tool', 'menus' => 'list', 'modulesadmin' => 'box',
        'preferences' => 'sliders', 'smilies' => 'smile', 'tplsets' => 'code', 'userrank' => 'star', 'users' => 'users',
        'filemanager' => 'box', 'languages' => 'globe', 'snapshot' => 'info',
    ];

    private const MODULES = [
        'about' => 'info', 'alumni' => 'cap', 'contact' => 'mail', 'coursereview' => 'star', 'debugbar' => 'bug', 'jobs' => 'case',
        'moduleinstaller' => 'install', 'newbb' => 'chat', 'oledrion' => 'bag', 'pm' => 'mail', 'profile' => 'user',
        'protector' => 'shield', 'publisher' => 'article', 'news' => 'article', 'quotes' => 'quote', 'suico' => 'users', 'tag' => 'tag',
        'wfdownloads' => 'download', 'tdmdownloads' => 'download', 'wgevents' => 'calendar', 'wggallery' => 'image', 'wgteams' => 'users',
        'xlanguage' => 'globe', 'xnewsletter' => 'mail', 'xoopsfaq' => 'help', 'xoopspartners' => 'handshake', 'xoopspoll' => 'poll',
        'xoopstube' => 'play', 'xsitemap' => 'map', 'xtracy' => 'bug', 'xwhoops' => 'bug',
    ];

    /** For modules that are not in the list: parts of the folder name, the first one that fits decides. */
    private const HINTS = [
        'image' => 'gallery|album|photo|picture', 'play' => 'video|movie|music|radio|podcast', 'calendar' => 'event|calendar|extcal|booking|schedule|eguide',
        'bag' => 'shop|store|cart|invoice|billing|payment|auction', 'help' => 'faq|support|ticket|helpdesk', 'poll' => 'poll|survey|quiz|petition|stats',
        'install' => 'installer', 'download' => 'download', 'case' => 'job|career|workforce|recruit', 'cap' => 'school|course|learn|academy|lesson',
        'chat' => 'forum|chat|guestbook|comment|shout', 'mail' => 'mail|letter|contact|message', 'map' => 'map|travel',
        'handshake' => 'partner|sponsor|links', 'users' => 'member|team|people|friend|club|community', 'user' => 'profile|user',
        'shield' => 'protect|security|captcha', 'globe' => 'language|transl|transam', 'bug' => 'debug|logger|devops',
        'code' => 'builder|creator|github', 'article' => 'news|article|blog|content|publish|page|wiki|book|press|smartsection|story',
    ];

    public static function forService(string $name): string
    {
        return self::SERVICES[$name] ?? 'sliders';
    }

    /** @return string an empty string for an unknown module; the menu then shows its first letter */
    public static function forModule(string $dirname): string
    {
        if (isset(self::MODULES[$dirname])) {
            return self::MODULES[$dirname];
        }
        foreach (self::HINTS as $icon => $parts) {
            if (preg_match("/$parts/", strtolower($dirname)) === 1) {
                return $icon;
            }
        }

        return '';
    }

    public static function sprite(): string
    {
        $symbols = '';
        foreach (self::PATHS as $name => $path) {
            $symbols .= '<symbol id="m2i-' . $name . '" viewBox="0 0 24 24"><path d="' . $path . '"/></symbol>';
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" hidden aria-hidden="true">' . $symbols . '</svg>';
    }
}
