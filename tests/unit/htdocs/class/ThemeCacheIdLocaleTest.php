<?php

declare(strict_types=1);

namespace xoopsclass;

use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/class/theme.php';

/**
 * F-1 regression coverage (99-Addendum §1.3 / J-p2-core-wiring-spec.md §3.F):
 * generateCacheId() must fold the active locale into cache identity on every
 * request — even when use_extra_cache_id is disabled — and the per-locale
 * memo must not freeze the first request's locale under a persistent SAPI.
 */
final class ThemeCacheIdLocaleTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['xoopsConfig'], $GLOBALS['xoopsUser']);
        parent::tearDown();
    }

    public function testDifferentLocalesProduceDifferentCacheIds(): void
    {
        $theme = new \xos_opal_Theme();

        $GLOBALS['xoopsConfig']['language'] = 'english';
        $englishId = $theme->generateCacheId('base');

        $GLOBALS['xoopsConfig']['language'] = 'french';
        $frenchId = $theme->generateCacheId('base');

        $this->assertNotSame($englishId, $frenchId);
    }

    public function testDifferentLocalesProduceDifferentCacheIdsWhenExtraCacheIdDisabled(): void
    {
        $theme = new \xos_opal_Theme();
        $theme->use_extra_cache_id = false;

        $GLOBALS['xoopsConfig']['language'] = 'english';
        $englishId = $theme->generateCacheId('base');

        $GLOBALS['xoopsConfig']['language'] = 'french';
        $frenchId = $theme->generateCacheId('base');

        $this->assertNotSame($englishId, $frenchId);
        $this->assertSame('base-en_US', $englishId);
        $this->assertSame('base-fr', $frenchId);
    }

    public function testSameLocaleTwiceInOneProcessProducesSameId(): void
    {
        $theme = new \xos_opal_Theme();

        $GLOBALS['xoopsConfig']['language'] = 'english';
        $first  = $theme->generateCacheId('base');
        $second = $theme->generateCacheId('base');

        $this->assertSame($first, $second);
    }

    public function testMemoDoesNotFreezeFirstRequestsLocale(): void
    {
        // Simulate a persistent SAPI: the static memo inside generateCacheId()
        // must key by locale, not remember only the first value ever seen.
        $theme = new \xos_opal_Theme();

        $GLOBALS['xoopsConfig']['language'] = 'english';
        $englishFirst = $theme->generateCacheId('base');

        $GLOBALS['xoopsConfig']['language'] = 'french';
        $theme->generateCacheId('base');

        $GLOBALS['xoopsConfig']['language'] = 'english';
        $englishAgain = $theme->generateCacheId('base');

        $this->assertSame($englishFirst, $englishAgain);
    }

    public function testExplicitExtraStringStillFoldsInLocale(): void
    {
        // K-07: generateCacheId('base', 'custom') used to return 'base-custom'
        // for EVERY locale — the explicit-$extraString branch never folded
        // in $xoopsConfig['language']. Locale must be part of cache identity
        // on every path through this method, including this one.
        $theme = new \xos_opal_Theme();

        $GLOBALS['xoopsConfig']['language'] = 'english';
        $englishId = $theme->generateCacheId('base', 'custom');

        $GLOBALS['xoopsConfig']['language'] = 'french';
        $frenchId = $theme->generateCacheId('base', 'custom');

        $this->assertNotSame($englishId, $frenchId);
        $this->assertSame('base-custom-en_US', $englishId);
        $this->assertSame('base-custom-fr', $frenchId);
    }

    public function testCompileIdContainsNoLocale(): void
    {
        // theme.php's F-1 fix must never leak into setCompileId() (class/template.php,
        // out of this file's scope and NOT touched by F-1): locale enters cache_id
        // only, never compile_id. class/template.php currently cannot be instantiated
        // in this test process — `class XoopsTpl extends Smarty` resolves against the
        // bare global \Smarty class, but the installed smarty/smarty 5.8.4 package only
        // provides the namespaced \Smarty\Smarty (no BC class_alias shim exists in this
        // tree) — so runtime instantiation is asserted at the source level instead:
        // setCompileId()'s body must not reference $xoopsConfig['language'] or any
        // locale/_LANGCODE token, proving compile_id composition is locale-blind.
        $source = file_get_contents(XOOPS_ROOT_PATH . '/class/template.php');
        $this->assertIsString($source);

        $this->assertMatchesRegularExpression('/public function setCompileId\(/', $source);
        $start = strpos($source, 'public function setCompileId(');
        $end   = strpos($source, "\n    }\n", $start);
        $methodBody = substr($source, $start, $end - $start);

        $this->assertStringNotContainsString("['language']", $methodBody);
        $this->assertStringNotContainsString('_LANGCODE', $methodBody);
        $this->assertStringContainsString('compile_id', $methodBody);
    }
}
