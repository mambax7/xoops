<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * GATE: single locale per HTTP response (N5).
 *
 * htdocs/modules/system/preloads/i18n.php::eventCoreIncludeCommonAuthSuccess()
 * (Phase B) previously swapped the active locale mid-response when the
 * authenticated user's stored preference diverged from Phase A's
 * negotiation: it reassigned the static context, rewrote
 * $xoopsConfig['language'], rebuilt the Translation instance, and cleared
 * the Direction cache. Because PHP constants are single-shot per request,
 * every constant-tier string already resolved before that point kept its
 * Phase-A value while the array-backed catalogs moved to the new locale —
 * producing a single response mixing two locales.
 *
 * Phase B must only PERSIST a divergent preference (via the cookie mirror)
 * for the NEXT request, and announce the deferral; it must never mutate the
 * locale of the response in progress.
 *
 * This test is deliberately SOURCE-LEVEL (a brace-counting scan over file
 * contents, no `require`/`include`), for the same reason as
 * UserPreferenceTierTest: this suite runs under the engine-purity bootstrap
 * (bootstrap-i18n.php), which never defines XOOPS_ROOT_PATH or any other
 * XOOPS constant/class (see EnginePurityTest) — actually loading
 * modules/system/preloads/i18n.php here would require bootstrapping XOOPS
 * and would violate that purity boundary.
 */
final class SingleLocalePerResponseTest extends TestCase
{
    private const METHOD = 'eventCoreIncludeCommonAuthSuccess';

    #[Test]
    public function phaseBDoesNotMutateTheActiveLocaleOfTheResponseInProgress(): void
    {
        $body = $this->methodBody();

        self::assertDoesNotMatchRegularExpression(
            '/Translation::setInstance\s*\(/',
            $body,
            'Phase B (eventCoreIncludeCommonAuthSuccess) must not call Translation::setInstance():'
            . ' PHP constants cannot be redefined mid-request, so swapping the active Translation'
            . ' instance here would produce a single response mixing strings from two locales.'
        );

        self::assertDoesNotMatchRegularExpression(
            '/\$GLOBALS\[\s*[\'"]xoopsConfig[\'"]\s*\]\s*\[\s*[\'"]language[\'"]\s*\]\s*=/',
            $body,
            'Phase B (eventCoreIncludeCommonAuthSuccess) must not assign'
            . " \$GLOBALS['xoopsConfig']['language']: the locale of a response in progress must not"
            . ' change once constants have already been resolved from it.'
        );

        self::assertDoesNotMatchRegularExpression(
            '/Direction::clearCache\s*\(/',
            $body,
            'Phase B (eventCoreIncludeCommonAuthSuccess) must not call Direction::clearCache():'
            . ' the response direction is fixed by Phase A along with everything else in the'
            . ' response, so there is nothing to invalidate mid-response.'
        );
    }

    #[Test]
    public function phaseBPersistsTheDeferredPreferenceForTheNextRequestOnly(): void
    {
        $body = $this->methodBody();

        self::assertStringContainsString(
            'core.i18n.locale.deferred',
            $body,
            'Phase B must emit core.i18n.locale.deferred when the authenticated preference diverges'
            . ' from Phase A, so listeners are told the change was deferred rather than applied to'
            . ' the response in progress.'
        );

        self::assertStringContainsString(
            'xoops_setcookie',
            $body,
            'Phase B must still write the xoops_lang cookie mirror so Phase A negotiates the'
            . ' authenticated preference correctly on the very next request.'
        );
    }

    #[Test]
    public function translationSetInstanceStillExistsElsewhereInTheFileProvingItWasMovedNotRemoved(): void
    {
        $code = $this->fileSource();

        self::assertMatchesRegularExpression(
            '/Translation::setInstance\s*\(/',
            $code,
            'Translation::setInstance() must still be called somewhere in'
            . ' modules/system/preloads/i18n.php (Phase A) — this proves the call was moved out of'
            . ' Phase B rather than the engine being disabled wholesale.'
        );
    }

    /**
     * Isolate the source of eventCoreIncludeCommonAuthSuccess() from its
     * opening brace to the matching close via a brace-counting scan (more
     * robust against nested braces/strings-containing-braces than a regex
     * over the whole file).
     */
    private function methodBody(): string
    {
        $code = $this->fileSource();

        $signaturePos = strpos($code, 'function ' . self::METHOD);
        self::assertNotFalse($signaturePos, self::METHOD . '() not found in modules/system/preloads/i18n.php');

        $openBrace = strpos($code, '{', $signaturePos);
        self::assertNotFalse($openBrace, 'Could not find opening brace for ' . self::METHOD . '()');

        $depth  = 0;
        $length = strlen($code);
        for ($i = $openBrace; $i < $length; ++$i) {
            if ('{' === $code[$i]) {
                ++$depth;
            } elseif ('}' === $code[$i]) {
                --$depth;
                if (0 === $depth) {
                    return substr($code, $openBrace, $i - $openBrace + 1);
                }
            }
        }

        self::fail('Could not find matching closing brace for ' . self::METHOD . '()');
    }

    private function fileSource(): string
    {
        $path = $this->repoRoot() . '/htdocs/modules/system/preloads/i18n.php';
        self::assertFileExists($path);

        $code = file_get_contents($path);
        self::assertIsString($code, "Unable to read {$path}");

        return $code;
    }

    private function repoRoot(): string
    {
        return dirname(__DIR__, 5);
    }
}
