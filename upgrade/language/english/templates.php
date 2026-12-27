<?php

// _LANGCODE: en
// _CHARSET : UTF-8
// Translator: XOOPS Translation Team

// The check of the templates, for XOOPS 2.8 (Smarty 5)
define('_XOOPS_TEMPLATES_CHECK', 'Check of the templates');
define('_XOOPS_TEMPLATES_OFFER', '<h3>Do your templates work with XOOPS 2.8?</h3><p>XOOPS 2.8 runs on <strong>Smarty 5</strong>. It refuses some old tags, and a page with such a template does not open. This page looks into the templates of your themes and modules and shows what to do before the upgrade. Templates that you have changed in the database are not checked.</p>');
define('_XOOPS_TEMPLATES_TITLE', 'Tags and functions');
define('_XOOPS_TEMPLATES_ALL_GOOD', 'Nothing found: these templates work with XOOPS 2.8.');
define('_XOOPS_TEMPLATES_CHECKED', 'Templates checked: %d');
define('_XOOPS_TEMPLATES_WHERE', 'Theme or module');
define('_XOOPS_TEMPLATES_STOPS', 'Stops now');
define('_XOOPS_TEMPLATES_LATER', 'Works, can wait');
define('_XOOPS_TEMPLATES_REPAIRABLE', 'Can be repaired here');
define('_XOOPS_TEMPLATES_THEME', 'Theme %s');
define('_XOOPS_TEMPLATES_MODULE', 'Module %s');
define('_XOOPS_TEMPLATES_WHAT', 'Result');
define('_XOOPS_TEMPLATES_TODO', 'What to do');
define('_XOOPS_TEMPLATES_REPAIR', 'Repair these templates now');
define('_XOOPS_TEMPLATES_REPAIR_HELP', 'XOOPS changes only what gives the same page as before, and keeps a copy of every changed file next to it (*.preflight-bak).');
define('_XOOPS_TEMPLATES_REPAIRABLE_HELP', 'The button "Repair these templates now" does it.');

// What to do, for each finding
define('_XOOPS_TEMPLATES_TODO_PHP', 'PHP code in a template no longer runs. Move it into the module and hand the result over with assign(), or write a Smarty plugin. For a theme or module of somebody else, look for a newer version.');
define('_XOOPS_TEMPLATES_TODO_INSERT', '{insert} is gone. Assign the value in PHP, or write a Smarty function plugin. {nocache} keeps a part out of the cache.');
define('_XOOPS_TEMPLATES_TODO_NOCACHE', '{make_nocache} is gone. Put the part between {nocache} and {/nocache}.');
define('_XOOPS_TEMPLATES_TODO_SCOPE', '{config_load} no longer knows "scope". Remove it; the values are valid in this template and in those that it includes.');
define('_XOOPS_TEMPLATES_TODO_FUNCTION', 'Templates cannot call this PHP function. Do it in PHP and assign the result. For the first entry of a list write $list.0, for a constant $smarty.const.NAME.');
define('_XOOPS_TEMPLATES_TODO_DATE', 'PHP will drop this kind of date format. Assign the finished date from PHP, for example with formatTimestamp().');

// Quotes and tags from the time before Smarty 4
define('_XOOPS_TEMPLATES_OLD_TITLE', 'Old spellings');
define('_XOOPS_TEMPLATES_OLD_TEXT', 'Quotes and tags from the time before Smarty 4. Each finding stops the page, and all of them can be repaired here.');

// The form
define('_XOOPS_TEMPLATES_MODE_ALL', 'Everything (recommended)');
define('_XOOPS_TEMPLATES_MODE_OLD', 'Only old spellings');
define('_XOOPS_TEMPLATES_MODE_TAGS', 'Only tags and functions');
define('_XOOPS_TEMPLATES_FIX', 'Repair while checking. A copy of every changed file stays next to it (*.preflight-bak).');

// The stop before the upgrade
define('_XOOPS_TEMPLATES_GATE_BLOCKED', 'The upgrade waits: some templates contain PHP code, and their pages would not open afterwards.');
define('_XOOPS_TEMPLATES_GATE_INTRO', 'These templates contain &lt;{php}&gt; or &lt;{include_php}&gt;:');
define('_XOOPS_TEMPLATES_GATE_GUIDANCE', 'If you do not use these themes or modules, or if the files are old copies, you can continue. Otherwise move the PHP code into the module and hand the result over with assign(), or install a newer version. Then check again.');
define('_XOOPS_TEMPLATES_GATE_OVERRIDE', 'I know that pages with these templates will not open, and I continue.');
define('_XOOPS_TEMPLATES_GATE_CONTINUE', 'Continue with the upgrade');
