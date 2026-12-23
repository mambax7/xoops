<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xmf\I18n\Xoops\Negotiation\AcceptLanguageResolver;
use Xmf\I18n\Xoops\Negotiation\RequestContext;

#[CoversClass(AcceptLanguageResolver::class)]
final class AcceptLanguageResolverTest extends TestCase
{
    private function requestWithHeader(
        string $header,
        array $cookie = [],
        array $session = [],
        bool $hasSession = false,
        ?object $user = null
    ): RequestContext {
        return new RequestContext([], $cookie, ['HTTP_ACCEPT_LANGUAGE' => $header], $session, $user, [], false, $hasSession);
    }

    /** These cases need a second installed language; the core ships English only. */
    private function requireGerman(): void
    {
        if (!is_dir(XOOPS_ROOT_PATH . '/language/german')) {
            self::markTestSkipped('The German language pack is not installed.');
        }
    }

    #[Test]
    public function isOffByDefault(): void
    {
        $resolver = new AcceptLanguageResolver();

        self::assertNull($resolver->resolve($this->requestWithHeader('en-US,en;q=0.9')));
    }

    #[Test]
    public function enabledButFirstVisitOnlyReturnsNullWhenACookieAlreadyExists(): void
    {
        $resolver = new AcceptLanguageResolver(enabled: true, firstVisitOnly: true);

        $result = $resolver->resolve($this->requestWithHeader('fr-FR', ['xoops_lang' => 'english']));

        self::assertNull($result, 'An established xoops_lang cookie must never be overridden by Accept-Language.');
    }

    #[Test]
    public function enabledButFirstVisitOnlyReturnsNullWhenASessionPreferenceExists(): void
    {
        $resolver = new AcceptLanguageResolver(enabled: true, firstVisitOnly: true);

        $result = $resolver->resolve($this->requestWithHeader('fr-FR', [], ['xoops_lang' => 'english'], true));

        self::assertNull($result);
    }

    #[Test]
    public function enabledButFirstVisitOnlyReturnsNullWhenAUserIsLoggedIn(): void
    {
        $resolver = new AcceptLanguageResolver(enabled: true, firstVisitOnly: true);
        $user = new class {
        };

        $result = $resolver->resolve($this->requestWithHeader('fr-FR', [], [], false, $user));

        self::assertNull($result);
    }

    #[Test]
    public function firstVisitorGetsResolvedFromTheHeader(): void
    {
        $resolver = new AcceptLanguageResolver(enabled: true, firstVisitOnly: true);

        $result = $resolver->resolve($this->requestWithHeader('en-US,en;q=0.9'));

        self::assertNotNull($result);
        self::assertSame('en_US', $result->tag);
        self::assertSame('english', $result->legacyFolder);
        self::assertSame('accept-language', $result->source);
        self::assertFalse($result->explicit);
    }

    #[Test]
    public function firstVisitOnlyFalseStillResolvesDespiteAnExistingCookie(): void
    {
        $resolver = new AcceptLanguageResolver(enabled: true, firstVisitOnly: false);

        $result = $resolver->resolve($this->requestWithHeader('en-US', ['xoops_lang' => 'english']));

        self::assertNotNull($result);
    }

    #[Test]
    public function emptyHeaderReturnsNull(): void
    {
        $resolver = new AcceptLanguageResolver(enabled: true, firstVisitOnly: false);

        self::assertNull($resolver->resolve($this->requestWithHeader('   ')));
    }

    #[Test]
    public function qValueOrderingPicksTheHighestQEntryRegardlessOfListPosition(): void
    {
        // 'en_GB' is listed FIRST but has the LOWER q; 'en' is listed second
        // but has the HIGHER q. Both are independently resolvable (distinct
        // canonical tags, both falling back to the 'english' folder), so
        // whichever the resolver tries FIRST determines the returned tag —
        // proving negotiation orders by q-value, not header position.
        $resolver = new AcceptLanguageResolver(enabled: true, firstVisitOnly: false);

        $result = $resolver->resolve($this->requestWithHeader('en_GB;q=0.9,en;q=0.99'));

        self::assertNotNull($result);
        self::assertSame('en', $result->tag);
        self::assertSame('english', $result->legacyFolder);
    }

    #[Test]
    public function equalQValuesPreserveOriginalOrderStableSort(): void
    {
        // Both entries share the same (default) q=1.0; only a stable sort
        // guarantees 'en' (listed first) is tried before 'en_GB' (listed
        // second) — an unstable sort could non-deterministically flip which
        // tag comes back.
        $resolver = new AcceptLanguageResolver(enabled: true, firstVisitOnly: false);

        $firstListed = $resolver->resolve($this->requestWithHeader('en,en_GB'));
        self::assertNotNull($firstListed);
        self::assertSame('en', $firstListed->tag);

        // Swapping the listed order (still tied on q) must flip the winner,
        // proving the outcome tracks header order for ties rather than some
        // other incidental tie-break.
        $reversed = $resolver->resolve($this->requestWithHeader('en_GB,en'));
        self::assertNotNull($reversed);
        self::assertSame('en_GB', $reversed->tag);
    }

    #[Test]
    public function baseLanguageFallbackMatchesAnInstalledFolderByBaseLanguage(): void
    {
        // 'en-GB' is not itself a mapped tag/folder, but its base language
        // 'en' must fall back to the installed 'english' (en_US) folder.
        $resolver = new AcceptLanguageResolver(enabled: true, firstVisitOnly: false);

        $result = $resolver->resolve($this->requestWithHeader('en-GB'));

        self::assertNotNull($result);
        self::assertSame('english', $result->legacyFolder);
    }

    #[Test]
    public function noMatchingEntryReturnsNull(): void
    {
        // Digit-bearing language subtags never form a canonical locale
        // shape, so neither fromTag() nor the base-language fallback loop
        // can ever match them — a genuine, unconditional non-match.
        $resolver = new AcceptLanguageResolver(enabled: true, firstVisitOnly: false);

        $result = $resolver->resolve($this->requestWithHeader('zz1,yy2'));

        self::assertNull($result);
    }

    #[Test]
    public function fortyEntryHeaderIsCappedAtSixteenEntries(): void
    {
        // Build 40 non-matching (digit-bearing) entries followed by one
        // matching entry — if the cap were not applied, the matching entry
        // (index 39) would still be reachable; instead assert it does NOT
        // resolve, proving entries beyond MAX_ENTRIES=16 are never parsed.
        $entries = [];
        for ($i = 0; $i < 39; $i++) {
            $entries[] = 'zz' . $i;
        }
        $entries[] = 'en';
        $header = implode(',', $entries);
        self::assertCount(40, explode(',', $header));

        $resolver = new AcceptLanguageResolver(enabled: true, firstVisitOnly: false);
        $result = $resolver->resolve($this->requestWithHeader($header));

        self::assertNull($result, 'Entries beyond the 16-entry cap must never be considered.');
    }

    #[Test]
    public function withinCapMatchingEntryStillResolves(): void
    {
        $entries = [];
        for ($i = 0; $i < 15; $i++) {
            $entries[] = 'zz' . $i;
        }
        $entries[] = 'en'; // 16th entry, within the cap
        $header = implode(',', $entries);

        $resolver = new AcceptLanguageResolver(enabled: true, firstVisitOnly: false);
        $result = $resolver->resolve($this->requestWithHeader($header));

        self::assertNotNull($result);
        self::assertSame('en', $result->tag);
    }

    #[Test]
    public function qZeroMeansNotAcceptableAndIsNeverSelected(): void
    {
        $this->requireGerman();
        // K-04: 'en-US;q=0' must be discarded (explicitly not acceptable),
        // falling through to the next entry rather than winning.
        $resolver = new AcceptLanguageResolver(enabled: true, firstVisitOnly: false);

        $result = $resolver->resolve($this->requestWithHeader('en-US;q=0,de;q=0.8'));

        self::assertNotNull($result);
        self::assertSame('de', $result->tag);
    }

    #[Test]
    public function qZeroOnlyEntryLeavesNothingAcceptable(): void
    {
        $resolver = new AcceptLanguageResolver(enabled: true, firstVisitOnly: false);

        self::assertNull($resolver->resolve($this->requestWithHeader('en-US;q=0')));
    }

    #[Test]
    public function malformedQValueDiscardsTheEntryRatherThanDefaultingToOne(): void
    {
        $this->requireGerman();
        // K-04: a malformed q (e.g. 'q=abc', 'q=1.5', 'q=-1') must not
        // silently default to q=1 and win over a well-formed lower-q entry.
        $resolver = new AcceptLanguageResolver(enabled: true, firstVisitOnly: false);

        $result = $resolver->resolve($this->requestWithHeader('en-US;q=abc,de;q=0.5'));

        self::assertNotNull($result);
        self::assertSame('de', $result->tag);
    }

    #[Test]
    public function outOfRangeQValueAboveOneIsDiscarded(): void
    {
        $this->requireGerman();
        $resolver = new AcceptLanguageResolver(enabled: true, firstVisitOnly: false);

        $result = $resolver->resolve($this->requestWithHeader('en-US;q=1.5,de;q=0.5'));

        self::assertNotNull($result);
        self::assertSame('de', $result->tag);
    }

    #[Test]
    public function nameAndPriorityAreStable(): void
    {
        $resolver = new AcceptLanguageResolver();

        self::assertSame('accept-language', $resolver->name());
        self::assertSame(60, $resolver->priority());
    }
}
