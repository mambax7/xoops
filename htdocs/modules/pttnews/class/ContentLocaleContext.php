<?php

declare(strict_types=1);

namespace XoopsModules\Pttnews;

use Xmf\I18n\Locale\LegacyCodes;
use Xmf\I18n\Locale\LocaleTag;
use Xmf\Request;
use XoopsModules\Pttnews\Repository\ContentLocaleRepository;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

final readonly class ContentLocaleContext
{
    private function __construct(
        public string $tag,
        public string $siteDefault,
        public string $moduleDefault,
        public ContentLocaleService $service,
    ) {
    }

    public static function fromRequest(bool $allowModuleQuery = true): self
    {
        $rows          = (new ContentLocaleRepository())->all();
        $service       = new ContentLocaleService($rows);
        $siteDefault   = self::configuredDefault((string) ($GLOBALS['xoopsConfig']['language'] ?? 'english'));
        $moduleDefault = self::configuredDefault(self::moduleDefault());
        $requested     = $allowModuleQuery ? Request::getString('locale', '', 'GET') : '';

        return new self(
            $service->select($requested, $moduleDefault, $siteDefault),
            $siteDefault,
            $moduleDefault,
            $service,
        );
    }

    /** @param array<string, int|string> $query @return list<array<string, mixed>> */
    public function links(string $path, array $query = []): array
    {
        $links = [];
        foreach ($this->service->enabledRows() as $tag => $row) {
            $links[] = [
                'tag' => $tag,
                'label' => (string) $row['native_name'],
                'direction' => (string) $row['direction'],
                'url' => $path . '?' . http_build_query(['locale' => $tag] + $query),
                'active' => $tag === $this->tag,
            ];
        }

        return $links;
    }

    /**
     * The fallback-language preference as a locale tag. 1.4.1 stores an installed
     * language folder ("english"); older installs stored a tag ("en_US").
     */
    public static function configuredDefault(string $value): string
    {
        return LegacyCodes::toTag($value) ?? LocaleTag::normalize($value) ?? 'en_US';
    }

    private static function moduleDefault(): string
    {
        $module = $GLOBALS['xoopsModule'] ?? null;
        if (is_object($module) && 'pttnews' === $module->getVar('dirname')) {
            return (string) ($GLOBALS['xoopsModuleConfig']['default_lang'] ?? 'en_US');
        }

        return (string) Helper::getInstance()->getConfig('default_lang', 'en_US');
    }
}
