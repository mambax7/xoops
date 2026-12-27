<?php

declare(strict_types=1);

namespace Xoops\Upgrade\Tests\Smarty5;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SplFileInfo;
use Xoops\Upgrade\Smarty5ScannerOutput;
use Xoops\Upgrade\Smarty5TemplateChecks;

/**
 * @group smarty5
 */
#[CoversClass(Smarty5TemplateChecks::class)]
#[CoversClass(Smarty5ScannerOutput::class)]
final class Smarty5TemplateChecksTest extends TestCase
{
    private function scan(string $fixture): Smarty5ScannerOutput
    {
        $output = new Smarty5ScannerOutput();
        (new Smarty5TemplateChecks($output))->inspectFile(new SplFileInfo(s5_fixture($fixture)));

        return $output;
    }

    /**
     * @return array<string, array{0:string,1:int,2:int,3:int}>
     */
    public static function fixtureExpectations(): array
    {
        return [
            'block_parent'  => ['block_parent.tpl', 1, 0, 0],
            'block_child'   => ['block_child.tpl', 1, 0, 0],
            'date_mapped'   => ['date_format_mapped.tpl', 1, 0, 0],
            'date_locale'   => ['date_format_locale.tpl', 0, 0, 1],
            'php_tag'       => ['php_tag.tpl', 0, 2, 2],
            'include_php'   => ['include_php.tpl', 0, 1, 1],
            'insert'        => ['insert.tpl', 0, 0, 1],
            'make_nocache'  => ['make_nocache.tpl', 0, 0, 1],
            'native_mod'    => ['native_modifier.tpl', 0, 0, 2],
            'builtins'      => ['smarty5_builtin_modifier.tpl', 0, 0, 0],
            'asp'           => ['asp_tag.tpl', 0, 0, 0],
            'config_scope'  => ['config_load_scope.tpl', 0, 0, 1],
            'bare_parent'   => ['bare_parent.tpl', 1, 0, 0],
            'clean'         => ['clean.tpl', 0, 0, 0],
        ];
    }

    #[Test]
    #[DataProvider('fixtureExpectations')]
    public function itClassifiesEachRule(string $fixture, int $auto, int $blockers, int $report): void
    {
        $out = $this->scan($fixture);

        self::assertSame($auto, $out->countAutoFixable(), "{$fixture}: auto-fixable count");
        self::assertSame($blockers, $out->countBlockers(), "{$fixture}: blocker count");
        self::assertCount($report, $out->getReportOnlyIssues(), "{$fixture}: report-only count");
    }

    #[Test]
    public function itNamesThePlaceAndWhatToDo(): void
    {
        $output = new Smarty5ScannerOutput();
        $output->outputStart();
        foreach ([['date_format_strftime', '/themes/<b>/x.tpl', Smarty5TemplateChecks::TIER_LATER, Smarty5TemplateChecks::FIX_WARN], ['php_tag', '/modules/news/x.tpl', Smarty5TemplateChecks::TIER_STOPS, Smarty5TemplateChecks::FIX_BLOCK], ['block_parent', '/modules/news/y.tpl', Smarty5TemplateChecks::TIER_STOPS, Smarty5TemplateChecks::FIX_AUTO]] as [$rule, $file, $tier, $fix]) {
            $output->outputIssue($output->makeOutputIssue($rule, $file, '<{x}>', true, $tier, $fix));
        }
        $output->outputWrapUp();
        $html = $output->outputFetch();

        self::assertStringContainsString('<td>Module news</td><td>2</td><td>0</td><td>1</td>', $html);
        self::assertStringContainsString('<td>Theme &lt;b&gt;</td><td>0</td><td>1</td><td>0</td>', $html);
        self::assertLessThan(strpos($html, 'Theme &lt;b&gt;'), strpos($html, 'Module news'), 'what stops comes first');
        self::assertStringContainsString(htmlspecialchars(_XOOPS_TEMPLATES_TODO_PHP, ENT_QUOTES), $html);
        self::assertSame(1, $output->countBlockers());
        self::assertSame(1, $output->countAutoFixable());
    }

    #[Test]
    public function itSaysWhenNothingIsFound(): void
    {
        $output = $this->scan('clean.tpl');
        $output->outputWrapUp();

        self::assertStringContainsString(_XOOPS_TEMPLATES_ALL_GOOD, $output->outputFetch());
    }

    #[Test]
    public function itDeduplicatesBlockerFiles(): void
    {
        // php_tag.tpl has two blocker matches but is a single file.
        self::assertCount(1, $this->scan('php_tag.tpl')->getBlockerFiles());
    }

    #[Test]
    public function itClassifiesDateFormatTokens(): void
    {
        self::assertTrue(Smarty5TemplateChecks::dateFormatIsAutoFixable('%Y-%m-%d %H:%M:%S'));
        self::assertFalse(Smarty5TemplateChecks::dateFormatIsAutoFixable('%A, %B %e'));
    }
}
