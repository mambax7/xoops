<?php

// The checks of Protector: what is safe, what is not, and what to do about it.

include XOOPS_ROOT_PATH . '/include/cp_header.php';
include __DIR__ . '/admin_header.php';

$escape = \Xoops\Helpers\Utility\HtmlBuilder::escape(...);
$conf   = $workspaceHelper->getConfig();
$conf   = is_array($conf) ? $conf : [];

// The address under which a browser would find XOOPS_TRUST_PATH, or '' when it is outside of what the web server shows.
$trustUrl = (static function (): string {
    $folders = static fn (string $path): array => explode('/', trim(str_replace('\\', '/', $path), '/'));
    $root    = $folders(XOOPS_ROOT_PATH);
    $trust   = $folders(XOOPS_TRUST_PATH);
    // Windows does not care about C: or c:
    $same     = static fn (string $one, string $other): bool => '\\' === DIRECTORY_SEPARATOR ? 0 === strcasecmp($one, $other) : $one === $other;
    $sitePath = trim((string) parse_url(XOOPS_URL, PHP_URL_PATH), '/');
    $site     = '' === $sitePath ? [] : explode('/', $sitePath);
    $common   = 0;
    while (isset($root[$common], $trust[$common]) && $same($root[$common], $trust[$common])) {
        ++$common;
    }
    $up = count($root) - $common;
    if ($up > count($site)) {
        return '';
    }
    $host = '' === $sitePath ? rtrim(XOOPS_URL, '/') : substr(rtrim(XOOPS_URL, '/'), 0, -strlen('/' . $sitePath));
    $path = [...array_slice($site, 0, count($site) - $up), ...array_map(rawurlencode(...), array_slice($trust, $common))];

    return $host . '/' . implode('/', [...$path, 'modules', 'protector']);
})();

$isOn     = static fn (string $setting): bool => filter_var(ini_get($setting), FILTER_VALIDATE_BOOLEAN);
$active   = empty($conf['global_disabled']); // Protector as a whole can be turned off
$patched  = defined('PROTECTOR_PRECHECK_INCLUDED') && defined('PROTECTOR_POSTCHECK_INCLUDED');
$settings = XOOPS_URL . '/modules/system/admin.php?fct=preferences&op=showmod&mod=' . (int) $xoopsModule->getVar('mid');

// state: ok, bad (not secure), hint (could be better) or wait (the browser finds out)
$checks = [
    [
        'state' => '' === $trustUrl ? 'ok' : 'wait',
        'title' => _AM_ADV_TRUSTPATH,
        'name'  => 'XOOPS_TRUST_PATH',
        'text'  => _AM_ADV_TRUSTPATH_WHY,
        'fix'   => _AM_ADV_TRUSTPATH_FIX,
        'links' => '' === $trustUrl ? [] : [$trustUrl . '/public_check.php' => _AM_ADV_TRUSTPATH_LINK],
    ],
    [
        'state' => $patched ? 'ok' : 'bad',
        'title' => _AM_ADV_MAINFILE,
        'name'  => 'mainfile.php',
        'text'  => _AM_ADV_MAINFILE_WHY,
        'fix'   => _AM_ADV_MAINUNPATCHED,
    ],
    [
        'state' => $active && !empty($conf['enable_dblayertrap']) ? 'ok' : 'hint',
        'title' => _AM_ADV_DATABASE,
        'text'  => _AM_ADV_DATABASE_WHY,
        'fix'   => _AM_ADV_DATABASE_FIX,
        'links' => [$settings => _PREFERENCES],
    ],
    [
        'state' => 'xoops' === strtolower(XOOPS_DB_PREFIX) ? 'bad' : 'ok',
        'title' => _AM_ADV_PREFIX,
        'name'  => XOOPS_DB_PREFIX,
        'text'  => _AM_ADV_PREFIX_WHY,
        'fix'   => _AM_ADV_PREFIX_FIX,
        'links' => ['prefix_manager.php' => _AM_ADV_LINK_TO_PREFIXMAN],
    ],
    [
        'state' => $isOn('allow_url_include') ? 'bad' : 'ok',
        'title' => _AM_ADV_URLINCLUDE,
        'name'  => 'allow_url_include',
        'text'  => _AM_ADV_URLINCLUDE_WHY,
        'fix'   => _AM_ADV_URLINCLUDE_FIX,
        'code'  => 'allow_url_include = Off',
    ],
    [
        'state' => $isOn('session.use_trans_sid') ? 'bad' : 'ok',
        'title' => _AM_ADV_SESSIONID,
        'name'  => 'session.use_trans_sid',
        'text'  => _AM_ADV_SESSIONID_WHY,
        'fix'   => _AM_ADV_SESSIONID_FIX,
        'code'  => 'session.use_trans_sid = 0',
    ],
    [
        'state' => $isOn('allow_url_fopen') ? 'hint' : 'ok',
        'title' => _AM_ADV_URLFOPEN,
        'name'  => 'allow_url_fopen',
        'text'  => _AM_ADV_URLFOPEN_WHY,
        'fix'   => _AM_ADV_URLFOPEN_FIX,
        'code'  => 'allow_url_fopen = Off',
    ],
];
// What needs work comes first.
$order = ['bad' => 0, 'wait' => 1, 'hint' => 2, 'ok' => 3];
usort($checks, static fn (array $a, array $b): int => $order[$a['state']] <=> $order[$b['state']]);

$labels = ['ok' => _AM_ADV_OK, 'bad' => _AM_ADV_NOTSECURE, 'hint' => _AM_ADV_HINT, 'wait' => _AM_ADV_WAIT, 'unknown' => _AM_ADV_UNKNOWN];
$tests  = [
    [
        'title'  => _AM_ADV_CHECKCONTAMI,
        'text'   => _AM_ADV_CONTAMI_WHAT,
        'expect' => $active && !empty($conf['contami_action']) ? _AM_ADV_CONTAMI_EXPECT : _AM_ADV_EXPECT_NOTHING,
        'url'    => XOOPS_URL . '/index.php?xoopsConfig%5Bnocommon%5D=1',
    ],
    [
        'title'  => _AM_ADV_CHECKISOCOM,
        'text'   => _AM_ADV_ISOCOM_WHAT,
        'expect' => $active && !empty($conf['isocom_action']) ? _AM_ADV_ISOCOM_EXPECT : _AM_ADV_EXPECT_NOTHING,
        'url'    => XOOPS_URL . '/index.php?cid=' . urlencode(',password /*'),
    ],
];

$moduleWorkspace->header();
$GLOBALS['xoTheme']->addStylesheet('modules/' . $moduleDir . '/assets/css/advisory.css');
$GLOBALS['xoTheme']->addScript('modules/' . $moduleDir . '/assets/js/advisory.js');
include __DIR__ . '/mymenu.php';
?>
<div class="pr-advisory" data-trust-url="<?= $escape($trustUrl) ?>" data-labels="<?= $escape((string) json_encode($labels)) ?>">
    <p class="pr-summary" role="status" data-good="<?= $escape(_AM_ADV_SUMMARY_GOOD) ?>" data-bad="<?= $escape(_AM_ADV_SUMMARY_BAD) ?>"></p>
    <ul class="pr-checks">
        <?php foreach ($checks as $check) : ?>
            <li class="pr-check" data-state="<?= $check['state'] ?>">
                <details<?= 'bad' === $check['state'] ? ' open' : '' ?>>
                    <summary>
                        <span class="pr-title"><?= $escape($check['title']) ?></span>
                        <?php if (isset($check['name'])) : ?><code><?= $escape($check['name']) ?></code><?php endif ?>
                        <span class="pr-state"><?= $escape($labels[$check['state']]) ?></span>
                    </summary>
                    <div class="pr-text">
                        <p><?= $escape($check['text']) ?></p>
                        <div class="pr-fix">
                            <p><strong><?= $escape(_AM_ADV_WHATTODO) ?></strong> <?= $escape($check['fix']) ?></p>
                            <?php if (isset($check['code'])) : ?><pre><?= $escape($check['code']) ?></pre><?php endif ?>
                        </div>
                        <?php foreach ($check['links'] ?? [] as $url => $label) : ?>
                            <a href="<?= $escape($url) ?>"<?= str_ends_with($url, 'public_check.php') ? ' target="_blank" rel="noopener"' : '' ?>><?= $escape($label) ?></a>
                        <?php endforeach ?>
                    </div>
                </details>
            </li>
        <?php endforeach ?>
    </ul>

    <h3><?= $escape(_AM_ADV_SUBTITLECHECK) ?></h3>
    <p><?= $escape(_AM_ADV_TESTS_INTRO) ?></p>
    <ul class="pr-tests">
        <?php foreach ($tests as $test) : ?>
            <li>
                <h4><?= $escape($test['title']) ?></h4>
                <p><?= $escape($test['text']) ?></p>
                <p><strong><?= $escape(_AM_ADV_EXPECT) ?></strong> <?= $escape($test['expect']) ?></p>
                <a class="mt-button" href="<?= $escape($test['url']) ?>" target="_blank" rel="noopener"><?= $escape(_AM_ADV_RUNTEST) ?></a>
            </li>
        <?php endforeach ?>
    </ul>
</div>
<?php
$moduleWorkspace->footer();