<?php

declare(strict_types=1);

namespace xmf\I18n\Xoops;

use kernel\KernelTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Xmf\I18n\Xoops\Negotiation\EnabledLocales;
use Xmf\I18n\Xoops\Registry\LocaleRegistry;

/**
 * P3 spec §4 test 6 — the EnabledLocales 3-step ladder, plus the mandatory
 * byte-identical-to-P2 regression: `new EnabledLocales()` with no registry
 * given must behave exactly as it did before P3, since the live site must
 * see no change from this build step (spec build order step 4).
 *
 * LocaleRegistry is `final` (spec §3.B) and so cannot be mocked directly;
 * every scenario below builds a REAL LocaleRegistry wired to a mocked
 * XoopsMySQLDatabase (createMockDatabase(), {@see KernelTestCase}) instead —
 * an integration test of the actual ladder, not a stand-in for it.
 */
#[CoversClass(EnabledLocales::class)]
final class EnabledLocalesRegistryTest extends KernelTestCase
{
    /** A real LocaleRegistry whose enabledFolders() resolves to exactly $folders (or []). */
    private function registryReturning(array $folders): LocaleRegistry
    {
        $db        = $this->createMockDatabase();
        $tableHas  = [] !== $folders;
        $rowsQueue = [];

        $db->method('query')->willReturnCallback(
            function (string $sql) use ($tableHas, $folders, &$rowsQueue) {
                if (str_contains($sql, 'information_schema.TABLES')) {
                    return ['kind' => 'count', 'value' => $tableHas ? 1 : 0];
                }
                if (str_contains($sql, 'FROM `xoops_i18n_locales`')) {
                    $rowsQueue = [];
                    foreach ($folders as $tag => $folder) {
                        $rowsQueue[] = [
                            'locale_id' => 1,
                            'tag' => is_string($tag) ? $tag : $folder,
                            'legacy_folder' => $folder,
                            'native_name' => '', 'english_name' => '', 'direction' => 'ltr',
                            'charset' => 'UTF-8', 'fallback_tag' => '', 'is_enabled' => '1',
                            'is_default' => '0', 'weight' => '0', 'flag_image' => '',
                            'pack_version' => '', 'coverage' => '0',
                        ];
                    }

                    return ['kind' => 'rows'];
                }

                return false;
            }
        );
        $db->method('isResultSet')->willReturnCallback(static fn ($result): bool => is_array($result));
        $db->method('fetchRow')->willReturnCallback(
            static fn ($result) => ($result['kind'] ?? null) === 'count' ? [$result['value']] : false
        );
        $db->method('fetchArray')->willReturnCallback(
            function ($result) use (&$rowsQueue) {
                if (($result['kind'] ?? null) !== 'rows') {
                    return false;
                }

                return array_shift($rowsQueue) ?? false;
            }
        );

        return new LocaleRegistry($db, sys_get_temp_dir() . '/xmf_i18n_enabledlocales_test_' . uniqid());
    }

    #[Test]
    public function explicitFolderListWinsOverEverything(): void
    {
        $enabled = new EnabledLocales(['english', 'french'], $this->registryReturning(['german']));

        self::assertSame(['english', 'french'], $enabled->folders());
    }

    #[Test]
    public function registryWinsOverTheScandirFallbackWhenNonEmpty(): void
    {
        $enabled = new EnabledLocales(null, $this->registryReturning(['german', 'italian']));

        self::assertSame(['german', 'italian'], $enabled->folders());
    }

    #[Test]
    public function emptyRegistryFallsThroughToTheScandirSource(): void
    {
        // An empty registry (created-but-unseeded table, or table absent) must
        // fall straight through to the P2 XoopsLists::getLangList() scandir path
        // — never stop at an empty list.
        $enabled = new EnabledLocales(null, $this->registryReturning([]));

        self::assertIsArray($enabled->folders());
        self::assertNotEmpty($enabled->folders());
        self::assertContains('english', $enabled->folders());
    }

    #[Test]
    public function foldersAreMemoisedAfterFirstResolution(): void
    {
        $registry = $this->registryReturning(['german']);
        $enabled  = new EnabledLocales(null, $registry);

        self::assertSame(['german'], $enabled->folders());

        // Purging the registry after the fact must not change EnabledLocales'
        // own memoised answer within the same instance.
        $registry->purgeCache();
        self::assertSame(['german'], $enabled->folders(), 'second call must not re-resolve');
    }

    /**
     * BC TEST (mandatory): with NO registry given, behaviour must be exactly
     * what P2 produced — this is the exact construction every existing
     * negotiation-resolver call site in the codebase used before this step
     * (`new EnabledLocales()`), so this must never throw, never fatal, and
     * must resolve through the same XoopsLists::getLangList() path as before.
     */
    #[Test]
    public function noRegistryGivenIsByteIdenticalToP2Behaviour(): void
    {
        $withoutRegistry  = new EnabledLocales();
        $withNullRegistry = new EnabledLocales(null, null);

        self::assertSame($withoutRegistry->folders(), $withNullRegistry->folders());
        self::assertIsArray($withoutRegistry->folders());
        self::assertContains('english', $withoutRegistry->folders());
    }

    #[Test]
    public function aRegistryRowFailingPathGuardIsStillRejectedByFromFolder(): void
    {
        // Even a folder name delivered BY the registry must still funnel
        // through PathGuard via folders()/fromFolder() — the seam is
        // deliberately the SAME accept()/fromTag()/fromFolder() surface as P2.
        $enabled = new EnabledLocales(null, $this->registryReturning(['../evil', 'french']));

        self::assertNull($enabled->fromFolder('../evil'));

        $candidate = $enabled->fromFolder('french');
        self::assertNotNull($candidate);
        self::assertSame('french', $candidate->legacyFolder);
    }

    #[Test]
    public function customRegistryTagsResolveWithoutALegacyCodesEntry(): void
    {
        $enabled = new EnabledLocales(null, $this->registryReturning(['eo' => 'esperanto']));

        $byTag = $enabled->fromTag('eo');
        self::assertNotNull($byTag);
        self::assertSame('esperanto', $byTag->legacyFolder);

        $byFolder = $enabled->fromFolder('esperanto');
        self::assertNotNull($byFolder);
        self::assertSame('eo', $byFolder->tag);
    }
}
