<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * GATE: the user-preference tier of the locale negotiator
 * ({@see \Xmf\I18n\Xoops\Negotiation\UserPreferenceResolver::readUserLanguage()})
 * reads `$user->getVar('user_language')`. XoopsUser previously had no
 * `user_language` field at all, which silently reduced the documented
 * 8-tier negotiator to 7 tiers with no test noticing (the resolver's
 * `!array_key_exists('user_language', $vars)` guard just returns null,
 * failing SILENTLY closed rather than throwing).
 *
 * This test is deliberately SOURCE-LEVEL (regex over file contents, no
 * `require`/`include`) rather than instantiating XoopsUser: this suite runs
 * under the engine-purity bootstrap (bootstrap-i18n.php), which never
 * defines XOOPS_ROOT_PATH or any other XOOPS constant/class (see
 * EnginePurityTest::engineSuiteBootstrapDefinesNoXoopsConstants) — actually
 * loading kernel/user.php here would require bootstrapping XOOPS and would
 * violate that purity boundary. Reading the file as text is sufficient to
 * prove the field is declared and to check its length against the schema.
 */
final class UserPreferenceTierTest extends TestCase
{
    #[Test]
    public function xoopsUserDeclaresAnInitVarForUserLanguage(): void
    {
        $userPhp = $this->repoRoot() . '/htdocs/kernel/user.php';
        self::assertFileExists($userPhp);

        $code = file_get_contents($userPhp);
        self::assertIsString($code, "Unable to read {$userPhp}");

        self::assertMatchesRegularExpression(
            '/initVar\(\s*[\'"]user_language[\'"]\s*,/',
            $code,
            "htdocs/kernel/user.php must declare an initVar('user_language', ...) — without it,"
            . ' Xmf\\I18n\\Xoops\\Negotiation\\UserPreferenceResolver::readUserLanguage() always'
            . ' returns null and the user-preference negotiation tier is silently dead.'
        );
    }

    #[Test]
    public function userLanguageInitVarLengthMatchesTheUsersTableColumn(): void
    {
        $userPhp    = $this->repoRoot() . '/htdocs/kernel/user.php';
        $structSql  = $this->repoRoot() . '/htdocs/install/sql/mysql.structure.sql';

        self::assertFileExists($userPhp);
        self::assertFileExists($structSql);

        $userCode = file_get_contents($userPhp);
        self::assertIsString($userCode, "Unable to read {$userPhp}");

        self::assertMatchesRegularExpression(
            '/initVar\(\s*[\'"]user_language[\'"]\s*,\s*[A-Za-z0-9_]+\s*,\s*[^,]*,\s*[^,]*,\s*(\d+)\s*\)/',
            $userCode,
            "Could not parse the initVar('user_language', ...) call's length argument in"
            . ' htdocs/kernel/user.php'
        );
        preg_match(
            '/initVar\(\s*[\'"]user_language[\'"]\s*,\s*[A-Za-z0-9_]+\s*,\s*[^,]*,\s*[^,]*,\s*(\d+)\s*\)/',
            $userCode,
            $userMatch
        );
        $initVarLength = (int) $userMatch[1];

        $sqlCode = file_get_contents($structSql);
        self::assertIsString($sqlCode, "Unable to read {$structSql}");

        self::assertMatchesRegularExpression(
            '/\buser_language\s+varchar\((\d+)\)/i',
            $sqlCode,
            "Could not find a 'user_language varchar(N)' column declaration in"
            . ' htdocs/install/sql/mysql.structure.sql'
        );
        preg_match('/\buser_language\s+varchar\((\d+)\)/i', $sqlCode, $sqlMatch);
        $columnLength = (int) $sqlMatch[1];

        self::assertSame(
            $columnLength,
            $initVarLength,
            sprintf(
                "user_language length mismatch: htdocs/kernel/user.php initVar() declares %d but"
                . ' htdocs/install/sql/mysql.structure.sql declares varchar(%d) — these must agree'
                . ' or values will be silently truncated on save.',
                $initVarLength,
                $columnLength
            )
        );
    }

    private function repoRoot(): string
    {
        return dirname(__DIR__, 5);
    }
}
