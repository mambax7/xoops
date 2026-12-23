<?php

declare(strict_types=1);

namespace modulessystem;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/modules/system/blocks/system_blocks.php';

final class SystemLanguageBlockTest extends TestCase
{
    #[Test]
    public function flagChoicesOnlyContainLocalPngImages(): void
    {
        $file = XOOPS_ROOT_PATH . '/class/language/LanguageFlags.php';
        self::assertFileExists($file);
        require_once $file;
        $root = sys_get_temp_dir() . '/xoops-flags-' . bin2hex(random_bytes(6));
        mkdir($root . '/images/flags', 0700, true);
        file_put_contents($root . '/images/flags/Example.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aX1kAAAAASUVORK5CYII='));
        file_put_contents($root . '/images/flags/Fake.png', '<?php echo "not an image";');
        file_put_contents($root . '/images/flags/Unsafe.svg', '<svg onload="alert(1)"/>');
        try {
            self::assertSame(['Example.png' => 'Example'], \LanguageFlags::available($root));
            self::assertSame([], \LanguageFlags::available($root . '/missing'));
        } finally {
            foreach (glob($root . '/images/flags/*') as $path) { unlink($path); }
            rmdir($root . '/images/flags'); rmdir($root . '/images'); rmdir($root);
        }
    }

    #[Test]
    public function automaticFlagsRespectRegionsLegacyAliasesAndManualOverrides(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/language/LanguageFlags.php';
        self::assertTrue(method_exists(\LanguageFlags::class, 'resolve'));
        $flags = \LanguageFlags::available(XOOPS_ROOT_PATH);
        foreach ([
            ['ar', 'arabic', 'Saudi-Arabia.png'], ['en_US', 'english', 'United-States.png'],
            ['en-GB', 'english', 'United-Kingdom.png'], ['fr_CA', 'french', 'Canada.png'],
            ['pt_BR', 'brazilian', 'Brazil.png'], ['pt', 'portuguese', 'Portugal.png'],
            ['zh_CN', 'schinese', 'China.png'], ['zh_TW', 'tchinese', 'Taiwan.png'],
            ['zh-Hant', 'tchinese', 'Taiwan.png'], ['x-gujarati', 'gujarati', 'India.png'],
            ['x-malaysian', 'malaysian', 'Malaysia.png'], ['x-urdu', 'urdu', 'Pakistan.png'],
            ['de', 'german', 'Germany.png'], ['he', 'hebrew', 'Israel.png'],
            ['ja', 'japanese', 'Japan.png'], ['ko', 'korean', 'South-Korea.png'],
            ['fa', 'persian', 'Iran.png'], ['nb', 'norwegian', 'Norway.png'],
            ['es', 'spanish', 'Spain.png'], ['ca', 'catalan', 'Catalonia.png'], ['gl', 'galician', 'Galicia.png'],
            ['ca_ES', 'catalan', 'Catalonia.png'], ['gl-ES', 'galician', 'Galicia.png'],
            ['xx', 'unknown', ''],
        ] as [$tag, $folder, $expected]) {
            self::assertSame($expected, \LanguageFlags::resolve($tag, $folder, '', $flags), $tag);
        }
        self::assertSame('Canada.png', \LanguageFlags::resolve('en_US', 'english', 'Canada.png', $flags));
        self::assertSame('', \LanguageFlags::resolve('en_US', 'english', '../Canada.png', $flags));
        self::assertSame('', \LanguageFlags::resolve('fr', 'french', '', []));
        $locales = array_column(\b_system_language_show()['locales'], null, 'folder');
        self::assertSame(XOOPS_URL . '/images/flags/United-States.png', $locales['english']['flag_url']);
    }

    #[Test]
    public function optionsAreBoundedAndDropdownPreservesTheCurrentQuery(): void
    {
        $_SERVER['REQUEST_URI'] = '/search.php?query=fish%26chips&filters%5B%5D=new&lang=fr';
        $block = \b_system_language_show(['dropdown', 999, -5]);
        self::assertSame('dropdown', $block['display'] ?? null);
        self::assertSame(12, $block['columns']);
        self::assertSame(16, $block['flag_size']);
        self::assertSame(XOOPS_URL . '/search.php', $block['action']);
        self::assertSame([['name' => 'query', 'value' => 'fish&chips'], ['name' => 'filters[0]', 'value' => 'new']], $block['query_fields']);
        self::assertSame('both', \b_system_language_show(['<script>'])['display']);
    }

    #[Test]
    public function allDisplayModesRenderAccessibleEscapedChoices(): void
    {
        $smarty = new \Smarty\Smarty();
        $smarty->setLeftDelimiter('<{'); $smarty->setRightDelimiter('}>');
        $smarty->setCompileDir(sys_get_temp_dir());
        $block = \b_system_language_show();
        $block['locales'] = [
            ['tag' => 'fr', 'canonical_tag' => 'fr', 'label' => '<Français>', 'direction' => 'ltr', 'selected' => true, 'url' => XOOPS_URL . '/?lang=fr', 'flag_url' => XOOPS_URL . '/images/flags/France.png'],
            ['tag' => 'ar', 'canonical_tag' => 'ar', 'label' => 'العربية', 'direction' => 'rtl', 'selected' => false, 'url' => XOOPS_URL . '/?lang=ar', 'flag_url' => ''],
        ];
        foreach (['images', 'both', 'text', 'dropdown'] as $mode) {
            $block['display'] = $mode;
            $smarty->assign('block', $block);
            $html = $smarty->fetch(XOOPS_ROOT_PATH . '/modules/system/templates/blocks/system_block_language.tpl');
            self::assertStringNotContainsString('<Français>', $html);
            self::assertStringContainsString('العربية', $html, 'A missing flag must retain its language name.');
            $document = new \DOMDocument();
            $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            self::assertSame(in_array($mode, ['images', 'both'], true) ? 1 : 0, $xpath->query('//img')->length, $mode);
            if ($mode === 'dropdown') {
                self::assertSame(1, $xpath->query('//form[@method="get"]//select[@name="lang"]/option[@selected and @value="fr"]')->length);
                self::assertSame(1, $xpath->query('//button[@type="submit"]')->length);
            } else {
                self::assertSame(1, $xpath->query('//a[@aria-current="true"]')->length);
                self::assertSame(2, $xpath->query('//a[@aria-label]')->length);
            }
        }
    }

    #[Test]
    public function dropdownSubmitsCanonicalRegionalTagsAcceptedByCore(): void
    {
        $smarty = new \Smarty\Smarty();
        $smarty->setLeftDelimiter('<{'); $smarty->setRightDelimiter('}>');
        $smarty->setCompileDir(sys_get_temp_dir());
        $smarty->assign('block', \b_system_language_show(['dropdown']));
        $html = $smarty->fetch(XOOPS_ROOT_PATH . '/modules/system/templates/blocks/system_block_language.tpl');
        $document = new \DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $option = $xpath->query('//option[@lang="en-US"]')->item(0);
        self::assertNotNull($option);
        $candidate = (new \Xmf\I18n\Xoops\Negotiation\EnabledLocales(['english']))->fromTag($option->getAttribute('value'));
        self::assertNotNull($candidate, 'The rendered selection must be accepted by the real Core negotiator.');
        self::assertSame('english', $candidate->legacyFolder);
    }

    #[Test]
    public function blockEditorEscapesAndBoundsSavedOptions(): void
    {
        $html = \b_system_language_edit(['\"><script>', 999, -10]);
        self::assertStringNotContainsString('<script>', $html);
        $document = new \DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        self::assertSame(4, $xpath->query('//select[@name="options[0]"]/option')->length);
        self::assertSame('12', $xpath->query('//input[@name="options[1]"]')->item(0)->getAttribute('value'));
        self::assertSame('16', $xpath->query('//input[@name="options[2]"]')->item(0)->getAttribute('value'));
    }

    #[Test]
    public function cachedBlockSettingsCannotReuseAnotherPagesSwitchLinks(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/theme_blocks.php';
        $loggerWasInitialized = (new \ReflectionMethod(\XoopsLogger::class, 'getInstance'))->getStaticVariables()['instance'] ?? null;
        \XoopsLogger::getInstance();
        if ($loggerWasInitialized === null) {
            restore_error_handler();
            restore_exception_handler();
        }
        $object = new class {
            public function getVar($name, $format = null) { return match ($name) {
                'dirname' => 'system', 'show_func' => 'b_system_language_show', 'bcachetime' => 3600,
                'template' => 'system_block_language.tpl', 'name' => 'Language', default => 1,
            }; }
            public function title($format) { return 'Language'; }
            public function buildBlock() { return \b_system_language_show(); }
        };
        $template = new class {
            public int $caching = 0;
            public int $cache_lifetime = 0;
            public array $block = [];
            public function setCompileId($id = null) {}
            public function isCached($name, $id) { return true; }
            public function assign($name, $block) { $this->block = $block; }
            public function fetch($name, $id) { return $this->block['locales'][0]['url'] ?? 'stale page'; }
        };
        $builder = new \xos_logos_PageBuilder();
        foreach (['/search.php?query=one', '/modules/news/article.php?id=2'] as $uri) {
            $_SERVER['REQUEST_URI'] = $uri;
            $result = $builder->buildBlock($object, $template);
            self::assertStringStartsWith(XOOPS_URL . $uri . '&lang=', $result['content']);
            self::assertSame(0, $template->caching);
        }
    }

    #[Test]
    public function producerUsesTheNegotiatedLocaleAndBuildsSameOriginLinks(): void
    {
        $GLOBALS['xoopsConfig']['language'] = 'english';
        $_SERVER['REQUEST_URI'] = '/modules/system/admin.php?fct=preferences&lang=fr';

        $block = \b_system_language_show();

        self::assertSame('en-US', $block['current']);
        self::assertNotEmpty($block['locales']);
        foreach ($block['locales'] as $locale) {
            self::assertStringStartsWith(XOOPS_URL . '/', $locale['url']);
            self::assertStringContainsString('lang=', $locale['url']);
            self::assertStringNotContainsString('lang=fr&lang=', $locale['url']);
        }
    }

    #[Test]
    public function invalidTagCannotBeInjectedIntoASwitchUrl(): void
    {
        self::assertSame(
            XOOPS_URL . '/index.php',
            \system_language_switch_url(XOOPS_URL . '/index.php', '"><script>')
        );
    }

    #[Test]
    public function manifestAndTemplateAreCallableAndEscaped(): void
    {
        $manifest = file_get_contents(XOOPS_ROOT_PATH . '/modules/system/xoops_version.php');
        $template = file_get_contents(
            XOOPS_ROOT_PATH . '/modules/system/templates/blocks/system_block_language.tpl'
        );

        self::assertIsString($manifest);
        self::assertStringContainsString("['show_func']   = 'b_system_language_show'", $manifest);
        self::assertStringContainsString("['template']    = 'system_block_language.tpl'", $manifest);
        self::assertIsString($template);
        self::assertStringContainsString("|escape:'html'", $template);
    }
}
