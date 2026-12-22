<?php

declare(strict_types=1);

require __DIR__ . '/admin_header.php';

xoops_cp_header();
$adminObject->displayNavigation(basename(__FILE__));
$adminObject->displayAbout(false);
require __DIR__ . '/admin_footer.php';
