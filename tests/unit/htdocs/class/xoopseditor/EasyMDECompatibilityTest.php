<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/class/xoopseditor/easymde/easymde.php';
xoops_load('XoopsForm');

/** Content and validation must survive legacy data and dynamic captions. */
final class EasyMDECompatibilityTest extends TestCase
{
    public function testMalformedUtf8DoesNotBlankTheEditor(): void
    {
        $editor = new FormEasyMDE(['name' => 'body', 'value' => "before\xffafter"]);
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">' . $editor->render(), LIBXML_NOERROR | LIBXML_NOWARNING);
        self::assertSame("before\u{FFFD}after", $document->getElementsByTagName('textarea')->item(0)->textContent);
    }

    public function testValidationEncodesCaptionAndFieldNameAsJavascriptStrings(): void
    {
        $editor = new FormEasyMDE(['name' => "body'field", 'caption' => "Line one\n</script><script>alert(1)</script>"]);
        $form = new XoopsForm('Test', 'test', 'index.php', 'post', false);
        $form->addElement($editor, true);
        $script = $editor->renderValidationJS();
        self::assertStringNotContainsString('</script>', $script);
        self::assertMatchesRegularExpression('/getElementById\(("(?:[^"\\\\]|\\\\.)*")\)/', $script);
        self::assertMatchesRegularExpression('/window\.alert\(("(?:[^"\\\\]|\\\\.)*")\)/', $script);
        preg_match('/window\.alert\(("(?:[^"\\\\]|\\\\.)*")\)/', $script, $match);
        self::assertStringContainsString("Line one\n</script>", json_decode($match[1], true, 512, JSON_THROW_ON_ERROR));
    }
}
