<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Testdata;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

/**
 * Row insertion mode for synthetic testdata generation.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */
enum GenerationMode: string
{
    case Add     = 'add';
    case Replace = 'replace';
}
