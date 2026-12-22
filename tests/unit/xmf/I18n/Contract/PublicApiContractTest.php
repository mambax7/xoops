<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xmf\I18n\Catalog\CatalogResolver;
use Xmf\I18n\Catalog\FallbackPolicy;
use Xmf\I18n\Catalog\NullLegacyLoader;
use Xmf\I18n\Catalog\NullOverrideProvider;
use Xmf\I18n\Loader\FilesystemLoader;
use Xmf\I18n\LocaleContext;
use Xmf\I18n\Translation;
use Xmf\I18n\Writer\ArrayCatalogWriter;

/**
 * Minimal concrete subclass of Xmf\Module\Helper\AbstractHelper used ONLY to exercise the
 * frozen trans()/transAdmin()/transUser()/transMail()/transCore() surface documented in
 * docs/00/language-contracts/2.8.0/public-api.md §1.
 *
 * The real AbstractHelper::__construct() resolves a XoopsModule via the module handler; that
 * resolution machinery is irrelevant to the trans() contract under test here, so it is bypassed
 * entirely. This is a test seam, not part of the frozen contract.
 */
final class XmfI18nContractHelper extends \Xmf\Module\Helper\AbstractHelper
{
    public function __construct(string $dirname = 'testmod')
    {
        $this->dirname = $dirname;
    }

    public function init()
    {
    }
}

/**
 * Spy double for the domain-preset-shortcut invariant: records every trans()
 * invocation's arguments while still delegating to the real (inherited)
 * trans(), so transAdmin()/transUser()/transMail()/transCore() can be proven
 * to pin the correct domain without depending on catalog content.
 */
final class XmfI18nContractSpyHelper extends \Xmf\Module\Helper\AbstractHelper
{
    /** @var list<array{0:string,1:array,2:string,3:int|null}> */
    public array $calls = [];

    public function __construct(string $dirname = 'testmod')
    {
        $this->dirname = $dirname;
    }

    public function init()
    {
    }

    public function trans(
        string $key,
        array $params = [],
        string $domain = 'main',
        ?int $count = null,
        ?string $locale = null,
        ?string $context = null
    ): string {
        $this->calls[] = [$key, $params, $domain, $count];

        return parent::trans($key, $params, $domain, $count, $locale, $context);
    }
}

/**
 * Contract tests — frozen at 2.8.0. Changing an expectation here is an API break.
 *
 * These tests encode the public i18n API contract documented in:
 *   - docs/00/language-contracts/2.8.0/public-api.md
 *   - docs/00/language-contracts/2.8.0/fallback-order.md
 *
 * The FROZEN public surface exercised here is exactly: the 5
 * Xmf\Module\Helper\AbstractHelper methods (trans/transAdmin/transUser/transMail/transCore),
 * the static Xmf\I18n\Translation::translate() facade, and pre-init behaviour. There is no
 * instance Translation::trans() alias — the instance-scoped equivalent is transFor(); it is not
 * part of this frozen contract and is exercised separately in Engine/TranslationTest.
 *
 * Plural fixtures ride real catalog files (an array can never reach the ^_[A-Z][A-Z0-9_]*$
 * constant tier — ConstantTier::isEligible + Translator::t()'s is_string guard reject it), written
 * via Xmf\I18n\Writer\ArrayCatalogWriter into a temp locale/ tree and served through a real
 * FilesystemLoader-backed Translation instance bound with Translation::setInstance() in setUp().
 */
final class PublicApiContractTest extends TestCase
{
    private string $tempRoot;

    protected function setUp(): void
    {
        Translation::reset();

        $this->tempRoot = sys_get_temp_dir() . '/xmf_i18n_contract_' . uniqid('', true);
        mkdir($this->tempRoot . '/core/locale/en_US', 0777, true);
        mkdir($this->tempRoot . '/modules/testmod/locale/en_US', 0777, true);

        $writer = new ArrayCatalogWriter();

        // Core "main" domain catalog: unknown-placeholder + null-param fixtures.
        file_put_contents(
            $this->tempRoot . '/core/locale/en_US/main.php',
            $writer->render([
                '_CT_GREETING' => 'Hello {name}, you have {count} messages',
                '_CT_NULLTEST' => 'Value: [{val}]',
            ])
        );

        // Module "main" domain catalog: plural fixtures (CLDR category map + pipe shorthand).
        file_put_contents(
            $this->tempRoot . '/modules/testmod/locale/en_US/main.php',
            $writer->render([
                '_CT_ITEMS_MAP'  => ['one' => '1 item', 'other' => '{count} items'],
                '_CT_ITEMS_PIPE' => '{count} item|{count} items',
            ])
        );

        $loader   = new FilesystemLoader($this->tempRoot . '/core', $this->tempRoot . '/modules');
        $resolver = new CatalogResolver(
            $loader,
            new FallbackPolicy('en_US'),
            new NullOverrideProvider(),
            new NullLegacyLoader()
        );

        Translation::setInstance(new Translation($resolver, LocaleContext::floor()));
    }

    protected function tearDown(): void
    {
        Translation::reset();
        $this->removeTempRoot($this->tempRoot);
    }

    private function removeTempRoot(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }

    private function helper(): XmfI18nContractHelper
    {
        return new XmfI18nContractHelper();
    }

    // ── 1. Total function / complete miss, pre- AND post-init ──────────────

    #[Test]
    public function missReturnsKeyUnchangedAfterInit(): void
    {
        self::assertSame(
            '_NONEXISTENT_KEY_XYZ',
            $this->helper()->trans('_NONEXISTENT_KEY_XYZ')
        );
    }

    #[Test]
    public function missReturnsKeyUnchangedBeforeInit(): void
    {
        // No Xmf\I18n\Translation::setInstance() bound in this process at all.
        Translation::reset();
        self::assertNull(Translation::getInstance());

        self::assertSame(
            '_KEY_BEFORE_INIT',
            $this->helper()->trans('_KEY_BEFORE_INIT')
        );
    }

    // ── 2. Placeholders ─────────────────────────────────────────────────────

    #[Test]
    public function unknownPlaceholdersAreLeftUntouched(): void
    {
        self::assertSame(
            'Hello Bob, you have {count} messages',
            $this->helper()->trans('_CT_GREETING', ['name' => 'Bob'])
        );
    }

    #[Test]
    public function nullParamValueRendersAsEmptyString(): void
    {
        self::assertSame(
            'Value: []',
            $this->helper()->trans('_CT_NULLTEST', ['val' => null])
        );
    }

    // ── Disclosure boundary (99-Addendum.md §1.4) ───────────────────────────

    #[Test]
    public function unprefixedConstantsAreNeverDisclosedViaTrans(): void
    {
        // XOOPS_DB_PASS and XOOPS_ROOT_PATH are defined by tests/bootstrap.php;
        // PHP_VERSION is a PHP built-in. Assert they are actually defined before
        // relying on that as the premise of the disclosure-boundary assertion.
        self::assertTrue(defined('XOOPS_DB_PASS'));
        self::assertTrue(defined('XOOPS_ROOT_PATH'));
        self::assertTrue(defined('PHP_VERSION'));

        // None begin with an underscore, so the ^_[A-Z][A-Z0-9_]*$ constant-tier
        // guard must never reach them.
        $helper = $this->helper();

        self::assertSame('XOOPS_DB_PASS', $helper->trans('XOOPS_DB_PASS'));
        self::assertSame('XOOPS_ROOT_PATH', $helper->trans('XOOPS_ROOT_PATH'));
        self::assertSame('PHP_VERSION', $helper->trans('PHP_VERSION'));
    }

    #[Test]
    public function constantTierResolvesOnlyUnderscorePrefixedAllCapsStrings(): void
    {
        define('_CT_TEST_OK', 'yes');
        define('NOPREFIX', 'x');

        $helper = $this->helper();

        self::assertSame('yes', $helper->trans('_CT_TEST_OK'));
        self::assertSame('NOPREFIX', $helper->trans('NOPREFIX'));
    }

    // ── Plurals (02-Multilingual-Architecture.md §6) ────────────────────────

    #[Test]
    public function pluralCategoryMapSelectsFormByCount(): void
    {
        $helper = $this->helper();

        self::assertSame('1 item', $helper->trans('_CT_ITEMS_MAP', [], 'main', 1));
        self::assertSame(
            '3 items',
            $helper->trans('_CT_ITEMS_MAP', ['count' => 3], 'main', 3)
        );
    }

    #[Test]
    public function pipeShorthandTwoFormPluralIsAcceptedAsSugar(): void
    {
        $helper = $this->helper();

        self::assertSame(
            '1 item',
            $helper->trans('_CT_ITEMS_PIPE', ['count' => 1], 'main', 1)
        );
        self::assertSame(
            '3 items',
            $helper->trans('_CT_ITEMS_PIPE', ['count' => 3], 'main', 3)
        );
    }

    // ── Domain-preset shortcuts ──────────────────────────────────────────────

    #[Test]
    public function domainPresetShortcutsDelegateWithPinnedDomain(): void
    {
        $spy = new XmfI18nContractSpyHelper();

        $spy->transAdmin('_CT_ADMIN_KEY');
        $spy->transUser('_CT_USER_KEY');
        $spy->transMail('_CT_MAIL_KEY');
        $spy->transCore('_CT_CORE_KEY');

        self::assertSame(
            [
                ['_CT_ADMIN_KEY', [], 'admin', null],
                ['_CT_USER_KEY', [], 'user', null],
                ['_CT_MAIL_KEY', [], 'mail', null],
                ['_CT_CORE_KEY', [], 'core', null],
            ],
            $spy->calls
        );

        // Each shortcut's return still round-trips through the total-function miss path.
        self::assertSame('_CT_ADMIN_KEY', $spy->trans('_CT_ADMIN_KEY', [], 'admin'));
    }

    // ── BlockPosition (99-Addendum.md §1.1 — amends ADR-006) ────────────────

    #[Test]
    public function blockPositionDefaultsMatchCoreSideblockDefines(): void
    {
        // Read (do not include) htdocs/include/defines.php to extract the released
        // XOOPS_SIDEBLOCK_LEFT / XOOPS_SIDEBLOCK_RIGHT values without requiring a full
        // XOOPS bootstrap.
        $definesPath = XOOPS_ROOT_PATH . '/include/defines.php';
        $source      = file_get_contents($definesPath);
        self::assertNotFalse($source, "Unable to read {$definesPath}");

        self::assertMatchesRegularExpression(
            "/define\\('XOOPS_SIDEBLOCK_LEFT',\\s*(\\d+)\\)/",
            $source
        );
        self::assertMatchesRegularExpression(
            "/define\\('XOOPS_SIDEBLOCK_RIGHT',\\s*(\\d+)\\)/",
            $source
        );

        preg_match("/define\\('XOOPS_SIDEBLOCK_LEFT',\\s*(\\d+)\\)/", $source, $leftMatch);
        preg_match("/define\\('XOOPS_SIDEBLOCK_RIGHT',\\s*(\\d+)\\)/", $source, $rightMatch);
        $sideblockLeft  = (int) $leftMatch[1];
        $sideblockRight = (int) $rightMatch[1];

        // Frozen 2.8.0 contract target (99-Addendum.md §1.1): xmf 1.4.0 corrects the
        // previously-inverted BlockPosition constants to match include/defines.php.
        self::assertSame(0, $sideblockLeft, 'XOOPS_SIDEBLOCK_LEFT is expected to be 0');
        self::assertSame(1, $sideblockRight, 'XOOPS_SIDEBLOCK_RIGHT is expected to be 1');

        self::assertSame($sideblockLeft, \Xmf\I18n\BlockPosition::DEFAULT_LEFT);
        self::assertSame($sideblockRight, \Xmf\I18n\BlockPosition::DEFAULT_RIGHT);

        self::assertSame(
            'start',
            \Xmf\I18n\BlockPosition::toLogical(\Xmf\I18n\BlockPosition::DEFAULT_LEFT)
        );
    }
}
