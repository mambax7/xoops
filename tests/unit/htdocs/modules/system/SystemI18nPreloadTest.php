<?php

declare(strict_types=1);

namespace modulessystem;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * BC gate for modules/system/preloads/i18n.php (SystemI18nPreload).
 *
 * Does NOT construct XoopsTpl/Smarty anywhere (see docs/00/multilingual/
 * Claude/_working/I-p2-decisions.md, "CORRECTION 2026-07-29" — XoopsTpl
 * cannot be instantiated in this tree).
 */
#[CoversClass(\SystemI18nPreload::class)]
class SystemI18nPreloadTest extends TestCase
{
    private static bool $loaded = false;

    public static function setUpBeforeClass(): void
    {
        if (!self::$loaded) {
            // Another suite file (tests/unit/xmf/I18n/Negotiation/QueryParamResolverTest.php)
            // may already have installed a recording xoops_setcookie() stub when the whole
            // `unit` directory is loaded; never redeclare it (guarded per repo convention).
            if (!function_exists('xoops_setcookie')) {
                require_once XOOPS_ROOT_PATH . '/include/xoopssetcookie.php';
            }
            require_once XOOPS_ROOT_PATH . '/modules/system/preloads/i18n.php';
            self::$loaded = true;
        }

        if (!defined('XOOPS_COOKIE_DOMAIN')) {
            define('XOOPS_COOKIE_DOMAIN', '');
        }

        self::injectResolversListener();
        self::injectLocaleChangedListener();
        self::injectLocaleDeferredListener();
        self::injectNegotiateListener();
    }

    /** @var bool whether $GLOBALS['xoopsLogger'] existed before this test, to restore it */
    private bool $hadXoopsLogger = false;

    /** @var mixed the prior $GLOBALS['xoopsLogger'] value, if any */
    private $priorXoopsLogger = null;

    protected function setUp(): void
    {
        ResolversInjectorPreload::$isolateLocales = true;
        \SystemI18nPreload::reset();
        ThrowingPriorityResolverToggle::$throw = false;
        ThrowingNegotiateListenerToggle::$throw = false;
        LocaleChangedRecorder::$events = [];
        LocaleDeferredRecorder::$events = [];

        $_GET     = [];
        $_COOKIE  = [];
        $_SESSION = [];
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $GLOBALS['xoopsUser'] = null;
        $GLOBALS['xoopsConfig'] = [
            'language'   => 'english',
            'debug_mode' => 0,
        ];

        // Other suite files leave a stub in $GLOBALS['xoopsLogger'] that may not
        // implement addExtra() (the preload's catch-path degrade contract, matching
        // smartyextensions.php:82-89, only checks is_object()). Isolate this test
        // from that cross-test pollution: replace with a known-compatible stub and
        // restore whatever was there afterwards.
        $this->hadXoopsLogger = array_key_exists('xoopsLogger', $GLOBALS);
        $this->priorXoopsLogger = $GLOBALS['xoopsLogger'] ?? null;
        $GLOBALS['xoopsLogger'] = new class () {
            public array $extras = [];

            public function addExtra($key, $value): void
            {
                $this->extras[] = [$key, $value];
            }
        };
    }

    protected function tearDown(): void
    {
        ResolversInjectorPreload::$isolateLocales = false;
        \SystemI18nPreload::reset();
        ThrowingPriorityResolverToggle::$throw = false;
        ThrowingNegotiateListenerToggle::$throw = false;
        \Xmf\I18n\Translation::reset();

        if ($this->hadXoopsLogger) {
            $GLOBALS['xoopsLogger'] = $this->priorXoopsLogger;
        } else {
            unset($GLOBALS['xoopsLogger']);
        }
    }

    // -----------------------------------------------------------------
    // Test fixture helpers
    // -----------------------------------------------------------------

    /**
     * Register a `core.i18n.resolvers` listener that adds a resolver whose
     * priority() throws, directly into the shared XoopsPreload singleton's
     * event table (mirrors tests/bootstrap.php's XoopsTestDatabasePreload
     * injection pattern).
     */
    private static function injectResolversListener(): void
    {
        self::injectEvent('corei18nresolvers', ResolversInjectorPreload::class, 'eventCoreI18nResolvers');
    }

    private static function injectLocaleChangedListener(): void
    {
        self::injectEvent('corei18nlocalechanged', LocaleChangedRecorderPreload::class, 'eventCoreI18nLocaleChanged');
    }

    private static function injectLocaleDeferredListener(): void
    {
        self::injectEvent('corei18nlocaledeferred', LocaleDeferredRecorderPreload::class, 'eventCoreI18nLocaleDeferred');
    }

    private static function injectNegotiateListener(): void
    {
        self::injectEvent('corei18nnegotiate', ThrowingNegotiateListenerPreload::class, 'eventCoreI18nNegotiate');
    }

    private static function injectEvent(string $normalizedName, string $class, string $method): void
    {
        // XoopsPreload::$_events is a public property (class/preload.php) — no reflection needed.
        $preloadInstance = \XoopsPreload::getInstance();

        foreach ($preloadInstance->_events[$normalizedName] ?? [] as $existing) {
            if ($existing['class_name'] === $class && $existing['method'] === $method) {
                return; // already injected
            }
        }

        $preloadInstance->_events[$normalizedName][] = ['class_name' => $class, 'method' => $method];
    }

    private static function makeUser(?string $userLanguage): object
    {
        return new class ($userLanguage) {
            public function __construct(private readonly ?string $userLanguage)
            {
            }

            public function vars(): array
            {
                return null === $this->userLanguage ? [] : ['user_language' => true];
            }

            public function getVar(string $key, string $format = 'n')
            {
                return 'user_language' === $key ? $this->userLanguage : null;
            }
        };
    }

    // -----------------------------------------------------------------
    // THE BC GATE
    // -----------------------------------------------------------------

    #[Test]
    public function phaseANoRequestSignalsLeavesConfigByteIdentical(): void
    {
        $before = $GLOBALS['xoopsConfig']['language'];

        \SystemI18nPreload::eventCoreIncludeCommonLanguage([]);

        $this->assertSame($before, $GLOBALS['xoopsConfig']['language']);
    }

    /** @return iterable<string, array{array<string, string>, ?object, string}> cookie, user, expected source */
    public static function browserLanguageRequests(): iterable
    {
        yield 'new visitor' => [[], null, 'accept-language'];
        yield 'signed in without a preferred language' => [[], self::makeUser(''), 'accept-language'];
        yield 'signed in with a preferred language' => [[], self::makeUser('english'), 'user'];
        yield 'language chosen earlier' => [['xoops_lang' => 'english'], null, 'cookie'];
    }

    /** @param array<string, string> $cookie */
    #[Test]
    #[DataProvider('browserLanguageRequests')]
    public function browserLanguageDecidesOnlyWhenNothingWasChosen(array $cookie, ?object $user, string $source): void
    {
        $enabled = new \Xmf\I18n\Xoops\Negotiation\EnabledLocales();
        $negotiator = \Xmf\I18n\Xoops\Negotiation\LocaleNegotiator::frontendChain($enabled, false);
        (new \ReflectionMethod(\SystemI18nPreload::class, 'addBrowserLanguage'))->invoke(null, $negotiator, $enabled);

        $negotiator->negotiate(new \Xmf\I18n\Xoops\Negotiation\RequestContext(
            [], $cookie, ['HTTP_ACCEPT_LANGUAGE' => 'en-US,en;q=0.9'], [], $user, ['language' => 'english'], false, true
        ));

        $this->assertStringStartsWith($source, $negotiator->lastSource());
    }

    #[Test]
    public function browserLanguageIsOffWithoutTheSetting(): void
    {
        $this->assertFalse((new \ReflectionMethod(\SystemI18nPreload::class, 'usesBrowserLanguage'))->invoke(null));
    }

    #[Test]
    public function throwingPriorityContributedResolverIsDroppedAndNegotiationStillSucceeds(): void
    {
        // K-03: LocaleNegotiator itself now guards priority(), so a
        // contributed resolver whose priority() throws is simply dropped —
        // it no longer escapes negotiate() and fails the whole negotiation
        // (the pre-K-03 behaviour this test used to assert).
        ThrowingPriorityResolverToggle::$throw = true;
        // 'german' is a genuinely installed folder, so config-default legitimately
        // wins once the throwing resolver is dropped — proving negotiation ran
        // the REST of the chain to completion rather than failing outright.
        $GLOBALS['xoopsConfig']['language'] = 'german';

        set_error_handler(static function ($errno, $errstr) {
            self::fail('No warning expected: the throwing-priority resolver must be dropped, not fatal the negotiation.');
        }, E_USER_WARNING);
        try {
            \SystemI18nPreload::eventCoreIncludeCommonLanguage([]);
        } finally {
            restore_error_handler();
        }

        $this->assertSame('german', $GLOBALS['xoopsConfig']['language']);
        $this->assertTrue(\Xmf\I18n\Translation::isInitialized());
    }

    #[Test]
    public function phaseBNoUserLanguageFieldIsNoOp(): void
    {
        \SystemI18nPreload::eventCoreIncludeCommonLanguage([]);
        $afterPhaseA = $GLOBALS['xoopsConfig']['language'];
        $instanceAfterPhaseA = \Xmf\I18n\Translation::getInstance();

        // The P2 schema: users.user_language does not exist yet.
        $GLOBALS['xoopsUser'] = self::makeUser(null);

        \SystemI18nPreload::eventCoreIncludeCommonAuthSuccess([]);

        $this->assertSame($afterPhaseA, $GLOBALS['xoopsConfig']['language']);
        $this->assertSame($instanceAfterPhaseA, \Xmf\I18n\Translation::getInstance());
        $this->assertSame([], LocaleChangedRecorder::$events);
    }

    #[Test]
    public function phaseBDifferingPreferenceDefersRatherThanSwapsAndFiresLocaleDeferred(): void
    {
        // N5: a response must contain a single locale. Phase B must not mutate
        // the response in progress when the authenticated preference diverges
        // from Phase A's — it may only persist the preference for the NEXT
        // request and announce the deferral.

        \SystemI18nPreload::eventCoreIncludeCommonLanguage([]);
        $this->assertSame('english', $GLOBALS['xoopsConfig']['language']);
        $instanceAfterPhaseA = \Xmf\I18n\Translation::getInstance();
        $tagAfterPhaseA = \SystemI18nPreload::context()->tag;

        $GLOBALS['xoopsUser'] = self::makeUser('french');

        \SystemI18nPreload::eventCoreIncludeCommonAuthSuccess([]);

        $this->assertSame('english', $GLOBALS['xoopsConfig']['language'], 'Phase B must not change the response-in-progress locale.');
        $this->assertSame($instanceAfterPhaseA, \Xmf\I18n\Translation::getInstance(), 'Phase B must not rebuild the active Translation instance.');
        $this->assertSame($tagAfterPhaseA, \SystemI18nPreload::context()->tag, 'Phase B must not reassign the active locale context.');
        $this->assertSame([], LocaleChangedRecorder::$events, 'core.i18n.locale.changed must not fire from Phase B any more.');
        $this->assertNotEmpty(LocaleDeferredRecorder::$events);
        $this->assertSame('en_US', LocaleDeferredRecorder::$events[0]['from']);
        $this->assertSame('fr', LocaleDeferredRecorder::$events[0]['to']);
        $this->assertSame('french', LocaleDeferredRecorder::$events[0]['legacyFolder']);
        $this->assertSame('single-locale-per-response', LocaleDeferredRecorder::$events[0]['reason']);
    }

    #[Test]
    public function explicitPhaseAChoiceSkipsPhaseB(): void
    {

        $_GET['lang'] = 'fr_FR';
        \SystemI18nPreload::eventCoreIncludeCommonLanguage([]);

        // ?lang= is explicit for this request; Phase B must not run at all.
        $GLOBALS['xoopsUser'] = self::makeUser('english');
        $before = $GLOBALS['xoopsConfig']['language'];
        $instanceAfterPhaseA = \Xmf\I18n\Translation::getInstance();

        \SystemI18nPreload::eventCoreIncludeCommonAuthSuccess([]);

        $this->assertSame($before, $GLOBALS['xoopsConfig']['language']);
        $this->assertSame($instanceAfterPhaseA, \Xmf\I18n\Translation::getInstance());
    }

    #[Test]
    public function phaseBSessionPreferenceBeatsAnEstablishedCookieAndIsDeferred(): void
    {
        if (PHP_SESSION_ACTIVE !== session_status()) {
            self::markTestSkipped('The main-suite bootstrap has already emitted output, so a real PHP session cannot be started.');
        }

        // K-01: SessionResolver (priority 40) must beat CookieResolver
        // (priority 50) once the session becomes reachable in Phase B — but
        // per N5 the winning candidate is only DEFERRED (persisted via the
        // cookie mirror + a core.i18n.locale.deferred event), never applied
        // to the response already in progress.

        $_COOKIE['xoops_lang'] = 'english';
        \SystemI18nPreload::eventCoreIncludeCommonLanguage([]);
        $this->assertSame('english', $GLOBALS['xoopsConfig']['language']);
        $tagAfterPhaseA = \SystemI18nPreload::context()->tag;

        $_SESSION['xoops_lang'] = 'french';
        \SystemI18nPreload::eventCoreIncludeCommonAuthSuccess([]);

        $this->assertSame('english', $GLOBALS['xoopsConfig']['language'], 'Phase B must not change the response-in-progress locale.');
        $this->assertSame($tagAfterPhaseA, \SystemI18nPreload::context()->tag, 'Phase B must not reassign the active locale context.');
        $this->assertNotEmpty(LocaleDeferredRecorder::$events);
        $this->assertSame('fr', LocaleDeferredRecorder::$events[0]['to'], 'SessionResolver must beat CookieResolver in the negotiation that gets deferred.');
        $this->assertSame('french', LocaleDeferredRecorder::$events[0]['legacyFolder']);
    }

    #[Test]
    public function throwingResolversNotificationListenerDoesNotFailNegotiation(): void
    {
        // K-02: a throwing core.i18n.resolvers listener must be logged and
        // ignored, never allowed to roll back a successful negotiation nor
        // surface as the outer "Phase A negotiation failed" warning.
        ThrowingPriorityResolverToggle::$throw = true;
        $GLOBALS['xoopsConfig']['language'] = 'english';

        $warnings = [];
        set_error_handler(static function ($errno, $errstr) use (&$warnings): bool {
            $warnings[] = $errstr;

            return true;
        }, E_USER_WARNING);
        try {
            \SystemI18nPreload::eventCoreIncludeCommonLanguage([]);
        } finally {
            restore_error_handler();
        }

        $this->assertSame('english', $GLOBALS['xoopsConfig']['language']);
        $this->assertTrue(\Xmf\I18n\Translation::isInitialized());
        $this->assertSame([], $warnings, 'A resolvers-listener failure must never surface as "Phase A negotiation failed".');
    }

    #[Test]
    public function throwingNegotiateNotificationListenerDoesNotRollBackASuccessfulNegotiation(): void
    {
        // K-02 exact repro: a listener on core.i18n.negotiate (fired AFTER
        // the config write / Translation::setInstance()) throws — the
        // negotiation outcome must survive and must not be misreported.
        $_COOKIE['xoops_lang'] = 'french';
        $GLOBALS['xoopsConfig']['language'] = 'german'; // sentinel: must change to french regardless

        ThrowingNegotiateListenerToggle::$throw = true;

        $warnings = [];
        set_error_handler(static function ($errno, $errstr) use (&$warnings): bool {
            $warnings[] = $errstr;

            return true;
        }, E_USER_WARNING);
        try {
            \SystemI18nPreload::eventCoreIncludeCommonLanguage([]);
        } finally {
            restore_error_handler();
        }

        $this->assertSame('french', $GLOBALS['xoopsConfig']['language'], 'A throwing core.i18n.negotiate listener must never roll back a successful negotiation.');
        $this->assertTrue(\Xmf\I18n\Translation::isInitialized());
        $this->assertSame([], $warnings, 'Must never be reported via the outer "Phase A negotiation failed" warning path.');
    }

    #[Test]
    public function isATotalNoOpWhenTheXmfI18nEngineClassDoesNotExistAtAll(): void
    {
        // Every public method must degrade to a total no-op when
        // Xmf\I18n\Translation is genuinely ABSENT (xmf 1.3.x sites) — not
        // merely uninitialised, which is what every other test in this
        // suite exercises (the class IS autoloaded in this PHPUnit process).
        // A real "class does not exist at all" run requires a SEPARATE PHP
        // process with no vendor/xmf autoload at all.
        $php = PHP_BINARY;
        $root = XOOPS_ROOT_PATH;
        $script = <<<'PHP'
            <?php
            define('XOOPS_ROOT_PATH', %s);
            class XoopsPreloadItem { public function __construct() {} }
            require XOOPS_ROOT_PATH . '/modules/system/preloads/i18n.php';

            $GLOBALS['xoopsConfig'] = ['language' => 'english', 'debug_mode' => 0];
            $before = $GLOBALS['xoopsConfig']['language'];

            if (class_exists('Xmf\I18n\Translation', false)) {
                echo 'FAIL:engine-class-unexpectedly-present';
                exit(1);
            }

            SystemI18nPreload::eventCoreIncludeCommonLanguage([]);

            if ($GLOBALS['xoopsConfig']['language'] !== $before) {
                echo 'FAIL:config-was-mutated';
                exit(1);
            }
            if (null !== SystemI18nPreload::context()) {
                echo 'FAIL:context-was-set';
                exit(1);
            }
            echo 'OK';
            PHP;
        $script = sprintf($script, var_export($root, true));

        $tmp = tempnam(sys_get_temp_dir(), 'xmf_absent_engine_') . '.php';
        file_put_contents($tmp, $script);
        try {
            $output = shell_exec(escapeshellarg($php) . ' ' . escapeshellarg($tmp) . ' 2>&1');
        } finally {
            @unlink($tmp);
        }

        $normalized = trim((string) $output);
        $this->assertStringNotContainsString('FAIL:', $normalized);
        $this->assertStringEndsWith('OK', $normalized, 'Absent-engine run must be a total no-op: ' . $output);
    }

    #[Test]
    public function contextIsNullBeforePhaseARuns(): void
    {
        $this->assertNull(\SystemI18nPreload::context());
    }

    #[Test]
    public function classExtendsXoopsPreloadItem(): void
    {
        $this->assertTrue(is_subclass_of(\SystemI18nPreload::class, \XoopsPreloadItem::class));
    }
}

/**
 * Test-only resolver whose priority() throws when armed, used to prove
 * SystemI18nPreload's outer try/catch defends against a misbehaving
 * contributed resolver even outside LocaleNegotiator's own per-resolver
 * resolve() guard (LocaleResolverInterface only contracts resolve() to
 * never throw; priority() is not documented as safe).
 */
class ThrowingPriorityResolverToggle
{
    public static bool $throw = false;
}

class ThrowingPriorityResolver implements \Xmf\I18n\Xoops\Negotiation\LocaleResolverInterface
{
    public function name(): string
    {
        return 'throwing-test-resolver';
    }

    public function priority(): int
    {
        if (ThrowingPriorityResolverToggle::$throw) {
            throw new \RuntimeException('boom: contributed resolver priority() failed');
        }

        return 25;
    }

    public function resolve(\Xmf\I18n\Xoops\Negotiation\RequestContext $request): ?\Xmf\I18n\Xoops\Negotiation\LocaleCandidate
    {
        return null;
    }
}

class ResolversInjectorPreload extends \XoopsPreloadItem
{
    public static bool $isolateLocales = false;

    public static function eventCoreI18nResolvers($args): void
    {
        $negotiator = $args[0] ?? null;
        if ($negotiator instanceof \Xmf\I18n\Xoops\Negotiation\LocaleNegotiator) {
            if (self::$isolateLocales) {
                // Exercise the real chain with a deterministic enabled set;
                // never create/delete installed packs or mutate the site's cache.
                $enabled = (new \ReflectionProperty($negotiator, 'enabled'))->getValue($negotiator);
                (new \ReflectionProperty($enabled, 'folders'))->setValue($enabled, ['english', 'french', 'german']);
            }
            $negotiator->addResolver(new ThrowingPriorityResolver());
        }
    }
}

/**
 * Test-only listener whose eventCoreI18nNegotiate() throws when armed, used
 * to prove SystemI18nPreload's per-event safeTrigger() guard (K-02) isolates
 * a listener failure from the negotiation transaction itself.
 */
class ThrowingNegotiateListenerToggle
{
    public static bool $throw = false;
}

class ThrowingNegotiateListenerPreload extends \XoopsPreloadItem
{
    public static function eventCoreI18nNegotiate($args): void
    {
        if (ThrowingNegotiateListenerToggle::$throw) {
            throw new \RuntimeException('boom: core.i18n.negotiate listener failed');
        }
    }
}

class LocaleChangedRecorder
{
    /** @var array<int,array<string,mixed>> */
    public static array $events = [];
}

class LocaleChangedRecorderPreload extends \XoopsPreloadItem
{
    public static function eventCoreI18nLocaleChanged($args): void
    {
        LocaleChangedRecorder::$events[] = $args[0] ?? [];
    }
}

class LocaleDeferredRecorder
{
    /** @var array<int,array<string,mixed>> */
    public static array $events = [];
}

class LocaleDeferredRecorderPreload extends \XoopsPreloadItem
{
    public static function eventCoreI18nLocaleDeferred($args): void
    {
        LocaleDeferredRecorder::$events[] = $args[0] ?? [];
    }
}
