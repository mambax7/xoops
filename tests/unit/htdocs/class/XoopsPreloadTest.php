<?php

declare(strict_types=1);

namespace xoopsclass;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use XoopsPreload;
use XoopsPreloadItem;

/**
 * XoopsPreload whose database read returns a fixture result and counts the reads.
 */
final class ActiveModulesReadProbe extends XoopsPreload
{
    public int $reads = 0;

    /**
     * @param array|null $databaseList what the database read returns
     * @throws void
     */
    public function __construct(private readonly ?array $databaseList)
    {
        parent::__construct();
    }

    protected function readActiveModules(): ?array
    {
        ++$this->reads;

        return $this->databaseList;
    }
}

/**
 * Test preload class used to verify event triggering.
 *
 * Defines static event methods that record whether they were called and
 * what arguments they received.
 */
class TestEventPreload extends \XoopsPreloadItem
{
    /** @var bool */
    public static $called = false;

    /** @var array */
    public static $args = [];

    /** @var int */
    public static $callCount = 0;

    public static function reset(): void
    {
        self::$called    = false;
        self::$args      = [];
        self::$callCount = 0;
    }

    /**
     * @param array $args
     */
    public static function eventTestaction($args): void
    {
        self::$called = true;
        self::$args   = $args;
        self::$callCount++;
    }
}

/**
 * Second test preload class to verify multiple handlers on the same event.
 */
class TestEventPreloadSecond extends \XoopsPreloadItem
{
    /** @var bool */
    public static $called = false;

    /** @var array */
    public static $args = [];

    public static function reset(): void
    {
        self::$called = false;
        self::$args   = [];
    }

    /**
     * @param array $args
     */
    public static function eventTestaction($args): void
    {
        self::$called = true;
        self::$args   = $args;
    }
}

/**
 * Comprehensive unit tests for XoopsPreload and XoopsPreloadItem.
 *
 * XoopsPreload is a singleton event dispatcher. During construction it scans
 * active modules for preload files, discovers event methods (those starting
 * with "event"), and stores them keyed by normalized event name. triggerEvent()
 * normalizes the event name (dots removed, lowercased) and calls all registered
 * handlers.
 *
 * Since the real constructor depends on the module filesystem and cache, most
 * event registration/triggering tests use reflection to inject handlers directly
 * into the _events array.
 *
 * Tested API:
 *   - getInstance()        Singleton accessor
 *   - triggerEvent()       Event dispatch with name normalization
 *   - _events injection    Via reflection, to test handler invocation
 *   - XoopsPreloadItem     Base class instantiation
 *
 */
#[CoversClass(XoopsPreload::class)]
#[CoversClass(XoopsPreloadItem::class)]
class XoopsPreloadTest extends TestCase
{
    /**
     * Save the original _events so we can restore them after each test.
     *
     * @var array
     */
    private $originalEvents;
    private $originalPreloads;

    protected function setUp(): void
    {
        $instance = XoopsPreload::getInstance();
        $ref  = new ReflectionClass($instance);

        // Save original events and preloads
        $eventsProp = $ref->getProperty('_events');
        $this->originalEvents = $eventsProp->getValue($instance);

        $preloadsProp = $ref->getProperty('_preloads');
        $this->originalPreloads = $preloadsProp->getValue($instance);

        // Reset test preload state
        TestEventPreload::reset();
        TestEventPreloadSecond::reset();
    }

    protected function tearDown(): void
    {
        // Restore original events and preloads to avoid polluting other tests
        $instance = XoopsPreload::getInstance();
        $ref  = new ReflectionClass($instance);

        $eventsProp = $ref->getProperty('_events');
        $eventsProp->setValue($instance, $this->originalEvents);

        $preloadsProp = $ref->getProperty('_preloads');
        $preloadsProp->setValue($instance, $this->originalPreloads);
    }

    // ---------------------------------------------------------------
    //  getInstance() tests
    // ---------------------------------------------------------------

    /**
     * getInstance() must return an XoopsPreload instance.
     */
    public function testGetInstanceReturnsXoopsPreloadInstance(): void
    {
        $instance = XoopsPreload::getInstance();
        $this->assertInstanceOf(XoopsPreload::class, $instance);
    }

    /**
     * getInstance() must return the same instance on multiple calls (singleton).
     */
    public function testGetInstanceReturnsSameInstanceOnMultipleCalls(): void
    {
        $first  = XoopsPreload::getInstance();
        $second = XoopsPreload::getInstance();
        $third  = XoopsPreload::getInstance();

        $this->assertSame($first, $second, 'First and second should be the same instance');
        $this->assertSame($second, $third, 'Second and third should be the same instance');
    }

    /**
     * The singleton instance has _preloads and _events as public arrays.
     */
    public function testInstanceHasPublicPreloadsAndEventsArrays(): void
    {
        $instance = XoopsPreload::getInstance();
        $this->assertIsArray($instance->_preloads);
        $this->assertIsArray($instance->_events);
    }

    // ---------------------------------------------------------------
    //  triggerEvent() — name normalization tests
    // ---------------------------------------------------------------

    /**
     * triggerEvent() normalizes the event name by removing dots and lowercasing.
     * "test.dotted.event" becomes "testdottedevent".
     */
    public function testTriggerEventNormalizesDotsAndCase(): void
    {
        $instance = XoopsPreload::getInstance();

        // Inject a handler for the normalized name
        $this->injectEvent('testdottedevent', TestEventPreload::class, 'eventTestaction');

        // Trigger with dotted, mixed-case name
        $instance->triggerEvent('test.dotted.event');

        $this->assertTrue(TestEventPreload::$called, 'Handler should be called for normalized event name');
    }

    /**
     * triggerEvent() with an uppercase event name is normalized correctly.
     */
    public function testTriggerEventNormalizesUpperCase(): void
    {
        $instance = XoopsPreload::getInstance();

        $this->injectEvent('testuppercase', TestEventPreload::class, 'eventTestaction');

        $instance->triggerEvent('TEST.UPPER.CASE');

        $this->assertTrue(TestEventPreload::$called, 'Uppercase event name should be normalized and matched');
    }

    /**
     * triggerEvent() for a non-existent event does not throw or error.
     */
    public function testTriggerEventForNonExistentEventDoesNotError(): void
    {
        $instance = XoopsPreload::getInstance();

        // This should simply do nothing, no exception
        $instance->triggerEvent('completely.nonexistent.event.xyz');

        // If we got here, no error was thrown
        $this->assertTrue(true, 'Triggering a non-existent event should be a no-op');
    }

    /**
     * triggerEvent() with empty string event name does not error.
     */
    public function testTriggerEventWithEmptyStringDoesNotError(): void
    {
        $instance = XoopsPreload::getInstance();

        $instance->triggerEvent('');

        $this->assertTrue(true, 'Empty event name should not cause errors');
    }

    // ---------------------------------------------------------------
    //  triggerEvent() — handler invocation tests
    // ---------------------------------------------------------------

    /**
     * triggerEvent() calls the registered handler.
     */
    public function testTriggerEventCallsRegisteredHandler(): void
    {
        $instance = XoopsPreload::getInstance();

        $this->injectEvent('testaction', TestEventPreload::class, 'eventTestaction');

        $this->assertFalse(TestEventPreload::$called, 'Precondition: handler not yet called');

        $instance->triggerEvent('testaction');

        $this->assertTrue(TestEventPreload::$called, 'Handler should be called after triggerEvent');
    }

    /**
     * triggerEvent() passes the args array to the handler.
     */
    public function testTriggerEventPassesArgsToHandler(): void
    {
        $instance = XoopsPreload::getInstance();

        $this->injectEvent('testaction', TestEventPreload::class, 'eventTestaction');

        $testArgs = ['key' => 'value', 'number' => 42];
        $instance->triggerEvent('testaction', $testArgs);

        $this->assertSame($testArgs, TestEventPreload::$args, 'Args should be passed through to handler');
    }

    /**
     * triggerEvent() passes empty args by default.
     */
    public function testTriggerEventDefaultArgsIsEmptyArray(): void
    {
        $instance = XoopsPreload::getInstance();

        $this->injectEvent('testaction', TestEventPreload::class, 'eventTestaction');

        $instance->triggerEvent('testaction');

        $this->assertSame([], TestEventPreload::$args, 'Default args should be empty array');
    }

    /**
     * Multiple handlers on the same event are all called.
     */
    public function testTriggerEventCallsMultipleHandlers(): void
    {
        $instance = XoopsPreload::getInstance();

        // Inject both handlers for the same event
        $ref  = new ReflectionClass($instance);
        $prop = $ref->getProperty('_events');
        $events = $prop->getValue($instance);

        $events['testaction'] = [
            ['class_name' => TestEventPreload::class, 'method' => 'eventTestaction'],
            ['class_name' => TestEventPreloadSecond::class, 'method' => 'eventTestaction'],
        ];
        $prop->setValue($instance, $events);

        $instance->triggerEvent('testaction', ['shared' => true]);

        $this->assertTrue(TestEventPreload::$called, 'First handler should be called');
        $this->assertTrue(TestEventPreloadSecond::$called, 'Second handler should be called');
        $this->assertSame(['shared' => true], TestEventPreload::$args);
        $this->assertSame(['shared' => true], TestEventPreloadSecond::$args);
    }

    /**
     * Triggering the same event multiple times calls the handler each time.
     */
    public function testTriggerEventCanBeCalledMultipleTimes(): void
    {
        $instance = XoopsPreload::getInstance();

        $this->injectEvent('testaction', TestEventPreload::class, 'eventTestaction');

        $instance->triggerEvent('testaction');
        $instance->triggerEvent('testaction');
        $instance->triggerEvent('testaction');

        $this->assertSame(3, TestEventPreload::$callCount, 'Handler should be called once per trigger');
    }

    /**
     * triggerEvent() with a dotted name triggers the handler registered under
     * the normalized (dotless) key.
     */
    public function testTriggerEventWithDotsMatchesNormalizedKey(): void
    {
        $instance = XoopsPreload::getInstance();

        // Register under the normalized key (use a unique test event name to
        // avoid triggering real module preload handlers)
        $this->injectEvent('testincludefakestart', TestEventPreload::class, 'eventTestaction');

        // Trigger with the dotted version
        $instance->triggerEvent('test.include.fake.start');

        $this->assertTrue(TestEventPreload::$called, 'Dotted event name should match the normalized key');
    }

    // ---------------------------------------------------------------
    //  _events and _preloads structure tests
    // ---------------------------------------------------------------

    /**
     * The _events array uses normalized event names as keys.
     */
    public function testEventsArrayKeysAreNormalized(): void
    {
        $instance = XoopsPreload::getInstance();

        foreach (array_keys($instance->_events) as $key) {
            $this->assertSame(
                strtolower($key),
                $key,
                "Event key '{$key}' should be lowercase"
            );
            $this->assertFalse(
                strpos($key, '.') !== false,
                "Event key '{$key}' should not contain dots"
            );
        }
    }

    /**
     * Each entry in _events is an array of handler definitions.
     */
    public function testEventsArrayValuesAreArraysOfHandlers(): void
    {
        $instance = XoopsPreload::getInstance();

        foreach ($instance->_events as $eventName => $handlers) {
            $this->assertIsArray($handlers, "Handlers for '{$eventName}' should be an array");
            foreach ($handlers as $i => $handler) {
                $this->assertArrayHasKey(
                    'class_name',
                    $handler,
                    "Handler [{$i}] for '{$eventName}' must have 'class_name'"
                );
                $this->assertArrayHasKey(
                    'method',
                    $handler,
                    "Handler [{$i}] for '{$eventName}' must have 'method'"
                );
            }
        }
    }

    /**
     * The _preloads array entries have 'module' and 'file' keys.
     */
    public function testPreloadsArrayEntriesHaveModuleAndFileKeys(): void
    {
        $instance = XoopsPreload::getInstance();

        // If no preloads were discovered at boot, inject one via reflection
        // so we test the real _preloads array contract, not a local fixture
        if (empty($instance->_preloads)) {
            $ref  = new ReflectionClass($instance);
            $prop = $ref->getProperty('_preloads');
            $prop->setValue($instance, [
                ['module' => 'system', 'file' => 'test_preload'],
            ]);
        }

        foreach ($instance->_preloads as $i => $preload) {
            $this->assertArrayHasKey('module', $preload, "Preload [{$i}] must have 'module' key");
            $this->assertArrayHasKey('file', $preload, "Preload [{$i}] must have 'file' key");
        }
    }

    // ---------------------------------------------------------------
    //  XoopsPreloadItem tests
    // ---------------------------------------------------------------

    /**
     * XoopsPreloadItem can be instantiated.
     */
    public function testXoopsPreloadItemCanBeInstantiated(): void
    {
        $item = new XoopsPreloadItem();
        $this->assertInstanceOf(XoopsPreloadItem::class, $item);
    }

    /**
     * XoopsPreloadItem constructor exists and is public.
     */
    public function testXoopsPreloadItemConstructorIsPublic(): void
    {
        $ref = new ReflectionClass(XoopsPreloadItem::class);
        $constructor = $ref->getConstructor();

        $this->assertNotNull($constructor, 'XoopsPreloadItem should have a constructor');
        $this->assertTrue($constructor->isPublic(), 'Constructor should be public');
    }

    /**
     * TestEventPreload extends XoopsPreloadItem.
     */
    public function testTestPreloadExtendsXoopsPreloadItem(): void
    {
        $preload = new TestEventPreload();
        $this->assertInstanceOf(XoopsPreloadItem::class, $preload);
    }

    // ---------------------------------------------------------------
    //  XoopsPreload constructor is protected (singleton enforcement)
    // ---------------------------------------------------------------

    /**
     * XoopsPreload constructor is protected (cannot be called directly).
     */
    public function testXoopsPreloadConstructorIsProtected(): void
    {
        $ref = new ReflectionClass(XoopsPreload::class);
        $constructor = $ref->getConstructor();

        $this->assertNotNull($constructor, 'XoopsPreload should have a constructor');
        $this->assertTrue($constructor->isProtected(), 'Constructor should be protected');
    }

    // ---------------------------------------------------------------
    //  Active-module list when the cache entry is missing (#363)
    // ---------------------------------------------------------------

    /**
     * A missing entry is read from the database for this request only: the entry itself is
     * left to xoops_getActiveModules(), so an older read never replaces a newer list.
     */
    public function testMissingCacheEntryIsReadFromTheDatabaseForThisRequestOnly(): void
    {
        $this->withoutActiveModulesEntry(function (): void {
            $probe = new ActiveModulesReadProbe([]);
            $this->assertSame(1, $probe->reads);
            $this->assertTrue($probe->hasActiveModuleList());
            $this->assertFalse(\XoopsCache::read('system_modules_active'));
        });
    }

    public function testFailedDiscoveryLeavesNoPreloads(): void
    {
        $this->withoutActiveModulesEntry(function (): void {
            $probe = new ActiveModulesReadProbe(null);
            $this->assertSame(1, $probe->reads);
            $this->assertFalse($probe->hasActiveModuleList());
            $this->assertSame([], $probe->_preloads);
        });
    }

    /**
     * An existing entry is used as it is, without reading the database.
     */
    public function testCacheHitDoesNotReadTheDatabase(): void
    {
        $this->withoutActiveModulesEntry(function (): void {
            \XoopsCache::write('system_modules_active', ['system', 'profile']);
            $probe = new ActiveModulesReadProbe(['unused']);
            $this->assertSame(0, $probe->reads);
            $this->assertSame('ProfileCorePreload', $probe->_events['coreuserstart'][0]['class_name']);
        });
    }

    /**
     * A cached list without the System module is damaged: every installed site has System
     * active. It is treated as a missing entry, so the database list is used for this
     * request and the entry is left as it is.
     *
     * @return array<string, array{0: array<mixed>}>
     */
    public static function cachedListWithoutSystemProvider(): array
    {
        return [
            'other modules only'         => [['pm', 'profile']],
            'damaged system name'        => [['system/', 'pm']],
            'system in another case'     => [['System', 'pm']],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('cachedListWithoutSystemProvider')]
    public function testCachedListWithoutSystemIsReadFromTheDatabase(array $cached): void
    {
        $this->withoutActiveModulesEntry(function () use ($cached): void {
            \XoopsCache::write('system_modules_active', $cached);
            $probe   = new ActiveModulesReadProbe(['system', 'pm']);
            $modules = array_values(array_unique(array_column($probe->_preloads, 'module')));
            $this->assertSame(1, $probe->reads);
            $this->assertTrue($probe->hasActiveModuleList());
            $this->assertSame(['system', 'pm'], $modules);
            $this->assertSame($cached, \XoopsCache::read('system_modules_active'));
        });
    }

    /**
     * Each preload directory of the database's list is registered, in the list's order.
     */
    public function testDatabaseListRegistersPreloadsInItsOrder(): void
    {
        $this->withoutActiveModulesEntry(function (): void {
            $probe   = new ActiveModulesReadProbe(['profile', '.', 'not a module', 123, 'pm']);
            $modules = array_values(array_unique(array_column($probe->_preloads, 'module')));
            $this->assertSame(['profile', 'pm'], $modules);
        });
    }

    /**
     * Damaged names in a cached list. The first two lead back into modules/, so the
     * folder containment check alone would accept them: only the name rule stops them.
     * A backslash is a path separator on Windows only.
     *
     * @return array<string, array{0: string}>
     */
    public static function damagedCachedNameProvider(): array
    {
        return [
            'traversal'        => ['../modules/system'],
            'backslashes'      => ['..\\modules\\system'],
            'absolute path'    => [XOOPS_ROOT_PATH . '/modules/system'],
            'trailing newline' => ["system\n"],
        ];
    }

    /**
     * A damaged name in a cached list is skipped and the other names still register
     * their preloads, without a database read.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('damagedCachedNameProvider')]
    public function testDamagedCachedNameIsSkipped(string $name): void
    {
        $this->withoutActiveModulesEntry(function () use ($name): void {
            \XoopsCache::write('system_modules_active', ['system', 'pm', $name]);
            $probe   = new ActiveModulesReadProbe(['unused']);
            $modules = array_values(array_unique(array_column($probe->_preloads, 'module')));
            $this->assertSame(0, $probe->reads);
            $this->assertSame(['system', 'pm'], $modules);
        });
    }

    /**
     * An unavailable database yields a distinct failure without printing anything,
     * and hands back the caller's error handler and mysqli report mode. Each case runs in its own process with display_errors on.
     *
     * @return array<string, array{0: array<string, int|string>}>
     */
    public static function unreachableDatabaseProvider(): array
    {
        return [
            'closed port'                         => [['host' => '127.0.0.1:1', 'pconnect' => 0]],
            'persistent host prefix, persistence disabled' => [['host' => 'p:127.0.0.1:1', 'pconnect' => 1]],
        ];
    }

    /**
     * @param array<string, int|string> $spec
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unreachableDatabaseProvider')]
    public function testUnreachableDatabaseReturnsFailureQuietly(array $spec): void
    {
        if (!extension_loaded('mysqli')) {
            $this->markTestSkipped('mysqli is not loaded');
        }
        $command = escapeshellarg(PHP_BINARY)
            . ' -d display_errors=1 -d error_reporting=-1 -d mysqli.allow_persistent=0 '
            . escapeshellarg(__DIR__ . '/fixtures/preload-read-runner.php') . ' '
            . escapeshellarg(base64_encode((string) json_encode($spec)));
        $output = (string) shell_exec($command . ' 2>&1');

        $this->assertSame(
            json_encode(['modules' => null, 'reportMode' => MYSQLI_REPORT_OFF, 'handlerRestored' => true]) . "\n",
            $output
        );
    }

    /**
     * Runs $test with the active-module entry removed, then puts the entry back as it was.
     */
    private function withoutActiveModulesEntry(callable $test): void
    {
        $saved = \XoopsCache::read('system_modules_active');
        \XoopsCache::delete('system_modules_active');
        try {
            $test();
        } finally {
            \XoopsCache::delete('system_modules_active');
            if (false !== $saved) {
                \XoopsCache::write('system_modules_active', $saved);
            }
        }
    }

    // ---------------------------------------------------------------
    //  Helpers
    // ---------------------------------------------------------------

    /**
     * Inject a single event handler into the XoopsPreload _events array.
     *
     * @param string $normalizedEventName Event key (already normalized: lowercase, no dots)
     * @param string $className           Fully-qualified class name
     * @param string $methodName          Static method name
     */
    private function injectEvent(string $normalizedEventName, string $className, string $methodName): void
    {
        $instance = XoopsPreload::getInstance();
        $ref  = new ReflectionClass($instance);
        $prop = $ref->getProperty('_events');
        $events = $prop->getValue($instance);

        $events[$normalizedEventName][] = [
            'class_name' => $className,
            'method'     => $methodName,
        ];

        $prop->setValue($instance, $events);
    }

    /** Sets up modules/<name>/preloads/core.php in the real modules folder and removes it again. */
    private function withPreload(string $module, string $code, callable $check): void
    {
        $root = XOOPS_ROOT_PATH . '/modules/' . $module;
        self::assertDirectoryDoesNotExist($root);
        mkdir($root . '/preloads', 0777, true);
        file_put_contents($root . '/preloads/core.php', $code);
        $log = ini_set('error_log', $root . '/error.log');
        try {
            $check($root);
        } finally {
            ini_set('error_log', (string) $log);
            array_map(unlink(...), array_merge(glob($root . '/preloads/*') ?: [], glob($root . '/*.log') ?: []));
            rmdir($root . '/preloads');
            rmdir($root);
        }
    }

    public function testAModuleThatCannotBeLoadedIsLeftOutAndNamed(): void
    {
        $module = 'brokendemo' . bin2hex(random_bytes(3));
        $this->withPreload($module, '<?php \\Not\\There\\Anywhere::start();', function (string $root) use ($module): void {
            $preload = new ActiveModulesReadProbe([]); // does not load the module yet
            $preload->_preloads = [['module' => $module, 'file' => 'core', 'filename' => 'core.php']];
            $preload->_events = [];
            $preload->setEvents();

            self::assertSame([], $preload->_events);
            self::assertSame([$module], array_keys($preload->getFailedModules()));
            self::assertStringContainsString('Not\\There\\Anywhere', $preload->getFailedModules()[$module]);
            self::assertStringContainsString($module, (string) file_get_contents($root . '/error.log'));
        });
    }

    public function testEarlierPreloadsOfAFailedModuleDoNotRun(): void
    {
        $module = 'brokendemo' . bin2hex(random_bytes(3));
        $class  = ucfirst($module) . 'APreload';
        $this->withPreload($module, '<?php throw new \\LogicException("first line\nsecond line");', function (string $root) use ($module, $class): void {
            file_put_contents($root . '/preloads/a.php', "<?php class $class { public static function eventCoreHeaderStart(\$args) {} }");
            $preload = new ActiveModulesReadProbe([]); // does not load the module yet
            $preload->_events = [];
            $preload->_preloads = [['module' => $module, 'file' => 'a', 'filename' => 'a.php']];
            $preload->setEvents();
            self::assertSame(['coreheaderstart' => [['class_name' => $class, 'method' => 'eventCoreHeaderStart']]], $preload->_events);

            $later = ucfirst($module) . 'ZPreload';
            file_put_contents($root . '/preloads/z.php', "<?php class $later { public static function eventCoreHeaderStart(\$args) {} }");
            $preload->_preloads[] = ['module' => $module, 'file' => 'core', 'filename' => 'core.php'];
            $preload->_preloads[] = ['module' => $module, 'file' => 'z', 'filename' => 'z.php'];
            $preload->_events = ['coreheaderstart' => [['class_name' => 'OtherPreload', 'method' => 'eventCoreHeaderStart']]];
            $preload->setEvents();

            self::assertTrue(class_exists($class, false));
            self::assertFalse(class_exists($later, false), 'the preloads after the failing one are not loaded');
            self::assertSame(['coreheaderstart' => [['class_name' => 'OtherPreload', 'method' => 'eventCoreHeaderStart']]], $preload->_events);
            $log = (string) file_get_contents($root . '/error.log');
            self::assertStringContainsString('first line second line', $log);
            self::assertStringNotContainsString($root, $log);
        });
    }

    public function testProtectorIsNeverLeftOutSilently(): void
    {
        $name = 'unittest' . bin2hex(random_bytes(3));
        $file = XOOPS_ROOT_PATH . '/modules/protector/preloads/' . $name . '.php';
        // Before the file exists: the probe already loads the preloads of the modules in the cached list.
        $preload = new ActiveModulesReadProbe([]);
        file_put_contents($file, "<?php throw new \\LogicException('$name');");
        try {
            $preload->_preloads = [['module' => 'protector', 'file' => $name, 'filename' => $name . '.php']];
            $this->expectException(\LogicException::class);
            $this->expectExceptionMessage($name);
            $preload->setEvents();
        } finally {
            unlink($file);
        }
    }
}
