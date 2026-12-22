<?php
/**
 * Smoke test for LanguageManager infrastructure (no network calls).
 *
 * Tests validator, pack-info factory, and state-file round-trips
 * against real data from the language contracts directory.
 *
 * Run: vendor/bin/phpunit tests/unit/language/LanguageManagerSmokeTest.php
 *
 * @category  Language
 * @package   XoopsCore27
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ValidationResult::class)]
#[CoversClass(LanguagePackInfo::class)]
#[CoversClass(LanguagePackValidator::class)]
class LanguageManagerSmokeTest extends TestCase
{
    private string $contractPath;

    protected function setUp(): void
    {
        // Load bootstrap without XOOPS bootstrap — define stub constant
        if (!defined('XOOPS_ROOT_PATH')) {
            define('XOOPS_ROOT_PATH', dirname(__DIR__, 3) . '/htdocs');
        }
        if (!defined('XOOPS_VAR_PATH')) {
            define('XOOPS_VAR_PATH', sys_get_temp_dir() . '/xoops_test_var');
        }
        require_once XOOPS_ROOT_PATH . '/class/language/language_manager.php';

        $this->contractPath = XOOPS_ROOT_PATH
            . '/class/language/contracts/2.7.0/required-constants.json';
    }

    // ── ValidationResult ──────────────────────────────────────────────────

    #[Test]
    public function validationResultPass(): void
    {
        $result = ValidationResult::pass();
        $this->assertTrue($result->passed());
        $this->assertFalse($result->failed());
        $this->assertSame([], $result->getMissingConstants());
    }

    #[Test]
    public function validationResultFail(): void
    {
        $result = ValidationResult::fail('Missing 2 constants', ['_FOO', '_BAR']);
        $this->assertFalse($result->passed());
        $this->assertTrue($result->failed());
        $this->assertSame(2, $result->getMissingCount());
        $this->assertContains('_FOO', $result->getMissingConstants());
    }

    // ── LanguagePackInfo factory ───────────────────────────────────────────

    #[Test]
    public function packInfoFromManifest(): void
    {
        $rootMeta  = ['code' => 'de', 'name' => 'German', 'nativeName' => 'Deutsch', 'rtl' => false];
        $coreEntry = ['lifecycle' => 'active', 'coverage' => 99.8, 'provided' => 3092,
                      'required' => 3098, 'updated' => '2026-05-04',
                      'download' => 'https://example.com/german-core-2.7.0.zip',
                      'manifest_url' => 'https://example.com/manifest.json',
                      'sha256' => str_repeat('a', 64)];

        $pack = LanguagePackInfo::fromManifest('german', $rootMeta, $coreEntry, '2.7.0');

        $this->assertSame('german', $pack->getLanguage());
        $this->assertSame('de', $pack->getCode());
        $this->assertFalse($pack->isRtl());
        $this->assertSame(99.8, $pack->getCoverage());
        $this->assertTrue($pack->isUsable());
        $this->assertFalse($pack->isComplete());
        $this->assertSame(str_repeat('a', 64), $pack->getSha256());
        $this->assertTrue($pack->hasChecksum());
    }

    #[Test]
    public function rtlPackIsDetectedCorrectly(): void
    {
        $rootMeta  = ['code' => 'ar', 'name' => 'Arabic', 'nativeName' => 'العربية', 'rtl' => true];
        $coreEntry = ['lifecycle' => 'active', 'coverage' => 98.2, 'provided' => 3042,
                      'required' => 3098, 'updated' => '2026-05-04',
                      'download' => 'https://example.com/arabic-core-2.7.0.zip',
                      'manifest_url' => 'https://example.com/manifest.json'];

        $pack = LanguagePackInfo::fromManifest('arabic', $rootMeta, $coreEntry, '2.7.0');
        $this->assertTrue($pack->isRtl());
    }

    // ── Contract file ─────────────────────────────────────────────────────

    #[Test]
    public function contractFileExists(): void
    {
        $this->assertFileExists(
            $this->contractPath,
            'required-constants.json must exist in class/language/contracts/2.7.0/'
        );
    }

    #[Test]
    public function contractFileIsValidJson(): void
    {
        $content = file_get_contents($this->contractPath);
        $this->assertNotFalse($content);
        $data = json_decode($content, true);
        $this->assertIsArray($data);
        $this->assertArrayHasKey('constants', $data);
        $this->assertGreaterThan(3000, count($data['constants']));
    }

    #[Test]
    public function contractContainsExpectedGlobalConstants(): void
    {
        $content   = file_get_contents($this->contractPath);
        $data      = json_decode($content, true);
        $constants = array_keys($data['constants']);

        // These are must-have global constants used across every XOOPS page
        foreach (['_PLEASEWAIT', '_LOGOUT', '_SUBMIT', '_GO', '_MORE'] as $expected) {
            $this->assertContains($expected, $constants, "{$expected} must be in contract");
        }
    }

    // ── Validator with real contract ───────────────────────────────────────

    #[Test]
    public function validatorPassesWhenAllConstantsPresent(): void
    {
        // Use the english-Reference 2.7.0 tree itself — should pass 100 %
        $refDir = XOOPS_ROOT_PATH . '/../../XoopsLanguages/english-Reference/core/2.7.0';
        if (!is_dir($refDir)) {
            $this->markTestSkipped('english-Reference not available in this environment');
        }

        $validator = new LanguagePackValidator();
        $result    = $validator->validate($refDir, '2.7.0');
        $this->assertTrue(
            $result->passed(),
            'English reference must pass its own contract: ' . $result->getMessage()
        );
    }

    #[Test]
    public function validatorDetectsMissingConstants(): void
    {
        // Create a tiny fake language dir with only one define
        $tmpDir = sys_get_temp_dir() . '/xoops_lang_test_' . uniqid();
        mkdir($tmpDir . '/language/fakeLang', 0750, true);
        file_put_contents(
            $tmpDir . '/language/fakeLang/global.php',
            "<?php\ndefine('_FAKE_ONLY', 'value');\n"
        );

        $validator = new LanguagePackValidator();
        $result    = $validator->validate($tmpDir, '2.7.0');

        $this->assertTrue($result->failed(), 'Partial pack must fail validation');
        $this->assertGreaterThan(100, $result->getMissingCount());

        // Cleanup
        unlink($tmpDir . '/language/fakeLang/global.php');
        rmdir($tmpDir . '/language/fakeLang');
        rmdir($tmpDir . '/language');
        rmdir($tmpDir);
    }
}
