<?php

declare(strict_types=1);

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;

/**
 * The look of a help page: a card for each part, a list of the parts, numbered steps and the header of the module.
 *
 * Authors write plain HTML with headings. They can use these classes: info, success, warning and danger for notes,
 * steps for a numbered list. A page that brings its own cards or its own header stays as it is.
 *
 * The design comes from the help of the module wgArticle by Goffy.
 *
 * @category  Module
 * @package   System
 * @author    XOOPS Development Team
 * @link      https://xoops.org
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
final class SystemHelpPage
{
    private const OWN_DESIGN = '.hero, .card, .toc';

    /**
     * @param string $html     the text of the page as its author wrote it
     * @param string $header   the header of the module, or '' to keep the heading of the page
     * @param string $contents the name of the list of parts
     * @return string the page with its new look, or as it was when it has a design of its own
     */
    public static function render(string $html, string $header, string $contents): string
    {
        $page = HTMLDocument::createFromString('<!DOCTYPE html><html><body>' . $html . '</body></html>', LIBXML_NOERROR, 'UTF-8');
        $body = $page->body;
        if (null === $body || null !== $body->querySelector(self::OWN_DESIGN)) {
            return $html;
        }
        if ('' !== $header) {
            // The header has the name of the module already.
            $body->querySelector('h1')?->remove();
        }
        $root  = $body->querySelector('#help-template') ?? $body;
        $level = self::level($root);
        if ('' !== $level) {
            $parts = self::cards($page, $root, $level);
            if (count($parts) > 2) {
                $parts[0]['card']->before(self::contents($page, $parts, $contents));
            }
        }
        foreach ($root->querySelectorAll('.card > ol:not([class], [type], [start], [style], [reversed], :has(> li[value]))') as $list) {
            $list->className = 'steps';
        }

        return $header . $body->innerHTML;
    }

    /**
     * Name, purpose, version and requirements of a module, and the way to its administration.
     *
     * @param XoopsModule $module the module that the help belongs to
     * @return string HTML
     */
    public static function moduleHeader(XoopsModule $module): string
    {
        $escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $info   = static fn (string $key): string => is_scalar($value = $module->getInfo($key)) ? trim((string) $value) : '';
        $badges = [sprintf(_AM_SYSTEM_HELP_VERSION, trim($info('version') . ' ' . $info('module_status')))];
        foreach (['min_xoops' => 'XOOPS', 'min_php' => 'PHP'] as $key => $name) {
            if ('' !== $info($key)) {
                $badges[] = $name . ' ' . $info($key) . '+';
            }
        }
        $html = '<header class="hero xo-help-hero"><h1>' . $escape((string) $module->getVar('name', 'n')) . '</h1>';
        if ('' !== $info('description')) {
            $html .= '<p>' . $escape(html_entity_decode(strip_tags($info('description')), ENT_QUOTES | ENT_HTML5, 'UTF-8')) . '</p>';
        }
        foreach ($badges as $badge) {
            $html .= '<span class="badge">' . $escape($badge) . '</span>';
        }
        if ('' !== $info('adminindex')) {
            $address = XOOPS_URL . '/modules/' . $module->getVar('dirname', 'n') . '/' . $info('adminindex');
            $html .= '<br><a href="' . $escape($address) . '">' . $escape(_AM_SYSTEM_HELP_OPEN) . '</a>';
        }

        return $html . '</header>';
    }

    /** The highest heading that the page uses for its parts. */
    private static function level(Element $root): string
    {
        foreach (['H2', 'H3', 'H4', 'H5'] as $name) {
            for ($child = $root->firstElementChild; null !== $child; $child = $child->nextElementSibling) {
                if ($child->tagName === $name) {
                    return $name;
                }
            }
        }

        return '';
    }

    /**
     * Puts each heading and the text below it into a card.
     *
     * @return list<array{card: Element, id: string, title: string}>
     */
    private static function cards(HTMLDocument $page, Element $root, string $level): array
    {
        $parts = [];
        $card  = null;
        /** @var list<Node> $nodes */
        $nodes = iterator_to_array($root->childNodes, false);
        foreach ($nodes as $node) {
            if ($node instanceof Element && $node->tagName === $level) {
                $title = trim((string) preg_replace('/\s+/u', ' ', $node->textContent ?? ''));
                if ('' === $title) {
                    $node->remove();
                    continue;
                }
                $card = $page->createElement('section');
                $card->className = 'card';
                $node->before($card);
                if ('' === $node->id) {
                    $number = count($parts) + 1;
                    while (null !== $page->getElementById('part-' . $number)) {
                        ++$number;
                    }
                    $node->id = 'part-' . $number;
                }
                $parts[] = ['card' => $card, 'id' => $node->id, 'title' => $title];
            }
            $card?->append($node);
        }

        return $parts;
    }

    /** @param list<array{card: Element, id: string, title: string}> $parts */
    private static function contents(HTMLDocument $page, array $parts, string $name): Element
    {
        $list = $page->createElement('nav');
        $list->className = 'toc';
        $list->setAttribute('aria-label', $name);
        foreach ($parts as $part) {
            $link = $page->createElement('a');
            $link->setAttribute('href', '#' . $part['id']);
            $link->textContent = $part['title'];
            $list->append($link);
        }

        return $list;
    }
}