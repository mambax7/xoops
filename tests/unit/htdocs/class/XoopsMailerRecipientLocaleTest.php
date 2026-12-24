<?php

declare(strict_types=1);

namespace htdocsclass;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xmf\I18n\Xoops\Negotiation\EnabledLocales;
use Xmf\I18n\Xoops\Registry\LocaleRegistry;

require_once XOOPS_ROOT_PATH . '/kernel/user.php';
require_once XOOPS_ROOT_PATH . '/class/xoopsmailer.php';
require_once XOOPS_ROOT_PATH . '/kernel/notification.php';
require_once XOOPS_ROOT_PATH . '/include/notification_functions.php';

/** Existing extensions can continue overriding the original four-argument virtual method. */
final class LegacyNotificationOverrideProbe extends \XoopsNotification
{
    public function notifyUser($template_dir, $template, $subject, $tags)
    {
        return true;
    }
}

/** Transport boundary spy: template selection and rendering remain the real XoopsMailer implementation. */
final class RecipientLocaleMailerSpy extends \XoopsMailer
{
    /** @var list<array{email:string,subject:string,body:string}> */
    public array $deliveries = [];

    public ?string $templatePathOverride = null;

    public function __construct(private readonly \XoopsRecipientMailResolver $resolver)
    {
        $this->reset();
    }

    protected function createRecipientMailResolver(): \XoopsRecipientMailResolver
    {
        return $this->resolver;
    }

    public function getTemplatePath()
    {
        return null !== $this->templatePathOverride
            ? $this->templatePathOverride
            : parent::getTemplatePath();
    }

    public function sendMail($email, $subject, $body, $headers)
    {
        $this->deliveries[] = [
            'email' => (string) $email,
            'subject' => (string) $subject,
            'body' => (string) $body,
        ];

        return true;
    }
}

#[CoversClass(\XoopsMailer::class)]
final class XoopsMailerRecipientLocaleTest extends TestCase
{
    private string $root;

    /** @var array<string,mixed> */
    private array $originalConfig;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/xoops_recipient_mail_' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->root, 0777, true));
        $this->originalConfig = is_array($GLOBALS['xoopsConfig'] ?? null) ? $GLOBALS['xoopsConfig'] : [];
        $GLOBALS['xoopsConfig'] = [
            'language' => 'english',
            'adminmail' => 'admin@example.test',
            'sitename' => 'Example',
        ];
    }

    protected function tearDown(): void
    {
        $GLOBALS['xoopsConfig'] = $this->originalConfig;
        $this->removeTree($this->root);
    }

    #[Test]
    public function oneDispatchRendersEachRecipientFromTheirOwnTemplateWithoutLeakage(): void
    {
        $this->writeTemplate('english', 'Hello {X_UNAME}');
        $this->writeTemplate('french', 'Bonjour {X_UNAME}');

        $mailer = new RecipientLocaleMailerSpy(new \XoopsRecipientMailResolver(
            $this->root,
            'english',
            null,
            new EnabledLocales(['english', 'french']),
        ));
        $mailer->useMail();
        $mailer->setTemplateDir($this->root);
        $mailer->setTemplate('notice.tpl');
        $mailer->setSubject('Notice for {X_UNAME}');
        $mailer->setToUsers([
            $this->user(1, 'alice', 'alice@example.test', 'french'),
            $this->user(2, 'bob', 'bob@example.test', 'english'),
        ]);

        self::assertTrue($mailer->send());
        self::assertSame([
            [
                'email' => 'alice@example.test',
                'subject' => 'Notice for alice',
                'body' => 'Bonjour alice',
            ],
            [
                'email' => 'bob@example.test',
                'subject' => 'Notice for bob',
                'body' => 'Hello bob',
            ],
        ], $mailer->deliveries);
    }

    #[Test]
    public function oneDispatchResolvesSubjectKeyForEachRecipientWithoutChangingLiteralCallerContract(): void
    {
        $this->writeModuleTemplate('english', 'Hello {X_UNAME}');
        $this->writeModuleTemplate('french', 'Bonjour {X_UNAME}');
        $this->writeModuleCatalog('english', "define('_MI_DEMO_NOTICE', 'English notice for {X_UNAME}');");
        $this->writeModuleCatalog('french', "define('_MI_DEMO_NOTICE', 'Avis français pour {X_UNAME}');");

        $mailer = $this->mailer(['english', 'french']);
        $mailer->useMail();
        $mailer->setTemplateDir('demo');
        $mailer->setTemplate('notice.tpl');
        $mailer->setSubject('Request-locale materialized subject');
        $mailer->setSubjectKey('_MI_DEMO_NOTICE', 'demo');
        $mailer->setToUsers([
            $this->user(1, 'alice', 'alice@example.test', 'french'),
            $this->user(2, 'bob', 'bob@example.test', 'english'),
        ]);

        self::assertTrue($mailer->send());
        self::assertSame('Avis français pour alice', $mailer->deliveries[0]['subject']);
        self::assertSame('English notice for bob', $mailer->deliveries[1]['subject']);

        $literalMailer = $this->mailer(['english', 'french']);
        $literalMailer->useMail();
        $literalMailer->setBody('Literal body');
        $literalMailer->setSubject('Administrator literal for {X_UNAME}');
        $literalMailer->setToUsers($this->user(3, 'carol', 'carol@example.test', 'french'));

        self::assertTrue($literalMailer->send());
        self::assertSame('Administrator literal for carol', $literalMailer->deliveries[0]['subject']);
    }

    #[Test]
    public function settingANewLiteralSubjectClearsAKeyRetainedByAnEarlierMessage(): void
    {
        $this->writeModuleCatalog('english', "define('_MI_DEMO_NOTICE', 'Catalog subject');");
        $mailer = $this->mailer(['english']);
        $mailer->useMail();
        $mailer->setBody('Body');
        $mailer->setSubject('Materialized subject');
        $mailer->setSubjectKey('_MI_DEMO_NOTICE', 'demo');
        $mailer->setToEmails('first@example.test');
        self::assertTrue($mailer->send());
        self::assertSame('Catalog subject', $mailer->deliveries[0]['subject']);

        $mailer->toEmails = [];
        $mailer->setToEmails('second@example.test');
        $mailer->setSubject('Fresh administrator literal');
        self::assertTrue($mailer->send());
        self::assertSame('Fresh administrator literal', $mailer->deliveries[1]['subject']);
    }

    #[Test]
    public function notificationVirtualMethodKeepsItsFourArgumentExtensionContract(): void
    {
        $method = new \ReflectionMethod(LegacyNotificationOverrideProbe::class, 'notifyUser');

        self::assertSame(4, $method->getNumberOfParameters());
    }

    #[Test]
    public function subjectKeyInferenceParsesTheOwningCatalogWithoutExecutingIt(): void
    {
        $directory = $this->root . '/modules/demo/language/english';
        self::assertTrue(mkdir($directory, 0777, true));
        self::assertNotFalse(file_put_contents(
            $directory . '/modinfo.php',
            "<?php\n\$GLOBALS['recipient_mail_fixture_executed'] = true;\n"
            . "define('_MI_DEMO_NOTICE', 'Materialized notice');\n",
        ));
        unset($GLOBALS['recipient_mail_fixture_executed']);

        $resolver = new \XoopsRecipientMailResolver(
            $this->root,
            'english',
            null,
            new EnabledLocales(['english']),
        );

        self::assertSame('_MI_DEMO_NOTICE', $resolver->inferSubjectKey('Materialized notice', 'demo'));
        self::assertArrayNotHasKey('recipient_mail_fixture_executed', $GLOBALS);
    }

    #[Test]
    public function aReplacedSubjectIsStillRecognized(): void
    {
        $this->writeModuleCatalog('english', "define('_MI_DEMO_NOTICE', 'Materialized notice');");
        $resolver = new \XoopsRecipientMailResolver(
            $this->root,
            'english',
            $this->databaseWithOverrides(['en_US' => 'Replaced notice']),
            new EnabledLocales(['english']),
            $this->root . '/override-cache',
        );

        self::assertSame('_MI_DEMO_NOTICE', $resolver->inferSubjectKey('Replaced notice', 'demo'));
        self::assertSame('_MI_DEMO_NOTICE', $resolver->inferSubjectKey('Materialized notice', 'demo'));
        self::assertSame('', $resolver->inferSubjectKey('Something else', 'demo'));
    }

    #[Test]
    public function theOldTextOfAReplacedSubjectDoesNotHideAnotherSubject(): void
    {
        // NOTICE is replaced, and OTHER has the text that NOTICE has in the file.
        $this->writeModuleCatalog('english', "define('_MI_DEMO_NOTICE', 'First'); define('_MI_DEMO_OTHER', 'First');");
        $resolver = new \XoopsRecipientMailResolver(
            $this->root,
            'english',
            $this->databaseWithOverrides(['en_US' => 'Second']),
            new EnabledLocales(['english']),
            $this->root . '/override-cache',
        );

        self::assertSame('_MI_DEMO_OTHER', $resolver->inferSubjectKey('First', 'demo'));
        self::assertSame('_MI_DEMO_NOTICE', $resolver->inferSubjectKey('Second', 'demo'));
    }

    #[Test]
    public function environmentResolverInfersTheCurrentRequestSubjectWhenSiteDefaultDiffers(): void
    {
        $this->writeModuleCatalog('french', "define('_MI_DEMO_NOTICE', 'Avis matérialisé');");
        $registry = $this->registryWithRows([
            ['tag' => 'en_US', 'folder' => 'english', 'enabled' => true, 'default' => true],
            ['tag' => 'fr', 'folder' => 'french', 'enabled' => true, 'default' => false],
        ]);

        $resolver = \XoopsRecipientMailResolver::fromEnvironment(
            $this->root,
            'french',
            null,
            $registry,
        );

        self::assertSame('_MI_DEMO_NOTICE', $resolver->inferSubjectKey('Avis matérialisé', 'demo'));
    }

    #[Test]
    public function notificationEventPreparationRetainsTheSubjectKeyAndAReusableTemplateRoot(): void
    {
        $this->writeModuleCatalog('english', "define('_MI_DEMO_NOTICE', 'Materialized notice');");
        $resolver = new \XoopsRecipientMailResolver(
            $this->root,
            'english',
            null,
            new EnabledLocales(['english']),
        );

        $event = \notificationPrepareMailEvent([
            'mail_template_dir' => $this->root . '/modules/demo/language/english/mail_template/',
            'mail_template' => 'notice',
            'mail_subject' => 'Materialized notice',
        ], 'demo', $resolver);

        self::assertSame('demo', $event['mail_template_dir']);
        self::assertSame('_MI_DEMO_NOTICE', $event['mail_subject_key']);
        self::assertSame('Materialized notice', $event['mail_subject']);
    }

    #[Test]
    public function localeBoundOverridesResolveIndependentlyForConsecutiveRecipients(): void
    {
        $this->writeModuleTemplate('english', 'Hello {X_UNAME}');
        $this->writeModuleTemplate('french', 'Bonjour {X_UNAME}');
        $database = $this->databaseWithOverrides([
            'fr' => 'Sujet remplacé pour {X_UNAME}',
            'en_US' => 'Overridden subject for {X_UNAME}',
        ]);
        $resolver = new \XoopsRecipientMailResolver(
            $this->root,
            'english',
            $database,
            new EnabledLocales(['english', 'french']),
            $this->root . '/override-cache',
        );
        $mailer = new RecipientLocaleMailerSpy($resolver);
        $mailer->useMail();
        $mailer->setTemplateDir('demo');
        $mailer->setTemplate('notice.tpl');
        $mailer->setSubject('Literal fallback');
        $mailer->setSubjectKey('_MI_DEMO_NOTICE', 'demo');
        $mailer->setToUsers([
            $this->user(1, 'alice', 'alice@example.test', 'french'),
            $this->user(2, 'bob', 'bob@example.test', 'english'),
        ]);

        self::assertTrue($mailer->send());
        self::assertSame('Sujet remplacé pour alice', $mailer->deliveries[0]['subject']);
        self::assertSame('Overridden subject for bob', $mailer->deliveries[1]['subject']);
    }

    #[Test]
    public function invalidPreferenceFallsBackToSiteThenEnglishAndExplicitDirectoriesStillWork(): void
    {
        $this->writeModuleTemplate('german', 'Hallo {X_UNAME}');
        $this->writeModuleTemplate('english', 'Hello {X_UNAME}');
        $mailer = $this->mailer(['english', 'french', 'german'], 'german');
        $mailer->useMail();
        $mailer->setTemplateDir('demo');
        $mailer->setTemplate('notice.tpl');
        $mailer->setSubject('Subject');
        $mailer->setToUsers($this->user(1, 'alice', 'alice@example.test', '../../french'));

        self::assertTrue($mailer->send());
        self::assertSame('Hallo alice', $mailer->deliveries[0]['body']);

        $explicitDirectory = $this->root . '/concrete/mail_template';
        self::assertTrue(mkdir($explicitDirectory, 0777, true));
        self::assertNotFalse(file_put_contents($explicitDirectory . '/notice.tpl', 'Concrete {X_UNAME}'));
        $explicitMailer = $this->mailer(['english', 'french'], 'english');
        $explicitMailer->useMail();
        $explicitMailer->setTemplateDir($explicitDirectory);
        $explicitMailer->setTemplate('notice.tpl');
        $explicitMailer->setSubject('Subject');
        $explicitMailer->setToUsers($this->user(2, 'bob', 'bob@example.test', 'french'));

        self::assertTrue($explicitMailer->send());
        self::assertSame('Concrete bob', $explicitMailer->deliveries[0]['body']);
    }

    #[Test]
    public function registeredRegionalTagUsesItsExactValidatedLegacyFolder(): void
    {
        $folder = 'regional_de';
        $directory = $this->root . '/' . $folder . '/mail_template';
        self::assertTrue(mkdir($directory, 0777, true));
        self::assertNotFalse(file_put_contents($directory . '/notice.tpl', 'Regional {X_UNAME}'));
        $registry = $this->registryWithRows([
            ['tag' => 'de_DE', 'folder' => $folder, 'enabled' => true],
            ['tag' => 'en_US', 'folder' => 'english', 'enabled' => true],
        ]);
        $resolver = new \XoopsRecipientMailResolver(
            $this->root,
            'english',
            null,
            new EnabledLocales(null, $registry),
        );
        $mailer = new RecipientLocaleMailerSpy($resolver);
        $mailer->useMail();
        $mailer->setTemplateDir($this->root);
        $mailer->setTemplate('notice.tpl');
        $mailer->setSubject('Subject');
        $mailer->setToUsers($this->user(1, 'alice', 'alice@example.test', 'de_DE'));

        self::assertTrue($mailer->send());
        self::assertSame('Regional alice', $mailer->deliveries[0]['body']);
    }

    #[Test]
    public function missingRecipientTemplateFailsDispatchEvenWhenDebugIsDisabled(): void
    {
        $mailer = $this->mailer(['english']);
        $mailer->useMail();
        $mailer->setTemplateDir('demo');
        $mailer->setTemplate('missing.tpl');
        $mailer->setSubject('Subject');
        $mailer->setToUsers($this->user(1, 'alice', 'alice@example.test', 'english'));

        self::assertFalse($mailer->send(false));
        self::assertSame([], $mailer->deliveries);
    }

    #[Test]
    public function alreadyRetainedSubjectTokenDoesNotNeedReverseLookup(): void
    {
        $resolver = new \XoopsRecipientMailResolver(
            $this->root,
            'english',
            null,
            new EnabledLocales(['english']),
        );

        $event = \notificationPrepareMailEvent([
            'mail_template' => 'notice',
            'mail_subject' => '_MI_DEMO_NOTICE',
        ], 'demo', $resolver);

        self::assertSame('_MI_DEMO_NOTICE', $event['mail_subject_key']);
        self::assertSame('_MI_DEMO_NOTICE', $event['mail_subject']);
    }

    #[Test]
    public function unsafeSubjectOwnerCannotFallThroughToACoreCatalog(): void
    {
        $directory = $this->root . '/language/english';
        self::assertTrue(mkdir($directory, 0777, true));
        self::assertNotFalse(file_put_contents(
            $directory . '/modinfo.php',
            "<?php\ndefine('_MI_DEMO_NOTICE', 'Wrong core subject');\n",
        ));
        $resolver = new \XoopsRecipientMailResolver(
            $this->root,
            'english',
            null,
            new EnabledLocales(['english']),
        );

        self::assertSame(
            'Literal subject',
            $resolver->subject('_MI_DEMO_NOTICE', 'Literal subject', '../demo', 'english'),
        );
    }

    #[Test]
    public function logicalModuleRootFindsModernOnlyTemplateUsingLocaleParentFallback(): void
    {
        $directory = $this->root . '/modules/demo/locale/fr/mail_template';
        self::assertTrue(mkdir($directory, 0777, true));
        self::assertNotFalse(file_put_contents($directory . '/notice.tpl', 'Moderne {X_UNAME}'));
        $mailer = $this->mailer(['english', 'french']);
        $mailer->useMail();
        $mailer->setTemplateDir('demo');
        $mailer->setTemplate('notice.tpl');
        $mailer->setSubject('Subject');
        $mailer->setToUsers($this->user(1, 'alice', 'alice@example.test', 'fr_CA'));

        self::assertTrue($mailer->send());
        self::assertSame('Moderne alice', $mailer->deliveries[0]['body']);
    }

    #[Test]
    public function directEmailStillHonorsOverriddenPublicTemplatePath(): void
    {
        $path = $this->root . '/overridden.tpl';
        self::assertNotFalse(file_put_contents($path, 'Override body'));
        $mailer = $this->mailer(['english']);
        $mailer->templatePathOverride = $path;
        $mailer->useMail();
        $mailer->setTemplate('ignored.tpl');
        $mailer->setSubject('Subject');
        $mailer->setToEmails('direct@example.test');

        self::assertTrue($mailer->send());
        self::assertSame('Override body', $mailer->deliveries[0]['body']);
    }

    #[Test]
    public function recipientEmailStillHonorsOverriddenPublicTemplatePath(): void
    {
        $path = $this->root . '/recipient-overridden.tpl';
        self::assertNotFalse(file_put_contents($path, 'Recipient override {X_UNAME}'));
        $mailer = $this->mailer(['english', 'french']);
        $mailer->templatePathOverride = $path;
        $mailer->useMail();
        $mailer->setTemplate('ignored.tpl');
        $mailer->setSubject('Subject');
        $mailer->setToUsers($this->user(1, 'alice', 'alice@example.test', 'french'));

        self::assertTrue($mailer->send());
        self::assertSame('Recipient override alice', $mailer->deliveries[0]['body']);
    }

    #[Test]
    public function directEmailBodyAndSubjectUseTheSameConfiguredSiteLocale(): void
    {
        $this->writeModuleTemplate('english', 'English body');
        $this->writeModuleTemplate('french', 'Corps français');
        $this->writeModuleCatalog('english', "define('_MI_DEMO_NOTICE', 'English subject');");
        $this->writeModuleCatalog('french', "define('_MI_DEMO_NOTICE', 'Sujet français');");
        $GLOBALS['xoopsConfig']['language'] = 'french';
        $mailer = $this->mailer(['english', 'french'], 'english');
        $mailer->useMail();
        $mailer->setTemplateDir('demo');
        $mailer->setTemplate('notice.tpl');
        $mailer->setSubject('Literal subject');
        $mailer->setSubjectKey('_MI_DEMO_NOTICE', 'demo');
        $mailer->setToEmails('direct@example.test');

        self::assertTrue($mailer->send());
        self::assertSame('English body', $mailer->deliveries[0]['body']);
        self::assertSame('English subject', $mailer->deliveries[0]['subject']);
    }

    private function writeTemplate(string $folder, string $body): void
    {
        $directory = $this->root . '/' . $folder . '/mail_template';
        self::assertTrue(mkdir($directory, 0777, true));
        self::assertNotFalse(file_put_contents($directory . '/notice.tpl', $body));
    }

    private function writeModuleTemplate(string $folder, string $body): void
    {
        $directory = $this->root . '/modules/demo/language/' . $folder . '/mail_template';
        self::assertTrue(mkdir($directory, 0777, true));
        self::assertNotFalse(file_put_contents($directory . '/notice.tpl', $body));
    }

    private function writeModuleCatalog(string $folder, string $definition): void
    {
        $directory = $this->root . '/modules/demo/language/' . $folder;
        self::assertTrue(is_dir($directory) || mkdir($directory, 0777, true));
        self::assertNotFalse(file_put_contents($directory . '/modinfo.php', "<?php\n" . $definition . "\n"));
    }

    /** @param list<string> $folders */
    private function mailer(array $folders, string $siteLanguage = 'english'): RecipientLocaleMailerSpy
    {
        return new RecipientLocaleMailerSpy(new \XoopsRecipientMailResolver(
            $this->root,
            $siteLanguage,
            null,
            new EnabledLocales($folders),
        ));
    }

    /** @param array<string,string> $valuesByLocale */
    private function databaseWithOverrides(array $valuesByLocale): \XoopsMySQLDatabase
    {
        $database = $this->createMock(\XoopsMySQLDatabase::class);
        $queues = [];
        $nextId = 0;
        $database->method('prefix')->willReturnCallback(
            static fn (string $table = ''): string => '' === $table ? 'xoops' : 'xoops_' . $table,
        );
        $database->method('quote')->willReturnCallback(
            static fn ($value): string => "'" . addslashes((string) $value) . "'",
        );
        $database->method('query')->willReturnCallback(
            function (string $sql) use ($valuesByLocale, &$queues, &$nextId): array|false {
                if (1 !== preg_match("/WHERE locale = '([^']+)'/", $sql, $match)) {
                    return false;
                }
                $locale = stripslashes($match[1]);
                $id = ++$nextId;
                $queues[$id] = isset($valuesByLocale[$locale]) ? [[
                    'dirname' => 'demo',
                    'domain' => 'modinfo',
                    'msg_key' => '_MI_DEMO_NOTICE',
                    'value' => $valuesByLocale[$locale],
                ]] : [];

                return ['id' => $id];
            },
        );
        $database->method('isResultSet')->willReturnCallback(static fn ($result): bool => is_array($result));
        $database->method('fetchArray')->willReturnCallback(
            function (array $result) use (&$queues): array|false {
                return array_shift($queues[$result['id']]) ?? false;
            },
        );

        return $database;
    }

    /** @param list<array{tag:string,folder:string,enabled:bool,default?:bool}> $rows */
    private function registryWithRows(array $rows): LocaleRegistry
    {
        $database = $this->createMock(\XoopsMySQLDatabase::class);
        $queue = [];
        $database->method('prefix')->willReturn('xoops_i18n_locales');
        $database->method('escape')->willReturnCallback(static fn ($value): string => (string) $value);
        $database->method('query')->willReturnCallback(
            function (string $sql) use ($rows, &$queue): array|false {
                if (str_contains($sql, 'information_schema.TABLES')) {
                    return ['kind' => 'count'];
                }
                if (!str_contains($sql, 'FROM `xoops_i18n_locales`')) {
                    return false;
                }
                $queue = array_map(static fn (array $row): array => [
                    'locale_id' => 1,
                    'tag' => $row['tag'],
                    'legacy_folder' => $row['folder'],
                    'native_name' => '',
                    'english_name' => '',
                    'direction' => 'ltr',
                    'charset' => 'UTF-8',
                    'fallback_tag' => '',
                    'is_enabled' => $row['enabled'] ? '1' : '0',
                    'is_default' => ($row['default'] ?? false) ? '1' : '0',
                    'weight' => '0',
                    'flag_image' => '',
                    'pack_version' => '',
                    'coverage' => '0',
                ], $rows);

                return ['kind' => 'rows'];
            },
        );
        $database->method('isResultSet')->willReturnCallback(static fn ($result): bool => is_array($result));
        $database->method('fetchRow')->willReturnCallback(
            static fn (array $result): array|false => 'count' === $result['kind'] ? [1] : false,
        );
        $database->method('fetchArray')->willReturnCallback(
            function (array $result) use (&$queue): array|false {
                return 'rows' === $result['kind'] ? (array_shift($queue) ?? false) : false;
            },
        );

        return new LocaleRegistry($database, $this->root . '/registry-cache');
    }

    private function user(int $id, string $uname, string $email, string $language): \XoopsUser
    {
        $user = new \XoopsUser();
        $user->assignVars([
            'uid' => $id,
            'uname' => $uname,
            'name' => '',
            'email' => $email,
            'actkey' => '',
            'user_language' => $language,
        ]);

        return $user;
    }

    private function removeTree(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        foreach (new \FilesystemIterator($directory) as $entry) {
            if ($entry->isDir() && !$entry->isLink()) {
                $this->removeTree($entry->getPathname());
                continue;
            }
            unlink($entry->getPathname());
        }
        rmdir($directory);
    }
}
