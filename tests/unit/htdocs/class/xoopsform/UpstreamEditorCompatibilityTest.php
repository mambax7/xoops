<?php

declare(strict_types=1);

namespace xoopsform;

use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/class/xoopseditor/sceditor/sceditor.php';
xoops_load('XoopsFormRendererInterface');
xoops_load('XoopsFormRenderer');

foreach (['Legacy', 'Bootstrap3', 'Bootstrap4', 'Bootstrap5', 'Tailwind'] as $renderer) {
    xoops_load('XoopsFormRenderer' . $renderer);
}
xoops_load('XoopsFormDhtmlTextArea');

/** Renderer extensions must still be called through the normal public render path. */
trait CustomToolbarRows
{
    protected function renderFormDhtmlTAXoopsCode(\XoopsFormDhtmlTextArea $element)
    {
        return '<span>custom code row</span>';
    }

    protected function renderFormDhtmlTATypography(\XoopsFormDhtmlTextArea $element)
    {
        return '<span>custom typography row</span>';
    }
}

final class UpstreamEditorCompatibilityTest extends TestCase
{
    public function testSCEditorPreservesLegacyEscapedEditValues(): void
    {
        $editor = new \FormSCEditor([
            'name' => 'body',
            'value' => 'A &amp; B &lt;literal&gt; &quot;العربية&quot;',
        ]);
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8">' . $editor->render());
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        self::assertSame('A & B <literal> "العربية"', $document->getElementsByTagName('textarea')->item(0)->textContent);
    }

    public function testPublicRenderingCallsExistingSubclassHooks(): void
    {
        $renderers = [
            new class extends \XoopsFormRendererLegacy { use CustomToolbarRows; },
            new class extends \XoopsFormRendererBootstrap3 { use CustomToolbarRows; },
            new class extends \XoopsFormRendererBootstrap4 { use CustomToolbarRows; },
            new class extends \XoopsFormRendererBootstrap5 { use CustomToolbarRows; },
            new class extends \XoopsFormRendererTailwind { use CustomToolbarRows; },
        ];
        foreach ($renderers as $renderer) {
            $element = new \XoopsFormDhtmlTextArea('Body', 'body', 'draft', 5, 50);
            $element->skipPreview = true;
            $html = $renderer->renderFormDhtmlTextArea($element);
            self::assertStringContainsString('custom code row', $html, get_class($renderer));
            self::assertStringContainsString('custom typography row', $html, get_class($renderer));
        }
    }
}
