<?php

declare(strict_types=1);

use Xmf\I18n\Direction;
use Xmf\I18n\Locale\LegacyCodes;
use Xmf\Request;
use Xoops\ModuleTools\Common\SysUtility;
use Xoops\ModuleTools\Common\TestdataButtons;
use XoopsModules\Pttnews\ArticleCoverageMatrix;
use XoopsModules\Pttnews\Repository\NewsRepository;
use XoopsModules\Pttnews\SchemaManager;
use XoopsModules\Pttnews\Repository\ContentLocaleRepository;
use XoopsModules\Pttnews\ContentLocaleContext;

require __DIR__ . '/admin_header.php';

$schema = new SchemaManager();
$op     = Request::getCmd('op', 'list', Request::getMethod() === 'POST' ? 'POST' : 'GET');

switch ($op) {
    case 'show_buttons':
        TestdataButtons::setSampleButtonConfig($helper, 1);
        break;
    case 'hide_buttons':
        TestdataButtons::setSampleButtonConfig($helper, 0);
        break;
}

xoops_cp_header();
$assignAdminCommon();
$adminObject->displayNavigation('index.php');

if ($schema->needsUpdate()) {
    echo '<div class="errorMsg">' . htmlspecialchars(_AM_PTTNEWS_UPDATE_REQUIRED, ENT_QUOTES, 'UTF-8') . '</div>';
    require __DIR__ . '/admin_footer.php';
    exit;
}

// Sample data: Import / Export / Clear / Hide (or Show), the same four buttons as every ModuleTools module.
TestdataButtons::loadButtonConfig($adminObject, $helper, (int) $helper->getConfig('displaySampleButton'));
$adminObject->displayButton('left', '');

$repository    = new NewsRepository();
$siteDefault   = LegacyCodes::toTag((string) ($xoopsConfig['language'] ?? 'english')) ?? 'en_US';
$moduleDefault = ContentLocaleContext::configuredDefault((string) $helper->getConfig('default_lang'));
$counts        = $repository->counts();
$localeRows    = (new ContentLocaleRepository())->all();
$items         = $repository->findAllArticles($siteDefault, $moduleDefault, $siteDefault);
$published     = count(array_filter($items, static fn (array $item): bool => !empty($item['is_published'])));

$adminObject->addInfoBox(_AM_PTTNEWS_STATISTICS);
$statLine = static fn (int $count, string $label): string => sprintf($label, '<strong>' . $count . '</strong>');
$adminObject->addInfoBoxLine($statLine($counts['categories'], _AM_PTTNEWS_STAT_CATEGORIES));
$adminObject->addInfoBoxLine($statLine($counts['articles'], _AM_PTTNEWS_STAT_ARTICLES));
$adminObject->addInfoBoxLine($statLine($published, _AM_PTTNEWS_STAT_PUBLISHED));
$adminObject->addInfoBoxLine($statLine($counts['articles'] - $published, _AM_PTTNEWS_STAT_OFFLINE));
$adminObject->addInfoBoxLine($statLine($counts['translations'], _AM_PTTNEWS_STAT_TRANSLATIONS));
$adminObject->displayIndex();

foreach ($items as &$item) {
    $item['direction'] = Direction::dir((string) ($item['locale'] ?? $siteDefault));
}
unset($item);
// ponytail: Keep the current full-dashboard scope; paginate article × locale rows if real datasets outgrow it.
$coverageMatrix = ArticleCoverageMatrix::build(
    $items,
    $localeRows,
    $repository->articleTranslationCoverage(),
);
$xoopsTpl->assign('coverage_locales', $coverageMatrix['locales']);
$xoopsTpl->assign('coverage_rows', $coverageMatrix['rows']);
$xoopsTpl->display('db:pttnews_admin_index.tpl');

echo SysUtility::getServerStats();
require __DIR__ . '/admin_footer.php';
