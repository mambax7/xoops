<?php

declare(strict_types=1);

/**
 * The list "Health" of an administration: one look and one set of icons for all modules.
 *
 *     $health = (new ModuleHealth())
 *         ->ok('Bank transfer is offered')
 *         ->warning('E-mail is off')
 *         ->critical('Nobody can pay')
 *         ->off('Payment on site is off');
 *     $moduleWorkspace->home($attention, $numbers, $activity, $health->render());
 *
 * ok:       green check. All right.
 * warning:  yellow triangle. The module works, but somebody should look at this.
 * critical: red stop sign. The module, or a main part of it, cannot work.
 * info:     blue. A hint.
 * off:      gray. Switched off on purpose, nothing to do.
 *
 * ModuleAdmin loads this class. The most serious lines come first.
 *
 * @category  Frameworks
 * @package   ModuleAdmin
 * @author    XOOPS Development Team
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class ModuleHealth
{
    public const CRITICAL = 'critical';
    public const WARNING  = 'warning';
    public const OK       = 'ok';
    public const INFO     = 'info';
    public const OFF      = 'off';

    /** The states, the most serious one first, and what their icon shows */
    private const ICONS = [
        self::CRITICAL => '<path d="M6.3 1h7.4L19 6.3v7.4L13.7 19H6.3L1 13.7V6.3z" fill="#d32f2f"/><path d="M5.6 10h8.8" stroke="#fff" stroke-width="2.8" stroke-linecap="round"/>',
        self::WARNING  => '<path d="M10 2.2 19 17.8H1z" fill="#ffc42e" stroke="#ffc42e" stroke-width="1.6" stroke-linejoin="round"/><path d="M10 7.6v4.6" stroke="#332400" stroke-width="2" stroke-linecap="round"/><circle cx="10" cy="15.2" r="1.15" fill="#332400"/>',
        self::OK       => '<circle cx="10" cy="10" r="9" fill="#2e9e4f"/><path d="M5.8 10.4l2.8 2.8 5.6-6" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>',
        self::INFO     => '<circle cx="10" cy="10" r="9" fill="#2f6fd0"/><circle cx="10" cy="5.9" r="1.25" fill="#fff"/><path d="M10 9.2v5.2" stroke="#fff" stroke-width="2.2" stroke-linecap="round"/>',
        self::OFF      => '<circle cx="10" cy="10" r="8" fill="none" stroke="#8a94a0" stroke-width="2"/><path d="M6.5 10h7" stroke="#8a94a0" stroke-width="2" stroke-linecap="round"/>',
    ];

    /** @var array<string, list<string>> HTML of the lines by state */
    private array $lines = [];

    public function ok(string $text): self
    {
        return $this->add(self::OK, $text);
    }

    public function warning(string $text): self
    {
        return $this->add(self::WARNING, $text);
    }

    public function critical(string $text): self
    {
        return $this->add(self::CRITICAL, $text);
    }

    public function info(string $text): self
    {
        return $this->add(self::INFO, $text);
    }

    public function off(string $text): self
    {
        return $this->add(self::OFF, $text);
    }

    /**
     * One line of plain text
     *
     * @param string $state one of the constants
     *
     * @throws InvalidArgumentException for another state
     */
    public function add(string $state, string $text): self
    {
        return $this->addHtml($state, htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'));
    }

    /**
     * One line with a link or a button. The caller escapes everything that comes from a user.
     *
     * @param string $state one of the constants
     *
     * @throws InvalidArgumentException for another state
     */
    public function addHtml(string $state, string $html): self
    {
        if (!isset(self::ICONS[$state])) {
            throw new InvalidArgumentException('Unknown state of health: ' . $state);
        }
        $this->lines[$state][] = $html;

        return $this;
    }

    /**
     * The icon alone, for tables and other places
     *
     * @param string $state one of the constants; anything else gives the icon for "off"
     */
    public static function icon(string $state): string
    {
        $state = isset(self::ICONS[$state]) ? $state : self::OFF;

        return '<svg class="xo-health-icon xo-health-' . $state . '" viewBox="0 0 20 20" width="18" height="18" aria-hidden="true" focusable="false" style="flex:none;vertical-align:-4px">'
            . self::ICONS[$state] . '</svg>';
    }

    /** The list, or an empty string when there is nothing to report */
    public function render(): string
    {
        $html = '';
        foreach (array_keys(self::ICONS) as $state) {
            // Other languages may not have these words yet
            $constant = '_AM_MODULEADMIN_HEALTH_' . strtoupper($state);
            $word     = defined($constant) ? (string) constant($constant) : ucfirst($state) . ':';
            foreach ($this->lines[$state] ?? [] as $line) {
                $html .= '<li style="display:flex;gap:.5rem;align-items:flex-start;padding:3px 0;list-style:none">' . self::icon($state)
                    . '<div style="min-width:0;overflow-wrap:anywhere' . (self::CRITICAL === $state ? ';font-weight:600' : '') . '">'
                    . '<span style="position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap">'
                    . htmlspecialchars($word, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8') . ' </span>' . $line . "</div></li>\n";
            }
        }

        return '' === $html ? '' : '<ul class="xo-health" style="margin:0;padding:0;list-style:none">' . $html . '</ul>';
    }
}
