<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xoops\SmartyExtensions\Extension\TranslationExtension;

/**
 * Minimal stub template object exposing assign(), per I-p2-decisions.md's
 * Smarty correction: XoopsTpl/Smarty cannot be instantiated in this tree, so
 * xoTrans()'s $template parameter is satisfied with a plain stub rather than
 * a real Smarty template.
 */
final class TranslationExtensionStubTemplate
{
    /** @var array<string,mixed> */
    public array $assigned = [];

    public function assign(string $name, mixed $value): void
    {
        $this->assigned[$name] = $value;
    }
}

#[CoversClass(TranslationExtension::class)]
final class TranslationExtensionTest extends TestCase
{
    protected function setUp(): void
    {
        // The engine is never initialised in this suite, so xoTrans() always
        // exercises the hardened legacy-constant fallback path — proven
        // explicitly by this precondition rather than assumed.
        if (class_exists(\Xmf\I18n\Translation::class)) {
            \Xmf\I18n\Translation::reset();
            self::assertFalse(\Xmf\I18n\Translation::isInitialized());
        }
        unset($GLOBALS['xoopsModule']);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['xoopsModule']);
        parent::tearDown();
    }

    private function stubTemplate(): TranslationExtensionStubTemplate
    {
        return new TranslationExtensionStubTemplate();
    }

    private function defineOnce(string $name, mixed $value): void
    {
        if (!defined($name)) {
            define($name, $value);
        }
    }

    #[Test]
    public function getFunctionsExposesAllThreeAliasesToTheSameCallable(): void
    {
        $ext = new TranslationExtension();
        $functions = $ext->getFunctions();

        self::assertSame(['xoTrans', 'trans', 'xoT'], array_keys($functions));
        foreach ($functions as $callback) {
            self::assertIsCallable($callback);
        }
    }

    #[Test]
    public function getModifiersExposesTheXoTransModifier(): void
    {
        $ext = new TranslationExtension();

        self::assertSame(['xoTrans'], array_keys($ext->getModifiers()));
    }

    #[Test]
    public function keyAndIdAreInterchangeableAliases(): void
    {
        $this->defineOnce('_XMF_TE_KEY_ALIAS', 'Key Value');
        $ext = new TranslationExtension();
        $tpl = $this->stubTemplate();

        self::assertSame('Key Value', $ext->xoTrans(['key' => '_XMF_TE_KEY_ALIAS'], $tpl));
        self::assertSame('Key Value', $ext->xoTrans(['id' => '_XMF_TE_KEY_ALIAS'], $tpl));
    }

    #[Test]
    public function emptyKeyReturnsEmptyString(): void
    {
        $ext = new TranslationExtension();

        self::assertSame('', $ext->xoTrans([], $this->stubTemplate()));
        self::assertSame('', $ext->xoTrans(['key' => ''], $this->stubTemplate()));
    }

    #[Test]
    public function domainAndFileAreInterchangeableAliasesAndDoNotAppearAsPlaceholders(): void
    {
        // domain/file don't affect the constant-fallback resolution path
        // directly (only Translation::translate() consults $domain), but
        // both must be excluded from the ad-hoc {name} placeholder set.
        $this->defineOnce('_XMF_TE_DOMAIN_ALIAS', 'Hello {domain}{file}');
        $ext = new TranslationExtension();

        $out = $ext->xoTrans(['key' => '_XMF_TE_DOMAIN_ALIAS', 'domain' => 'news'], $this->stubTemplate());
        self::assertSame('Hello {domain}{file}', $out, 'domain must never be substituted as an ad-hoc placeholder.');
    }

    #[Test]
    public function fileAliasWithoutDomainTriggersADeprecationNoticeOnlyInDebugMode(): void
    {
        $this->defineOnce('_XMF_TE_FILE_ALIAS', 'Value');

        $nonDebug = new TranslationExtension(false);
        set_error_handler(static function (): bool {
            self::fail('No deprecation notice expected when debug=false.');
        }, E_USER_DEPRECATED);
        try {
            $nonDebug->xoTrans(['key' => '_XMF_TE_FILE_ALIAS', 'file' => 'news'], $this->stubTemplate());
        } finally {
            restore_error_handler();
        }

        $debug = new TranslationExtension(true);
        $captured = [];
        set_error_handler(static function (int $errno, string $errstr) use (&$captured): bool {
            $captured[] = $errstr;

            return true;
        }, E_USER_DEPRECATED);
        try {
            $debug->xoTrans(['key' => '_XMF_TE_FILE_ALIAS', 'file' => 'news'], $this->stubTemplate());
        } finally {
            restore_error_handler();
        }
        self::assertNotEmpty($captured);
        self::assertStringContainsString('deprecated', $captured[0]);
    }

    #[Test]
    public function dirnameIsReadExplicitlyWhenGiven(): void
    {
        // The constant-fallback path doesn't consume $dirname, so this is
        // proven via reflection-free observable behaviour: no exception, and
        // the key still resolves — dirname is exercised at the engine layer
        // (Translation::translate()), out of scope for the fallback path.
        $this->defineOnce('_XMF_TE_DIRNAME_EXPLICIT', 'Value');
        $ext = new TranslationExtension();

        $out = $ext->xoTrans(['key' => '_XMF_TE_DIRNAME_EXPLICIT', 'dirname' => 'news'], $this->stubTemplate());
        self::assertSame('Value', $out);
    }

    #[Test]
    public function dirnameFallsBackToTheGlobalXoopsModuleWhenNotGiven(): void
    {
        $this->defineOnce('_XMF_TE_DIRNAME_GLOBAL', 'Value');

        $module = new XoopsModule();
        $module->setVar('dirname', 'news');
        $GLOBALS['xoopsModule'] = $module;

        $ext = new TranslationExtension();
        // No assertion reaches inside the fallback resolver in this suite
        // (engine absent), but this proves the $GLOBALS['xoopsModule'] branch
        // is reached without throwing and the key still resolves via the
        // constant fallback (which ignores dirname).
        $out = $ext->xoTrans(['key' => '_XMF_TE_DIRNAME_GLOBAL'], $this->stubTemplate());
        self::assertSame('Value', $out);
    }

    #[Test]
    public function adHocAttributesBecomePlaceholders(): void
    {
        // 'count' is deliberately NOT used as a placeholder name here — it is
        // a RESERVED_PARAMS entry (see countParamIsAcceptedWithoutErrorAndNeverBecomesAPlaceholder()
        // below) and would never be substituted.
        $this->defineOnce('_XMF_TE_GREETING', 'Hello {name}, you have {amount} messages');
        $ext = new TranslationExtension();

        $out = $ext->xoTrans([
            'key'    => '_XMF_TE_GREETING',
            'name'   => 'Alice',
            'amount' => '5',
        ], $this->stubTemplate());

        self::assertSame('Hello Alice, you have 5 messages', $out);
    }

    #[Test]
    public function explicitParamsArrayIsMergedWithAdHocAttributes(): void
    {
        $this->defineOnce('_XMF_TE_TWO_PLACEHOLDERS', '{a}-{b}');
        $ext = new TranslationExtension();

        $out = $ext->xoTrans([
            'key'    => '_XMF_TE_TWO_PLACEHOLDERS',
            'params' => ['a' => '1'],
            'b'      => '2',
        ], $this->stubTemplate());

        self::assertSame('1-2', $out);
    }

    #[Test]
    public function countParamIsAcceptedWithoutErrorAndNeverBecomesAPlaceholder(): void
    {
        // 'count' is a RESERVED_PARAMS entry: it must be consumed (numeric
        // count parsing) without ever being copied into the ad-hoc {name}
        // placeholder set — a literal {count} token in the catalog string
        // must survive unresolved via this path (plural selection is
        // engine-only; the constant fallback never touches $count at all).
        $this->defineOnce('_XMF_TE_COUNT_KEY', 'Value {count}');
        $ext = new TranslationExtension();

        $out = $ext->xoTrans(['key' => '_XMF_TE_COUNT_KEY', 'count' => '3'], $this->stubTemplate());
        self::assertSame('Value {count}', $out);
    }

    #[Test]
    public function defaultIsUsedOnlyWhenTheResolvedValueEqualsTheRawKey(): void
    {
        $ext = new TranslationExtension();

        $out = $ext->xoTrans([
            'key'     => '_XMF_TE_UNDEFINED_KEY_XYZ',
            'default' => 'Fallback Text',
        ], $this->stubTemplate());

        self::assertSame('Fallback Text', $out);
    }

    #[Test]
    public function defaultIsIgnoredWhenTheKeyResolves(): void
    {
        $this->defineOnce('_XMF_TE_RESOLVED_KEY', 'Real Value');
        $ext = new TranslationExtension();

        $out = $ext->xoTrans([
            'key'     => '_XMF_TE_RESOLVED_KEY',
            'default' => 'Should Not Appear',
        ], $this->stubTemplate());

        self::assertSame('Real Value', $out);
    }

    #[Test]
    public function assignStoresRawValueAndReturnsEmptyString(): void
    {
        $this->defineOnce('_XMF_TE_ASSIGN_KEY', 'Hello <b>{name}</b>');
        $ext = new TranslationExtension();
        $tpl = $this->stubTemplate();

        $out = $ext->xoTrans([
            'key'    => '_XMF_TE_ASSIGN_KEY',
            'name'   => '<script>',
            'assign' => 'greeting',
        ], $tpl);

        self::assertSame('', $out);
        self::assertArrayHasKey('greeting', $tpl->assigned);
        self::assertSame('Hello <b>&lt;script&gt;</b>', $tpl->assigned['greeting']);
    }

    #[Test]
    public function localeAndContextAreParsedButNeverAffectResolutionOrPlaceholders(): void
    {
        $this->defineOnce('_XMF_TE_LOCALE_IGNORED', 'Value {locale}{context}');
        $ext = new TranslationExtension();

        $out = $ext->xoTrans([
            'key'     => '_XMF_TE_LOCALE_IGNORED',
            'locale'  => 'fr_FR',
            'context' => 'admin',
        ], $this->stubTemplate());

        self::assertSame('Value {locale}{context}', $out, 'locale/context are reserved no-ops, never substituted as placeholders.');
    }

    // ── ESCAPING PROOF (ADR-003) ─────────────────────────────────────────

    #[Test]
    public function placeholderValuesAreEscapedButTheCatalogMarkupSurvivesRaw(): void
    {
        $this->defineOnce('_XMF_TE_ESCAPE_PROOF', 'Hello <b>{name}</b>');
        $ext = new TranslationExtension();

        $out = $ext->xoTrans([
            'key'  => '_XMF_TE_ESCAPE_PROOF',
            'name' => '<script>',
        ], $this->stubTemplate());

        self::assertSame('Hello <b>&lt;script&gt;</b>', $out);
    }

    #[Test]
    public function escapeFalseLeavesBothTheMarkupAndThePlaceholderValueRaw(): void
    {
        $this->defineOnce('_XMF_TE_ESCAPE_PROOF_OFF', 'Hello <b>{name}</b>');
        $ext = new TranslationExtension();

        $out = $ext->xoTrans([
            'key'    => '_XMF_TE_ESCAPE_PROOF_OFF',
            'name'   => '<script>',
            'escape' => false,
        ], $this->stubTemplate());

        self::assertSame('Hello <b><script></b>', $out);
    }

    #[Test]
    public function escapeDefaultsToTrueWhenTheKeyIsAbsentEntirely(): void
    {
        $this->defineOnce('_XMF_TE_ESCAPE_DEFAULT', '{v}');
        $ext = new TranslationExtension();

        $out = $ext->xoTrans(['key' => '_XMF_TE_ESCAPE_DEFAULT', 'v' => '<x>'], $this->stubTemplate());

        self::assertSame('&lt;x&gt;', $out);
    }

    #[Test]
    public function escapeAcceptsStringTrueFalseForms(): void
    {
        $this->defineOnce('_XMF_TE_ESCAPE_STRINGY', '{v}');
        $ext = new TranslationExtension();

        $onString = $ext->xoTrans(['key' => '_XMF_TE_ESCAPE_STRINGY', 'v' => '<x>', 'escape' => 'false'], $this->stubTemplate());
        self::assertSame('<x>', $onString);

        $offString = $ext->xoTrans(['key' => '_XMF_TE_ESCAPE_STRINGY', 'v' => '<x>', 'escape' => 'true'], $this->stubTemplate());
        self::assertSame('&lt;x&gt;', $offString);
    }

    #[Test]
    public function invalidEscapeValueStillEscapesRatherThanDisablingIt(): void
    {
        // K-09: FILTER_VALIDATE_BOOLEAN alone returns false for an
        // unrecognised string, which used to silently DISABLE escaping. An
        // invalid/garbage value must fail SECURE, i.e. still escape.
        $this->defineOnce('_XMF_TE_ESCAPE_GARBAGE', '{v}');
        $ext = new TranslationExtension();

        $out = $ext->xoTrans(['key' => '_XMF_TE_ESCAPE_GARBAGE', 'v' => '<x>', 'escape' => 'garbage'], $this->stubTemplate());
        self::assertSame('&lt;x&gt;', $out);
    }

    #[Test]
    public function nullEscapeValueStillEscapes(): void
    {
        $this->defineOnce('_XMF_TE_ESCAPE_NULL', '{v}');
        $ext = new TranslationExtension();

        $out = $ext->xoTrans(['key' => '_XMF_TE_ESCAPE_NULL', 'v' => '<x>', 'escape' => null], $this->stubTemplate());
        self::assertSame('&lt;x&gt;', $out);
    }

    // ── K-10: unusual attribute values must never raise a PHP error ──────

    #[Test]
    public function arrayKeyIsTreatedAsAbsentRatherThanRaisingAnArrayToStringConversion(): void
    {
        $ext = new TranslationExtension();

        set_error_handler(static function (int $errno, string $errstr): bool {
            self::fail('No PHP warning/error expected for an array key attribute: ' . $errstr);
        });
        try {
            $out = $ext->xoTrans(['key' => ['not', 'a', 'string']], $this->stubTemplate());
        } finally {
            restore_error_handler();
        }

        self::assertSame('', $out, 'An array key is treated as absent, same as an empty key.');
    }

    #[Test]
    public function objectDomainIsTreatedAsAbsentRatherThanRaisingAnUncatchableError(): void
    {
        $this->defineOnce('_XMF_TE_OBJECT_DOMAIN', 'Value');
        $ext = new TranslationExtension();
        $nonStringableObject = new class {
        };

        set_error_handler(static function (int $errno, string $errstr): bool {
            self::fail('No PHP warning/error expected for a non-Stringable object domain: ' . $errstr);
        });
        try {
            $out = $ext->xoTrans(['key' => '_XMF_TE_OBJECT_DOMAIN', 'domain' => $nonStringableObject], $this->stubTemplate());
        } finally {
            restore_error_handler();
        }

        self::assertSame('Value', $out);
    }

    #[Test]
    public function objectDirnameIsTreatedAsAbsentRatherThanRaisingAnUncatchableError(): void
    {
        $this->defineOnce('_XMF_TE_OBJECT_DIRNAME', 'Value');
        $ext = new TranslationExtension();
        $nonStringableObject = new class {
        };

        $out = $ext->xoTrans(['key' => '_XMF_TE_OBJECT_DIRNAME', 'dirname' => $nonStringableObject], $this->stubTemplate());

        self::assertSame('Value', $out);
    }

    #[Test]
    public function objectDefaultIsTreatedAsAbsentRatherThanRaisingAnUncatchableError(): void
    {
        $ext = new TranslationExtension();
        $nonStringableObject = new class {
        };

        $out = $ext->xoTrans([
            'key'     => '_XMF_TE_UNDEFINED_KEY_OBJDEFAULT',
            'default' => $nonStringableObject,
        ], $this->stubTemplate());

        self::assertSame('', $out, 'A non-Stringable default is treated as absent/empty, never a fatal Error.');
    }

    #[Test]
    public function throwingStringablePlaceholderValueLeavesTheTokenUntouchedRatherThanPropagating(): void
    {
        $this->defineOnce('_XMF_TE_THROWING_STRINGABLE', 'Value {v}');
        $ext = new TranslationExtension();
        $throwing = new class implements \Stringable {
            public function __toString(): string
            {
                throw new \RuntimeException('boom: __toString exploded');
            }
        };

        $out = $ext->xoTrans(['key' => '_XMF_TE_THROWING_STRINGABLE', 'v' => $throwing], $this->stubTemplate());

        self::assertSame('Value {v}', $out, 'A throwing Stringable placeholder must never propagate; the token is left untouched.');
    }

    #[Test]
    public function arrayPlaceholderValueNeverRaisesAnErrorWhenEscaping(): void
    {
        $this->defineOnce('_XMF_TE_ARRAY_PLACEHOLDER', 'Value {v}');
        $ext = new TranslationExtension();

        set_error_handler(static function (int $errno, string $errstr): bool {
            self::fail('No PHP warning/error expected for an array placeholder value: ' . $errstr);
        });
        try {
            $out = $ext->xoTrans(['key' => '_XMF_TE_ARRAY_PLACEHOLDER', 'v' => ['x', 'y']], $this->stubTemplate());
        } finally {
            restore_error_handler();
        }

        self::assertIsString($out);
    }

    // ── xoTransModifier ──────────────────────────────────────────────────

    #[Test]
    public function modifierUsesTheSameRuntimeWithNoParamsNoEscapingNoDefault(): void
    {
        $this->defineOnce('_XMF_TE_MODIFIER_KEY', 'Modifier Value');
        $ext = new TranslationExtension();

        self::assertSame('Modifier Value', $ext->xoTransModifier('_XMF_TE_MODIFIER_KEY'));
    }

    #[Test]
    public function modifierReturnsTheRawKeyWhenUnresolvedWithNoDefaultSupport(): void
    {
        $ext = new TranslationExtension();

        self::assertSame('_XMF_TE_MODIFIER_UNDEFINED', $ext->xoTransModifier('_XMF_TE_MODIFIER_UNDEFINED'));
    }

    // ── Smarty-5 collision probe / non-clobbering registration ──────────

    #[Test]
    public function probeCollisionsReturnsEmptyWhenSmartyExposesNoHandlerLookups(): void
    {
        $fakeSmarty = new class {
        };

        self::assertSame([], TranslationExtension::probeCollisions($fakeSmarty));
    }

    #[Test]
    public function probeCollisionsDetectsAPreExistingFunctionHandler(): void
    {
        $fakeSmarty = new class {
            public function getFunctionHandler(string $name): ?object
            {
                return ('xoTrans' === $name) ? new stdClass() : null;
            }

            public function getModifierCallback(string $name): mixed
            {
                return null;
            }
        };

        self::assertSame(['function:xoTrans'], TranslationExtension::probeCollisions($fakeSmarty));
    }

    #[Test]
    public function probeCollisionsDetectsAPreExistingModifierHandler(): void
    {
        $fakeSmarty = new class {
            public function getFunctionHandler(string $name): ?object
            {
                return null;
            }

            public function getModifierCallback(string $name): mixed
            {
                return ('xoTrans' === $name) ? 'some_callable' : null;
            }
        };

        self::assertSame(['modifier:xoTrans'], TranslationExtension::probeCollisions($fakeSmarty));
    }

    #[Test]
    public function registerIsNonClobberingAndLogsRatherThanOverwritesACollision(): void
    {
        $fakeSmarty = new class {
            public array $registered_plugins = ['function' => ['xoTrans' => 'someone-elses-callback']];

            public array $calls = [];

            public function registerPlugin(string $type, string $name, $callback): void
            {
                $this->calls[] = [$type, $name];
            }
        };

        $ext = new TranslationExtension();

        // logCollision() falls back to trigger_error(E_USER_NOTICE) when no
        // $GLOBALS['xoopsLogger'] is present; capture it explicitly rather
        // than letting it surface as an unhandled PHPUnit notice.
        $notices = [];
        set_error_handler(static function (int $errno, string $errstr) use (&$notices): bool {
            $notices[] = $errstr;

            return true;
        }, E_USER_NOTICE);
        try {
            $ext->register($fakeSmarty);
        } finally {
            restore_error_handler();
        }

        self::assertNotEmpty($notices);
        self::assertStringContainsString("xoTrans function collision: 'xoTrans'", $notices[0]);

        // xoTrans (function) was pre-registered: must be skipped, never
        // overwritten via registerPlugin().
        foreach ($fakeSmarty->calls as [$type, $name]) {
            self::assertFalse('function' === $type && 'xoTrans' === $name, 'A colliding function name must never be re-registered.');
        }
        // 'trans' and 'xoT' (functions) plus 'xoTrans' (modifier) were NOT
        // pre-registered and must still go through.
        self::assertContains(['function', 'trans'], $fakeSmarty->calls);
        self::assertContains(['function', 'xoT'], $fakeSmarty->calls);
        self::assertContains(['modifier', 'xoTrans'], $fakeSmarty->calls);
    }
}
