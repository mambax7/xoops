<?php

/**
 * admin/about.php
 *
 * @copyright  Copyright © 2013 geekwright, LLC. All rights reserved.
 * @license    gwiki/docs/license.txt  GNU General Public License (GPL)
 * @since      1.0
 * @author     Richard Griffith <richard@geekwright.com>
 * @package    gwiki
 */

require_once dirname(__DIR__, 3) . '/mainfile.php';
defined('XOOPS_TRUST_PATH') || exit('set XOOPS_TRUST_PATH in mainfile.php');

$mydirname = basename(dirname(__DIR__)) ;
$mydirpath = dirname(__DIR__) ;
require $mydirpath . '/mytrustdirname.php' ; // set $mytrustdirname

require XOOPS_TRUST_PATH . '/modules/' . $mytrustdirname . '/admin/admin_header.php';

$moduleWorkspace->header();

$queryFormat = "SELECT `type`, '%s' as age, COUNT(*) as count FROM `" . $xoopsDB->prefix($mydirname . '_log')
               . '` WHERE `timestamp` > NOW() - INTERVAL %d SECOND GROUP BY `type`, 2 ';

$sql = '';
$sql .= sprintf($queryFormat, 'month', 30 * 24 * 60 * 60);
$sql .= 'UNION ALL ';
$sql .= sprintf($queryFormat, 'week', 7 * 24 * 60 * 60);
$sql .= 'UNION ALL ';
$sql .= sprintf($queryFormat, 'day', 24 * 60 * 60);
$sql .= 'UNION ALL ';
$sql .= sprintf($queryFormat, 'hour', 60 * 60);
// Initialise $rawStats up-front so a failed query degrades gracefully
// to an empty chart rather than causing a fatal error in the admin page.
$rawStats = [];

$result = $xoopsDB->query($sql);
if (!$xoopsDB->isResultSet($result) || !($result instanceof \mysqli_result)) {
    trigger_error(\sprintf(_DB_QUERY_ERROR, $sql) . $xoopsDB->error(), E_USER_WARNING);
} else {
    while (false !== ($row = $xoopsDB->fetchArray($result))) {
        $rawStats[$row['type']][$row['age']] = $row['count'];
    }
}
$ages = ['month', 'week', 'day', 'hour'];
$stats = [];
foreach ($rawStats as $type => $hits) {
    $stats[$type] = [];
}
ksort($stats);
$keys = array_keys($stats);
foreach ($keys as $type) {
    $count = [];
    foreach ($ages as $age) {
        $count[] = isset($rawStats[$type][$age]) ? (int) $rawStats[$type][$age] : 0;
    }
    $stats[$type] = $count;
}

$height = (count($keys) + 1) * 24;

//
// http://gionkunz.github.io/chartist-js/examples.html#example-bar-horizontal
// When $stats is empty we leave $seriesData empty as well, so the
// payload is `labels: [], series: []` — a genuinely empty chart
// rather than a chart with empty labels but four [[],[],[],[]] series.
$seriesData = [];
if (!empty($stats)) {
    for ($i = 0; $i < 4; ++$i) {
        $newSet = [];
        foreach ($stats as $set) {
            $newSet[] = $set[$i] - (($i < 3) ? $set[$i + 1] : 0);
        }
        $seriesData[] = $newSet;
    }
}

// Build the inline JS payload via json_encode so any value embedded in
// the chart script is well-formed JS regardless of label content. The
// JSON_HEX_* flags keep the payload safe inside an HTML <script> block;
// JSON_THROW_ON_ERROR converts any encoding failure (e.g. invalid UTF-8
// in a label) into a catchable \JsonException. On failure we degrade
// gracefully to an empty chart and log a warning rather than causing
// a fatal error in the admin stats page.
$jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR;
try {
    $labelsJson = json_encode(array_keys($stats), $jsonFlags);
    $seriesJson = json_encode(array_reverse($seriesData), $jsonFlags);
    $heightJson = json_encode($height, $jsonFlags);
} catch (\JsonException $e) {
    trigger_error('Unable to encode Protector stats chart data: ' . $e->getMessage(), E_USER_WARNING);
    $labelsJson = '[]';
    $seriesJson = '[]';
    $heightJson = '24';
}

$script = <<<EOS
new Chartist.Bar('.ct-chart', {
  labels: {$labelsJson},
  series: {$seriesJson}

}, {
  seriesBarDistance: 10,
  reverseData: true,
  horizontalBars: true,
  stackBars: true,
  height: {$heightJson},
  axisY: {
        offset: 120
  },
  axisX: {
    position: 'start',
    labelInterpolationFnc: function(value, index) {
      return Math.round(value);
    }
  }
});
EOS;

$GLOBALS['xoTheme']->addStylesheet('modules/protector/assets/css/chartist.min.css');
$GLOBALS['xoTheme']->addScript('modules/protector/assets/js/chartist.min.js');
$GLOBALS['xoTheme']->addScript('', [], $script);
$styles = <<<EOSS
.ct-series-a .ct-bar { stroke: grey; }
.ct-series-b .ct-bar { stroke: orange; }
.ct-series-c .ct-bar { stroke: yellow; }
.ct-series-d .ct-bar { stroke: red; }
.colorkeys {
  display: inline;
  width: 20px;
  height: 20px;
  margin: 5px;
  border: 1px solid rgba(0, 0, 0, .2);
}

.color-series-a { background: grey; }
.color-series-b { background: orange; }
.color-series-c { background: yellow; }
.color-series-d { background: red; }
EOSS;
$GLOBALS['xoTheme']->addStylesheet('', [], $styles);


$moduleAdmin = \Xmf\Module\Admin::getInstance();

$moduleWorkspace->navigation($moduleAdmin, basename(__FILE__));

echo '<h3>' . _AM_ADMINSTATS_TITLE . '</h3>';
echo '<div class="ct-chart xct-minor-seventh"></div>';
echo '<script>' . $script . '</script>';

echo '<div class="right">'
    . '<div class="colorkeys color-series-a">&nbsp;&nbsp;&nbsp;</div><span>' . _AM_ADMINSTATS_LAST_MONTH . ' </span>'
    . '<div class="colorkeys color-series-b">&nbsp;&nbsp;&nbsp;</div><span>' . _AM_ADMINSTATS_LAST_WEEK . ' </span>'
    . '<div class="colorkeys color-series-c">&nbsp;&nbsp;&nbsp;</div><span>' . _AM_ADMINSTATS_LAST_DAY . ' </span>'
    . '<div class="colorkeys color-series-d">&nbsp;&nbsp;&nbsp;</div><span>' . _AM_ADMINSTATS_LAST_HOUR . '</span>'
    . '</div>';

/*

new Chartist.Bar('.ct-chart', {
  labels: ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
  series: [
    [5, 4, 3, 7, 5, 15, 8],
    [5, 4, 3, 7, 5, 10, 3],
    [3, 2, 9, 5, 4, 6, 4]
]
}, {
    seriesBarDistance: 10,
  reverseData: true,
  horizontalBars: true,
  axisY: {
        offset: 70
  }
});
*/
$moduleWorkspace->footer();

/*
SELECT `type`, 'month', COUNT(*) FROM `wvgw_protector_log` WHERE `timestamp` < NOW() - 30*24*60*60 GROUP BY `type`, 2
UNION ALL
SELECT `type`, 'week', COUNT(*) FROM `wvgw_protector_log` WHERE `timestamp` < NOW() - 7*24*60*60 GROUP BY `type`, 2
UNION ALL
SELECT `type`, 'day', COUNT(*) FROM `wvgw_protector_log` WHERE `timestamp` < NOW() - 24*60*60 GROUP BY `type`, 2
UNION ALL
SELECT `type`, 'hour', COUNT(*) FROM `wvgw_protector_log` WHERE `timestamp` < NOW() - 60*60 GROUP BY `type`, 2
*/
