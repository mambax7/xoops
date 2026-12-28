<?php

declare(strict_types=1);

namespace Xoops\Upgrade\Tests\Smarty5;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SplFileInfo;
use Xoops\Upgrade\Smarty4RepairOutput;
use Xoops\Upgrade\Smarty4TemplateRepair;
use Xoops\Upgrade\Smarty5RepairOutput;
use Xoops\Upgrade\Smarty5ScannerOutput;
use Xoops\Upgrade\Smarty5TemplateChecks;
use Xoops\Upgrade\Smarty5TemplateRepair;

/**
 * @group smarty5
 */
#[CoversClass(Smarty5TemplateRepair::class)]
#[CoversClass(Smarty5RepairOutput::class)]
final class Smarty5TemplateRepairTest extends TestCase
{
    private function repair(string $tempPath): Smarty5RepairOutput
    {
        $output = new Smarty5RepairOutput();
        (new Smarty5TemplateRepair($output))->inspectFile(new SplFileInfo($tempPath));

        return $output;
    }

    #[Test]
    public function itRewritesBlockParentToCanonicalSpecialVar(): void
    {
        $tmp = s5_fixture_copy('block_parent.tpl');
        $out = $this->repair($tmp);

        self::assertStringContainsString('<{$smarty.block.parent}>', (string) file_get_contents($tmp));
        self::assertStringNotContainsString('<{block_parent}>', (string) file_get_contents($tmp));
        self::assertSame(1, $out->totalFixes());
    }

    #[Test]
    public function itRewritesTheShortFormToo(): void
    {
        $tmp = s5_fixture_copy('bare_parent.tpl');
        $out = $this->repair($tmp);
        $after = (string) file_get_contents($tmp);

        self::assertStringContainsString('<{$smarty.block.parent}>', $after);
        self::assertStringNotContainsString('<{parent}>', $after);
        self::assertSame(1, $out->totalFixes());
    }

    #[Test]
    public function itLeavesLiteralTextAlone(): void
    {
        $tmp = s5_fixture_copy('bare_parent.tpl');
        file_put_contents($tmp, '<{literal}><{parent}><{/literal}><{parent}>');

        self::assertSame(1, $this->repair($tmp)->totalFixes());
        self::assertSame('<{literal}><{parent}><{/literal}><{$smarty.block.parent}>', file_get_contents($tmp));
    }

    #[Test]
    public function theRepairOfOldSpellingsKeepsACopyAndLeavesLoopsAlone(): void
    {
        $tmp = s5_fixture_copy('clean.tpl');
        $old = '<{foreachq item=a from=$b}><{$a}><{/foreach}><{foreach item=list from=$list}><{$list}><{/foreach}>';
        file_put_contents($tmp, $old);
        (new Smarty4TemplateRepair(new Smarty4RepairOutput()))->inspectFile(new SplFileInfo($tmp));

        self::assertSame(str_replace('foreachq', 'foreach', $old), file_get_contents($tmp));
        self::assertSame($old, file_get_contents($tmp . Smarty4TemplateRepair::BACKUP_SUFFIX));
    }

    #[Test]
    public function itRewritesBlockChild(): void
    {
        $tmp = s5_fixture_copy('block_child.tpl');
        $this->repair($tmp);

        self::assertStringContainsString('<{$smarty.block.child}>', (string) file_get_contents($tmp));
    }

    #[Test]
    public function itRewritesTheTokenAndTheBlocksOfOldXoopsThemes(): void
    {
        $tmp = s5_fixture_copy('xoops_theme.tpl');
        $checks = new Smarty5TemplateChecks($before = new Smarty5ScannerOutput());
        $checks->inspectFile(new SplFileInfo($tmp));
        self::assertSame([3, 0], [$before->countAutoFixable(), $before->countBlockers()]);

        self::assertSame(3, $this->repair($tmp)->totalFixes());
        self::assertSame(
            "<form>\n<{securityToken}>\n</form>\n<{xoBlock id=80}>\n<{xoBlock display=\"title\" id=7}>\n<{block name=\"main\"}>text<{/block}>\n",
            str_replace("\r\n", "\n", (string) file_get_contents($tmp)),
        );
        $checks = new Smarty5TemplateChecks($after = new Smarty5ScannerOutput());
        $checks->inspectFile(new SplFileInfo($tmp));
        self::assertSame([0, 0], [$after->countAutoFixable(), $after->countBlockers()]);
    }

    /** @return iterable<string, array{string, int}> a template that stays as it is, and its lines with PHP */
    public static function notTheOldXoopsTags(): iterable
    {
        $token = '<{php}>echo $GLOBALS[\'xoopsSecurity\']->createToken();<{/php}>';
        yield 'token of another form' => ['<input type="hidden" form="prefs" name="XOOPS_TOKEN_REQUEST" value="' . $token . '"/>', 2];
        yield 'comment in the token' => ['<input type="hidden" name="XOOPS_TOKEN_REQUEST" <{* token *}> value="' . $token . '"/>', 2];
        yield 'quoted block name' => ['<{block "id=7"}>text<{/block}>', 0];
    }

    #[Test]
    #[DataProvider('notTheOldXoopsTags')]
    public function whatItCannotRepairIsNotOfferedForRepair(string $template, int $blockers): void
    {
        $tmp = s5_fixture_copy('clean.tpl');
        file_put_contents($tmp, $template);
        (new Smarty5TemplateChecks($found = new Smarty5ScannerOutput()))->inspectFile(new SplFileInfo($tmp));

        self::assertSame([0, $blockers], [$found->countAutoFixable(), $found->countBlockers()]);
        self::assertSame(0, $this->repair($tmp)->totalFixes());
        self::assertSame($template, file_get_contents($tmp));
    }

    #[Test]
    public function itWritesAPristineBackupBeforeOverwriting(): void
    {
        $tmp = s5_fixture_copy('block_parent.tpl');
        $this->repair($tmp);

        $backup = $tmp . Smarty5TemplateRepair::BACKUP_SUFFIX;
        self::assertFileExists($backup);
        self::assertSame('<{block_parent}>', trim((string) file_get_contents($backup)));
    }

    #[Test]
    public function itIsIdempotent(): void
    {
        $tmp = s5_fixture_copy('block_parent.tpl');
        $this->repair($tmp);
        $afterFirst = file_get_contents($tmp);

        $out = $this->repair($tmp);
        self::assertSame(0, $out->totalFixes());
        self::assertSame($afterFirst, file_get_contents($tmp));
    }

    #[Test]
    public function itMapsStrftimeTokensIncludingMinutes(): void
    {
        $tmp = s5_fixture_copy('date_format_mapped.tpl');
        $out = $this->repair($tmp);
        $after = (string) file_get_contents($tmp);

        // %M (minutes) must become i, not M (month name).
        self::assertStringContainsString('date_format:"Y-m-d H:i:s"', $after);
        self::assertStringNotContainsString('%', $after);
        self::assertSame(1, $out->totalFixes());
    }

    #[Test]
    public function itLeavesLocaleDateTokensUntouched(): void
    {
        $tmp = s5_fixture_copy('date_format_locale.tpl');
        $before = file_get_contents($tmp);
        $out = $this->repair($tmp);

        self::assertSame($before, file_get_contents($tmp));
        self::assertSame(0, $out->totalFixes());
        self::assertFileDoesNotExist($tmp . Smarty5TemplateRepair::BACKUP_SUFFIX);
    }

    #[Test]
    public function itPreservesFileModeAcrossRepair(): void
    {
        if (0 === stripos(PHP_OS, 'WIN')) {
            self::markTestSkipped('chmod on files is unreliable on Windows');
        }
        $tmp = s5_fixture_copy('block_parent.tpl');
        chmod($tmp, 0640);
        clearstatcache();

        $out = $this->repair($tmp);

        clearstatcache();
        self::assertSame(1, $out->totalFixes(), 'fixture must actually be rewritten');
        self::assertSame('640', substr(sprintf('%o', fileperms($tmp)), -3), 'mode preserved across atomic rewrite');
    }

    /**
     * @return array<string, array{0:string}>
     */
    public static function reportOnlyFixtures(): array
    {
        return [
            'php_tag'    => ['php_tag.tpl'],
            'insert'     => ['insert.tpl'],
            'native_mod' => ['native_modifier.tpl'],
        ];
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('reportOnlyFixtures')]
    public function itNeverRewritesReportOnlyRules(string $fixture): void
    {
        $tmp = s5_fixture_copy($fixture);
        $before = file_get_contents($tmp);
        $out = $this->repair($tmp);

        self::assertSame($before, file_get_contents($tmp));
        self::assertSame(0, $out->totalFixes());
    }
}
