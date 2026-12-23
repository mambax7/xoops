<?php

declare(strict_types=1);

namespace Xoops\Diagnostics\Tests;

require_once dirname(__DIR__, 4) . '/support/diagnostics/bootstrap.php';

use PHPUnit\Framework\TestCase;
use Xoops\Diagnostics\Finding;
use Xoops\Diagnostics\Messages;
use Xoops\Diagnostics\Render\HtmlRenderer;
use Xoops\Diagnostics\Severity;
use Xoops\Diagnostics\Text;

/**
 * Translators work from modules/system/language/english/admin/snapshot.php.
 * Every text the page can show has to be in that file, with the English the code uses.
 * The file is read as text, not included, so no constant is left behind for other tests.
 */
final class LanguageCatalogTest extends TestCase
{
    private const LANGUAGE_FILE = XOOPS_ROOT_PATH . '/modules/system/language/english/admin/snapshot.php';

    /** @return array<string, string> constant name without the prefix => English */
    private static function languageFile(): array
    {
        preg_match_all("/^define\\('" . Text::PREFIX . "([A-Z0-9_]+)', '((?:[^'\\\\]|\\\\.)*)'\\);$/m", (string) file_get_contents(self::LANGUAGE_FILE), $matches, PREG_SET_ORDER);
        $defined = [];
        foreach ($matches as $match) {
            self::assertArrayNotHasKey($match[1], $defined, 'Defined twice: ' . $match[1]);
            $defined[$match[1]] = stripslashes($match[2]);
        }

        return $defined;
    }

    public function testEveryFindingTextIsInTheLanguageFile(): void
    {
        $defined = self::languageFile();
        foreach (Messages::catalog() as $name => $english) {
            self::assertArrayHasKey($name, $defined);
            self::assertSame($english, $defined[$name], $name);
        }
    }

    public function testEveryLabelAndShortTextIsInTheLanguageFile(): void
    {
        $defined  = self::languageFile();
        $renderer = new \ReflectionClass(HtmlRenderer::class);
        foreach ($renderer->getConstant('LABELS') as $key => $english) {
            self::assertSame($english, $defined['L_' . strtoupper($key)] ?? null, $key);
        }
        $short = ['Other'];
        foreach ($renderer->getConstant('FACT_GROUPS') as $group) {
            $short[] = $group[0];
        }
        foreach ($renderer->getConstant('FACT_LABELS') as $label) {
            $short[] = $label;
        }
        foreach (['Overview.php', 'Render/HtmlRenderer.php'] as $file) {
            preg_match_all("/Text::s\\('((?:[^'\\\\]|\\\\.)*)'\\)/", (string) file_get_contents(XOOPS_ROOT_PATH . '/class/diagnostics/' . $file), $matches);
            foreach ($matches[1] as $text) {
                $short[] = stripslashes($text);
            }
        }
        self::assertGreaterThan(40, count($short));
        foreach ($short as $english) {
            // Two texts may share a constant only if they are the same text.
            self::assertSame($english, $defined['S_' . Text::slug($english)] ?? null, $english);
        }
    }

    public function testATextFallsBackToEnglishWithoutItsConstant(): void
    {
        self::assertSame('A text that has no constant', Text::s('A text that has no constant'));
        self::assertSame('Fallback', Text::named('X_NOT_DEFINED_ANYWHERE', 'Fallback'));

        $finding = new Finding('security.https', Severity::Unknown, null, ['reason' => 'no_request_on_cli']);
        self::assertSame(Messages::message($finding), Messages::localized($finding));
        self::assertSame(Messages::title('security.https'), Messages::localizedTitle('security.https'));
        self::assertSame(Messages::why('security.https'), Messages::localizedWhy('security.https'));
    }
}
