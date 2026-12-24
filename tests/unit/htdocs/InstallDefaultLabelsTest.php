<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/class/language/LabelResolver.php';
require_once XOOPS_ROOT_PATH . '/class/language/DatabaseLabelMigrator.php';
require_once XOOPS_ROOT_PATH . '/kernel/object.php';
require_once XOOPS_ROOT_PATH . '/kernel/group.php';
require_once XOOPS_ROOT_PATH . '/kernel/configitem.php';

/**
 * Install data that used to be stored as translated text (group names, core site
 * preferences) is stored as `_DEFAULT_*` keys and resolved in the request language.
 */
final class InstallDefaultLabelsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        foreach (self::catalog('english') as $key => $value) {
            defined($key) || define($key, $value);
        }
    }

    /** @return array<string,string> */
    private static function catalog(string $language): array
    {
        $out = [];
        foreach ((new \Xmf\I18n\Parser\LegacyDefineParser())->parseFile(XOOPS_ROOT_PATH . "/language/{$language}/defaults.php") as $entry) {
            $out[$entry->key] = $entry->value;
        }

        return $out;
    }

    #[Test]
    public function defaultKeysLiveInTheDefaultsCatalog(): void
    {
        self::assertSame(['defaults', ''], XoopsLabelResolver::catalogFor('_DEFAULT_SITENAME'));
    }

    #[Test]
    public function everyLanguagePackShipsTheSameTranslatedKeys(): void
    {
        $english = self::catalog('english');
        self::assertCount(16, $english);
        foreach (glob(XOOPS_ROOT_PATH . '/language/*/defaults.php') ?: [] as $path) {
            $language = basename(dirname($path));
            self::assertSame(array_keys($english), array_keys(self::catalog($language)), "{$language}/defaults.php keys");
        }
        // The core ships English only; language packs are separate.
        if (is_file(XOOPS_ROOT_PATH . '/language/polish/defaults.php')) {
            self::assertSame('Administratorzy', self::catalog('polish')['_DEFAULT_GROUP_WEBMASTERS']);
        }
    }

    #[Test]
    public function installerStoresKeysNotTranslatedText(): void
    {
        $source = (string) file_get_contents(XOOPS_ROOT_PATH . '/install/include/makedata.php');
        foreach (['_INSTALL_WEBMASTER', '_INSTALL_REGUSERS', '_INSTALL_ANONUSERS', '_WEBSITE_', '_INSTALL_ANON)', '_INSTALL_DISCLMR', '_INSTALL_L165'] as $constant) {
            self::assertStringNotContainsString($constant, $source, "makedata.php still stores {$constant} text");
        }
        foreach (array_keys(self::catalog('english')) as $key) {
            self::assertStringContainsString("'{$key}'", $source, "makedata.php does not store {$key}");
        }
        // The installer's site-settings page edits these values right after they are seeded.
        $page = (string) file_get_contents(XOOPS_ROOT_PATH . '/install/page_configsite.php');
        self::assertStringContainsString("'defaults', \$wizard->language)", $page, 'installer form shows the keys translated');
        self::assertStringContainsString('XoopsLabelResolver::keepKey(', $page, 'installer save keeps unchanged keys');
    }

    #[Test]
    public function groupsResolveKeysAndKeepLiteralsAndRawAccess(): void
    {
        $group = new XoopsGroup();
        $group->setVar('name', '_DEFAULT_GROUP_WEBMASTERS');
        $group->setVar('description', '_DEFAULT_GROUP_WEBMASTERS_DESC');
        self::assertSame('Webmasters', $group->getVar('name'));
        self::assertSame('Webmasters of this site', $group->getVar('description', 'n'));
        self::assertSame('_DEFAULT_GROUP_WEBMASTERS', $group->rawName());
        self::assertSame('_DEFAULT_GROUP_WEBMASTERS_DESC', $group->rawDescription());

        $custom = new XoopsGroup();
        $custom->setVar('name', 'Editors & <b>friends</b>');
        self::assertStringContainsString('&lt;b&gt;friends&lt;/b&gt;', (string) $custom->getVar('name'), 'literals keep the usual escaping');
        $other = new XoopsGroup();
        $other->setVar('name', '_NESTED');
        self::assertSame('_NESTED', $other->getVar('name', 'n'), 'only install-default keys resolve in group names');
    }

    #[Test]
    public function coreConfigValuesResolveKeysForOutput(): void
    {
        $item = new XoopsConfigItem();
        $item->setVar('conf_valuetype', 'text');
        $item->setVar('conf_value', '_DEFAULT_SLOGAN');
        self::assertSame('Just use it!', $item->getConfValueForOutput());

        $footer = new XoopsConfigItem();
        $footer->setVar('conf_valuetype', 'textarea');
        $footer->setVar('conf_value', '_DEFAULT_FOOTER');
        $literal = new XoopsConfigItem();
        $literal->setVar('conf_valuetype', 'textarea');
        $literal->setVar('conf_value', self::catalog('english')['_DEFAULT_FOOTER']);
        self::assertSame($literal->getConfValueForOutput(), $footer->getConfValueForOutput(), 'a key formats exactly like its text');
        self::assertStringContainsString('{X_YEAR}', (string) $footer->getConfValueForOutput());

        $custom = new XoopsConfigItem();
        $custom->setVar('conf_valuetype', 'text');
        $custom->setVar('conf_value', '_NESTED');
        self::assertSame('_NESTED', $custom->getConfValueForOutput(), 'only install-default keys resolve in values');
    }

    #[Test]
    public function nothingResolvesBeforeTheRequestLanguageIsKnown(): void
    {
        $item = new XoopsConfigItem();
        $item->setVar('conf_valuetype', 'text');
        $item->setVar('conf_value', '_DEFAULT_SITENAME');
        $group = new XoopsGroup();
        $group->setVar('name', '_DEFAULT_GROUP_USERS');
        XoopsLabelResolver::holdUntilLanguageKnown();
        try {
            // Resolving now would define the catalog's constants in the wrong language for the whole request.
            self::assertSame('_DEFAULT_SITENAME', $item->getConfValueForOutput());
            self::assertSame('_DEFAULT_GROUP_USERS', $group->getVar('name', 'n'));
            self::assertSame('_DEFAULT_SLOGAN', XoopsLabelResolver::resolveInstallDefault('_DEFAULT_SLOGAN'));
        } finally {
            XoopsLabelResolver::languageKnown();
        }
        self::assertSame('XOOPS Site', $item->getConfValueForOutput());
        $source = (string) file_get_contents(XOOPS_ROOT_PATH . '/include/common.php');
        $hold = strpos($source, 'XoopsLabelResolver::holdUntilLanguageKnown();');
        $config = strpos($source, '$xoopsConfig    = $config_handler->getConfigsByCat(XOOPS_CONF);');
        $global = strpos($source, "xoops_loadLanguage('global');");
        $known = strpos($source, 'XoopsLabelResolver::languageKnown();');
        self::assertTrue(false !== $hold && false !== $known && $hold < $config && $global < $known, 'common.php holds before $xoopsConfig and releases after the language catalogs');
    }

    #[Test]
    public function unchangedResolvedTextKeepsTheStoredKey(): void
    {
        self::assertSame('_DEFAULT_SLOGAN', XoopsLabelResolver::keepKey('_DEFAULT_SLOGAN', 'Just use it!'));
        self::assertSame('Our slogan', XoopsLabelResolver::keepKey('_DEFAULT_SLOGAN', 'Our slogan'));
        self::assertSame('Just use it!', XoopsLabelResolver::keepKey('Old literal', 'Just use it!'));
        $disclaimer = self::catalog('english')['_DEFAULT_REG_DISCLAIMER'];
        self::assertSame('_DEFAULT_REG_DISCLAIMER', XoopsLabelResolver::keepKey('_DEFAULT_REG_DISCLAIMER', str_replace("\n", "\r\n", $disclaimer)), 'CRLF from a textarea is not an edit');
    }

    #[Test]
    public function upgradeRelinksShippedTextInAnyLanguageAndKeepsCustomText(): void
    {
        $english = self::catalog('english');
        $polish = is_file(XOOPS_ROOT_PATH . '/language/polish/defaults.php') ? self::catalog('polish') : $english;
        $tables = ['test_groups' => [
            ['groupid' => 1, 'name' => $polish['_DEFAULT_GROUP_WEBMASTERS'], 'description' => $polish['_DEFAULT_GROUP_WEBMASTERS_DESC']],
            ['groupid' => 2, 'name' => 'Members', 'description' => $english['_DEFAULT_GROUP_USERS_DESC']],
            ['groupid' => 3, 'name' => '_DEFAULT_GROUP_ANONYMOUS', 'description' => '_DEFAULT_GROUP_ANONYMOUS_DESC'],
        ], 'test_config' => [
            ['conf_id' => 38, 'conf_name' => 'meta_keywords', 'conf_value' => $polish['_DEFAULT_META_KEYWORDS']],
            ['conf_id' => 39, 'conf_name' => 'footer', 'conf_value' => $english['_DEFAULT_FOOTER']],
            ['conf_id' => 1, 'conf_name' => 'sitename', 'conf_value' => 'My Kitchen'],
        ]];
        $database = $this->createMock(XoopsMySQLDatabase::class);
        $database->method('prefix')->willReturnCallback(static fn ($table) => 'test_' . $table);
        $database->method('quote')->willReturnCallback(static fn ($value) => "'" . str_replace("'", "''", (string) $value) . "'");
        $result = (new ReflectionClass(mysqli_result::class))->newInstanceWithoutConstructor();
        $sql = '';
        $rows = [];
        $database->method('query')->willReturnCallback(static function ($query) use (&$sql, &$rows, $tables, $result) {
            $sql = $query;
            $rows = [];
            foreach ($tables as $table => $data) {
                if (str_contains($query, 'FROM ' . $table)) {
                    $rows = $data;
                }
            }
            return $result;
        });
        $database->method('isResultSet')->willReturn(true);
        $database->method('fetchRow')->willReturnCallback(static function () use (&$sql) {
            return [str_contains($sql, "'test_groups'") || str_contains($sql, "'test_config'") ? 1 : 0];
        });
        $database->method('fetchArray')->willReturnCallback(static function () use (&$rows) {
            return array_shift($rows) ?? false;
        });
        $writes = [];
        $database->method('exec')->willReturnCallback(static function ($query) use (&$writes) {
            $writes[] = $query;
            return true;
        });

        $migrator = new DatabaseLabelMigrator($database);
        self::assertFalse($migrator->isComplete());
        self::assertTrue($migrator->migrate(), implode(' ', $migrator->errors()));
        $all = implode("\n", $writes);
        self::assertCount(4, $writes, $all);
        self::assertStringContainsString("SET name = '_DEFAULT_GROUP_WEBMASTERS', description = '_DEFAULT_GROUP_WEBMASTERS_DESC' WHERE groupid = 1", $all);
        self::assertStringContainsString("SET description = '_DEFAULT_GROUP_USERS_DESC' WHERE groupid = 2", $all, 'a renamed group keeps its name');
        self::assertStringContainsString("SET conf_value = '_DEFAULT_META_KEYWORDS' WHERE conf_id = 38", $all);
        self::assertStringContainsString("SET conf_value = '_DEFAULT_FOOTER' WHERE conf_id = 39", $all);
        self::assertStringNotContainsString('My Kitchen', $all, 'custom site name untouched');
        self::assertStringNotContainsString('groupid = 3', $all, 'keys are not rewritten');
    }
}
