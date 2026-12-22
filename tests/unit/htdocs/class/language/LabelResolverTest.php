<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/class/language/LabelResolver.php';

final class LabelResolverTest extends TestCase
{
    #[Test]
    public function NewlyPreparedKeysUseTheExistingEnglishFallbackWhenTheActivePackIsOlder(): void
    {
        $key = '_MI_LABELTEST_' . strtoupper(bin2hex(random_bytes(6)));
        $loader = $this->createStub(Xmf\I18n\Loader\CatalogLoaderInterface::class);
        $loader->method('load')->willReturn(null);
        $legacy = $this->createMock(Xmf\I18n\Catalog\LegacyLoaderInterface::class);
        $folders = [];
        $legacy->method('ensureLoaded')->willReturnCallback(static function ($dirname, $file, $folder) use ($key, &$folders): bool {
            $folders[] = [$dirname, $file, $folder];
            if ($folder === 'english') {
                define($key, 'Left SmartBlock');
            }
            return true;
        });
        $previous = Xmf\I18n\Translation::getInstance();
        Xmf\I18n\Translation::setInstance(new Xmf\I18n\Translation(
            new Xmf\I18n\Catalog\CatalogResolver($loader, new Xmf\I18n\Catalog\FallbackPolicy(), null, $legacy),
            Xmf\I18n\LocaleContext::of('fr', 'french'),
        ));
        try {
            self::assertSame('Left SmartBlock', XoopsLabelResolver::resolve($key, 'labeltest'));
            self::assertSame([['labeltest', 'modinfo', 'french'], ['labeltest', 'modinfo', 'english']], $folders);
        } finally {
            Xmf\I18n\Translation::setInstance($previous);
        }
    }

    #[Test]
    public function catalogDispatchCoversCoreAndProfileTokenFamilies(): void
    {
        self::assertSame(['user', ''], XoopsLabelResolver::catalogFor('_US_REALNAME', 'profile'));
        self::assertSame(['notification', ''], XoopsLabelResolver::catalogFor('_NOT_NOTIFYMODE', 'profile'));
        self::assertSame(['modinfo', 'profile'], XoopsLabelResolver::catalogFor('_PROFILE_MI_NAME'));
        self::assertSame(['main', 'profile'], XoopsLabelResolver::catalogFor('_PROFILE_MA_THEME'));
        self::assertSame(['global', ''], XoopsLabelResolver::catalogFor('_NESTED', 'profile'));
        self::assertSame(['modinfo', 'quotes'], XoopsLabelResolver::catalogFor('_MI_QUOTES_NAME', 'quotes'));
        self::assertSame(['admin/preferences', 'system'], XoopsLabelResolver::catalogFor('_MD_AM_MAILER_SENDMAIL', 'system'));
    }

    #[Test]
    public function literalsRemainLiteralAndUnsafeDomainsAreDiscarded(): void
    {
        self::assertSame('Custom title', XoopsLabelResolver::resolve('Custom title', 'quotes'));
        self::assertSame(['modinfo', ''], XoopsLabelResolver::catalogFor('_MI_QUOTES_NAME', '../quotes'));
    }
}
