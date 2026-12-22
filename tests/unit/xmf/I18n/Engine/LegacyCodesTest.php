<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xmf\I18n\Locale\LegacyCodes;

#[CoversClass(LegacyCodes::class)]
final class LegacyCodesTest extends TestCase
{
    #[Test]
    public function toTagResolvesKnownFolder(): void
    {
        self::assertSame('en_US', LegacyCodes::toTag('english'));
        self::assertSame('zh_CN', LegacyCodes::toTag('schinese'));
        self::assertSame('zh_TW', LegacyCodes::toTag('tchinese_utf8'));
        self::assertSame('pt_BR', LegacyCodes::toTag('portuguesebr'));
    }

    #[Test]
    public function toTagIsCaseInsensitiveAndTrims(): void
    {
        self::assertSame('en_US', LegacyCodes::toTag(' English '));
    }

    #[Test]
    public function previouslyUnmappedShippedLanguagesResolveInBothDirections(): void
    {
        foreach (['bosnian' => 'bs', 'brazilian' => 'pt_BR', 'gujarati' => 'gu', 'malaysian' => 'ms', 'urdu' => 'ur'] as $folder => $tag) {
            self::assertSame($tag, LegacyCodes::toTag($folder), $folder);
            self::assertSame($folder, LegacyCodes::toLegacy($tag), $tag);
        }
    }

    #[Test]
    public function everyShippedLanguageFolderHasACanonicalMapping(): void
    {
        $files = glob(dirname(__DIR__, 5) . '/htdocs/language/*/global.php');
        self::assertNotEmpty($files);
        foreach ($files as $file) {
            $folder = basename(dirname($file));
            $tag = LegacyCodes::toTag($folder);
            self::assertNotNull($tag, 'Missing locale mapping for ' . $folder);
            self::assertTrue(\Xmf\I18n\Locale\LocaleTag::isCanonical($tag), $folder);
        }
    }

    #[Test]
    public function toTagReturnsNullForUnknownFolder(): void
    {
        self::assertNull(LegacyCodes::toTag('klingon'));
    }

    #[Test]
    public function toLegacyMatchesExactTagFirst(): void
    {
        self::assertSame('english', LegacyCodes::toLegacy('en_US'));
    }

    #[Test]
    public function toLegacyFallsBackToBaseLanguage(): void
    {
        // No folder maps to exactly 'pt_PT'; base-language 'pt' matches the first
        // MAP entry in insertion order whose code shares that base language
        // ('portuguesebr' precedes 'portuguese' in the table).
        self::assertSame('portuguesebr', LegacyCodes::toLegacy('pt_PT'));
    }

    #[Test]
    public function toLegacyReturnsNullForUnknownLanguage(): void
    {
        self::assertNull(LegacyCodes::toLegacy('xx_XX'));
    }

    #[Test]
    public function allReturnsFullMap(): void
    {
        $all = LegacyCodes::all();
        self::assertIsArray($all);
        self::assertArrayHasKey('english', $all);
        self::assertSame('en_US', $all['english']);
    }

    #[Test]
    public function syntheticTagNeverFailsAndIsPregSafe(): void
    {
        self::assertSame('x-klingon', LegacyCodes::syntheticTag('klingon'));
        self::assertSame('x-my-weird-folder', LegacyCodes::syntheticTag('My Weird!! Folder'));
        self::assertSame('x-unknown', LegacyCodes::syntheticTag('***'));
    }

    #[Test]
    public function syntheticTagFitsTheRegistryColumnWithoutSilentTruncation(): void
    {
        $first = LegacyCodes::syntheticTag(str_repeat('very-long-folder-', 5) . 'one');
        $second = LegacyCodes::syntheticTag(str_repeat('very-long-folder-', 5) . 'two');

        self::assertLessThanOrEqual(35, strlen($first));
        self::assertNotSame($first, $second);
    }
}
