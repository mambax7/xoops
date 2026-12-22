<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xmf\I18n\Xoops\Negotiation\RequestContext;
use Xmf\I18n\Xoops\Negotiation\UserPreferenceResolver;

#[CoversClass(UserPreferenceResolver::class)]
final class UserPreferenceResolverTest extends TestCase
{
    private function requestFor(?object $user): RequestContext
    {
        return new RequestContext([], [], [], [], $user, [], false, false);
    }

    #[Test]
    public function resolveReturnsNullWhenNoUserIsPresent(): void
    {
        $resolver = new UserPreferenceResolver();

        self::assertNull($resolver->resolve($this->requestFor(null)));
    }

    #[Test]
    public function resolveReturnsNullForAUserWithoutTheUserLanguageSchema(): void
    {
        // The P2 schema: vars() exists but does NOT contain 'user_language'.
        // readUserLanguage() must degrade to null without emitting a notice
        // or throwing (asserted implicitly: PHPUnit fails on unexpected
        // notices/warnings unless explicitly annotated, and none are here).
        $user = new class {
            public function vars(): array
            {
                return ['uname' => ['data_type' => 1], 'email' => ['data_type' => 1]];
            }

            public function getVar($key, $format = 'n')
            {
                throw new \LogicException('getVar() must never be called when user_language is absent from vars().');
            }
        };

        $resolver = new UserPreferenceResolver();

        self::assertNull($resolver->resolve($this->requestFor($user)));
        self::assertNull(UserPreferenceResolver::readUserLanguage($user));
    }

    #[Test]
    public function readUserLanguageReturnsNullWhenUserHasNoGetVarMethod(): void
    {
        $user = new class {
        };

        self::assertNull(UserPreferenceResolver::readUserLanguage($user));
    }

    #[Test]
    public function readUserLanguageReturnsNullForANonObject(): void
    {
        self::assertNull(UserPreferenceResolver::readUserLanguage(null));
    }

    #[Test]
    public function resolveResolvesWhenUserLanguageFieldIsPresentAndInstalled(): void
    {
        $user = new class {
            public function vars(): array
            {
                return ['user_language' => ['data_type' => 1]];
            }

            public function getVar($key, $format = 'n')
            {
                return 'english';
            }
        };

        $resolver = new UserPreferenceResolver();
        $result = $resolver->resolve($this->requestFor($user));

        self::assertNotNull($result);
        self::assertSame('en_US', $result->tag);
        self::assertSame('english', $result->legacyFolder);
        self::assertSame('user-preference', $result->source);
        self::assertFalse($result->explicit);
    }

    #[Test]
    public function resolveReturnsNullWhenPreferenceFolderIsUnknown(): void
    {
        $user = new class {
            public function vars(): array
            {
                return ['user_language' => ['data_type' => 1]];
            }

            public function getVar($key, $format = 'n')
            {
                return 'not-a-real-folder';
            }
        };

        $resolver = new UserPreferenceResolver();

        self::assertNull($resolver->resolve($this->requestFor($user)));
    }

    #[Test]
    public function readUserLanguageReturnsNullWhenGetVarThrows(): void
    {
        $user = new class {
            public function vars(): array
            {
                return ['user_language' => ['data_type' => 1]];
            }

            public function getVar($key, $format = 'n')
            {
                throw new \RuntimeException('boom');
            }
        };

        self::assertNull(UserPreferenceResolver::readUserLanguage($user));
    }

    #[Test]
    public function readUserLanguageReturnsNullWhenVarsIsNotAnArray(): void
    {
        $user = new class {
            public function vars(): mixed
            {
                return null;
            }

            public function getVar($key, $format = 'n')
            {
                return 'english';
            }
        };

        self::assertNull(UserPreferenceResolver::readUserLanguage($user));
    }

    #[Test]
    public function readUserLanguageReturnsNullForAnEmptyStringValue(): void
    {
        $user = new class {
            public function vars(): array
            {
                return ['user_language' => ['data_type' => 1]];
            }

            public function getVar($key, $format = 'n')
            {
                return '';
            }
        };

        self::assertNull(UserPreferenceResolver::readUserLanguage($user));
    }

    #[Test]
    public function nameAndPriorityAreStable(): void
    {
        $resolver = new UserPreferenceResolver();

        self::assertSame('user-preference', $resolver->name());
        self::assertSame(30, $resolver->priority());
    }
}
