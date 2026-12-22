<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xmf\I18n\Xoops\Negotiation\AcceptLanguageResolver;
use Xmf\I18n\Xoops\Negotiation\EnabledLocales;
use Xmf\I18n\Xoops\Negotiation\FloorResolver;
use Xmf\I18n\Xoops\Negotiation\LocaleCandidate;
use Xmf\I18n\Xoops\Negotiation\LocaleNegotiator;
use Xmf\I18n\Xoops\Negotiation\LocaleResolverInterface;
use Xmf\I18n\Xoops\Negotiation\QueryParamResolver;
use Xmf\I18n\Xoops\Negotiation\RequestContext;

#[CoversClass(LocaleNegotiator::class)]
final class LocaleNegotiatorTest extends TestCase
{
    private function emptyRequest(): RequestContext
    {
        return new RequestContext([], [], [], [], null, [], false, false);
    }

    /** Anonymous resolver factory: always answers the same candidate. */
    private function stubResolver(int $priority, LocaleCandidate $candidate, string $name = 'stub'): LocaleResolverInterface
    {
        return new class ($priority, $candidate, $name) implements LocaleResolverInterface {
            public function __construct(
                private readonly int $priority,
                private readonly LocaleCandidate $candidate,
                private readonly string $stubName,
            ) {
            }

            public function name(): string
            {
                return $this->stubName;
            }

            public function priority(): int
            {
                return $this->priority;
            }

            public function resolve(RequestContext $request): ?LocaleCandidate
            {
                return $this->candidate;
            }
        };
    }

    /** Anonymous resolver factory: always throws. */
    private function throwingResolver(int $priority): LocaleResolverInterface
    {
        return new class ($priority) implements LocaleResolverInterface {
            public function __construct(private readonly int $priority)
            {
            }

            public function name(): string
            {
                return 'throwing';
            }

            public function priority(): int
            {
                return $this->priority;
            }

            public function resolve(RequestContext $request): ?LocaleCandidate
            {
                throw new \RuntimeException('resolver exploded');
            }
        };
    }

    /** Anonymous resolver factory: priority() itself throws (K-03). */
    private function throwingPriorityResolver(): LocaleResolverInterface
    {
        return new class () implements LocaleResolverInterface {
            public function name(): string
            {
                return 'throwing-priority';
            }

            public function priority(): int
            {
                throw new \RuntimeException('priority() exploded');
            }

            public function resolve(RequestContext $request): ?LocaleCandidate
            {
                return new LocaleCandidate('en_US', 'english', 'throwing-priority');
            }
        };
    }

    #[Test]
    public function priorityOrderingIsAppliedRegardlessOfAddOrder(): void
    {
        $enabled = new EnabledLocales(['english', 'french']);
        $negotiator = new LocaleNegotiator($enabled);

        // Added out of priority order: high-priority-number resolver first.
        $negotiator->addResolver($this->stubResolver(100, new LocaleCandidate('en_US', 'english', 'low-priority-number-wins-not-this-one'), 'higher-number'));
        $negotiator->addResolver($this->stubResolver(10, new LocaleCandidate('fr', 'french', 'lower-number'), 'lower-number'));

        $result = $negotiator->negotiate($this->emptyRequest());

        self::assertSame('lower-number', $result->source);
        self::assertSame('fr', $result->tag);
        self::assertSame('french', $result->legacyFolder);
    }

    #[Test]
    public function firstAcceptedCandidateWinsSkippingRejectedTiers(): void
    {
        $enabled = new EnabledLocales(['english']);
        $negotiator = new LocaleNegotiator($enabled);

        // Priority 5 answers a folder that is NOT in the enabled set: rejected.
        $negotiator->addResolver($this->stubResolver(5, new LocaleCandidate('fr', 'french', 'rejected-tier'), 'rejected-tier'));
        // Priority 10 answers an enabled folder: this must win.
        $negotiator->addResolver($this->stubResolver(10, new LocaleCandidate('en_US', 'english', 'accepted-tier'), 'accepted-tier'));

        $result = $negotiator->negotiate($this->emptyRequest());

        self::assertSame('accepted-tier', $result->source);
        self::assertSame('english', $result->legacyFolder);
        self::assertSame('accepted-tier', $negotiator->lastSource());
    }

    #[Test]
    public function throwingResolverIsSkippedNotFatal(): void
    {
        $enabled = new EnabledLocales(['english']);
        $negotiator = new LocaleNegotiator($enabled);

        $negotiator->addResolver($this->throwingResolver(5));
        $negotiator->addResolver($this->stubResolver(10, new LocaleCandidate('en_US', 'english', 'survivor'), 'survivor'));

        $result = $negotiator->negotiate($this->emptyRequest());

        self::assertSame('survivor', $result->source);
        self::assertFalse($negotiator->lastExplicit());
    }

    #[Test]
    public function resolverWhosePriorityThrowsIsDroppedNotFatal(): void
    {
        // K-03: negotiate() used to call priority() bare inside usort(), so a
        // resolver whose priority() throws would escape negotiate() entirely
        // (never even reaching the per-resolver resolve() guard).
        $enabled = new EnabledLocales(['english']);
        $negotiator = new LocaleNegotiator($enabled);

        $negotiator->addResolver($this->throwingPriorityResolver());
        $negotiator->addResolver($this->stubResolver(10, new LocaleCandidate('en_US', 'english', 'survivor'), 'survivor'));

        $result = $negotiator->negotiate($this->emptyRequest());

        self::assertSame('survivor', $result->source);
    }

    #[Test]
    public function floorAlwaysAnswersWithNoResolversRegistered(): void
    {
        $enabled = new EnabledLocales(['english']);
        $negotiator = new LocaleNegotiator($enabled);

        $result = $negotiator->negotiate($this->emptyRequest());

        self::assertSame('en_US', $result->tag);
        self::assertSame('english', $result->legacyFolder);
        self::assertSame('floor', $result->source);
        self::assertSame('floor', $negotiator->lastSource());
    }

    #[Test]
    public function floorBypassesEnabledLocalesEvenWhenEnglishIsNotInstalled(): void
    {
        // Empty enabled set: nothing is "installed" per EnabledLocales, but
        // FloorResolver's candidate must still be accepted unconditionally.
        $enabled = new EnabledLocales([]);
        $negotiator = new LocaleNegotiator($enabled);
        $negotiator->addResolver(new FloorResolver());

        $result = $negotiator->negotiate($this->emptyRequest());

        self::assertSame('en_US', $result->tag);
        self::assertSame('english', $result->legacyFolder);
        self::assertSame('floor', $result->source);
    }

    #[Test]
    public function adminChainContainsNoQueryParamOrAcceptLanguageResolver(): void
    {
        $negotiator = LocaleNegotiator::adminChain(new EnabledLocales(['english']));

        foreach ($negotiator->resolvers() as $resolver) {
            self::assertNotInstanceOf(QueryParamResolver::class, $resolver);
            self::assertNotInstanceOf(AcceptLanguageResolver::class, $resolver);
        }
    }

    #[Test]
    public function frontendChainContainsQueryParamAndAcceptLanguageResolvers(): void
    {
        $negotiator = LocaleNegotiator::frontendChain(new EnabledLocales(['english']));

        $hasQueryParam = false;
        $hasAcceptLanguage = false;
        foreach ($negotiator->resolvers() as $resolver) {
            $hasQueryParam = $hasQueryParam || $resolver instanceof QueryParamResolver;
            $hasAcceptLanguage = $hasAcceptLanguage || $resolver instanceof AcceptLanguageResolver;
        }

        self::assertTrue($hasQueryParam);
        self::assertTrue($hasAcceptLanguage);
    }
}
