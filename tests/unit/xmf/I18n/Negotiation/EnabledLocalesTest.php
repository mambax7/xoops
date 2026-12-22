<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xmf\I18n\Xoops\Negotiation\EnabledLocales;
use Xmf\I18n\Xoops\Negotiation\LocaleCandidate;

#[CoversClass(EnabledLocales::class)]
final class EnabledLocalesTest extends TestCase
{
    /** Explicit folder list => never depends on the real language/ tree. */
    private function enabled(): EnabledLocales
    {
        return new EnabledLocales(['english', 'french']);
    }

    #[Test]
    public function fromFolderRejectsAnUninstalledFolder(): void
    {
        self::assertNull($this->enabled()->fromFolder('german'));
    }

    #[Test]
    public function fromFolderRejectsPathTraversal(): void
    {
        self::assertNull($this->enabled()->fromFolder('../evil'));
    }

    #[Test]
    public function fromFolderRejectsTrailingDot(): void
    {
        self::assertNull($this->enabled()->fromFolder('english.'));
    }

    #[Test]
    public function fromFolderRejectsNulByte(): void
    {
        self::assertNull($this->enabled()->fromFolder("eng\0lish"));
    }

    #[Test]
    public function fromTagRejectsNonCanonicalCasing(): void
    {
        // 'en_us' is not a legacy-folder alias and is not canonically-cased,
        // so PathGuard::locale() must reject it (never silently rewrite it
        // to 'en_US').
        self::assertNull($this->enabled()->fromTag('en_us'));
    }

    #[Test]
    public function fromTagAcceptsAnInstalledLegacyFolderAlias(): void
    {
        $candidate = $this->enabled()->fromTag('french');

        self::assertNotNull($candidate);
        self::assertSame('fr', $candidate->tag);
        self::assertSame('french', $candidate->legacyFolder);
        self::assertSame('enabled', $candidate->source);
    }

    #[Test]
    public function fromTagRejectsAnUninstalledLegacyFolderAlias(): void
    {
        self::assertNull($this->enabled()->fromTag('german'));
    }

    /**
     * A syntactically valid tag that maps to no known legacy folder must be
     * rejected outright. Coercing it to 'english' would make '?lang=xx' switch
     * a site to English, write the persistence cookie and fire the strip
     * redirect, instead of leaving the active locale untouched.
     */
    #[Test]
    public function fromTagRejectsACanonicalButUnmappedTag(): void
    {
        self::assertNull($this->enabled()->fromTag('xx'));
        self::assertNull($this->enabled()->fromTag('zz_ZZ'));
    }

    /**
     * Regional variants must still resolve through the base-language match in
     * LegacyCodes::toLegacy() — the rejection above must not break them.
     */
    #[Test]
    public function fromTagAcceptsARegionalVariantOfAnInstalledLanguage(): void
    {
        $candidate = $this->enabled()->fromTag('en_GB');

        self::assertNotNull($candidate);
        self::assertSame('english', $candidate->legacyFolder);
    }

    #[Test]
    public function fromFolderAcceptsAnInstalledFolder(): void
    {
        $candidate = $this->enabled()->fromFolder('english');

        self::assertNotNull($candidate);
        self::assertSame('en_US', $candidate->tag);
        self::assertSame('english', $candidate->legacyFolder);
    }

    #[Test]
    public function acceptRejectsNullCandidate(): void
    {
        self::assertNull($this->enabled()->accept(null));
    }

    #[Test]
    public function acceptRejectsAnUnsafeLegacyFolderComponent(): void
    {
        $candidate = new LocaleCandidate('en_US', '../evil', 'forged');

        self::assertNull($this->enabled()->accept($candidate));
    }

    #[Test]
    public function acceptRejectsAnUninstalledLegacyFolder(): void
    {
        $candidate = new LocaleCandidate('de', 'german', 'forged');

        self::assertNull($this->enabled()->accept($candidate));
    }

    #[Test]
    public function acceptAcceptsAnInstalledCandidateUnchanged(): void
    {
        $candidate = new LocaleCandidate('fr', 'french', 'forged');

        self::assertSame($candidate, $this->enabled()->accept($candidate));
    }

    #[Test]
    public function foldersReturnsTheInjectedListVerbatim(): void
    {
        self::assertSame(['english', 'french'], $this->enabled()->folders());
    }

    #[Test]
    public function nullFoldersLazilyResolvesViaXoopsListsWithoutThrowing(): void
    {
        $enabled = new EnabledLocales();

        self::assertIsArray($enabled->folders());
        self::assertContains('english', $enabled->folders());
    }
}
