<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Common;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

/**
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */

use Xoops\Helpers\Utility\Str;
use Xoops\ModuleTools\Internal\PackageLanguage;

/**
 * Class LetterChoice
 *
 * @api Stable Common-tier API (Lab\* is experimental, module-local code is private).
 */
class LetterChoice
{
    public $helper;
    private $criteria;
    private $field_name;
    private $alphabet;
    private $url;
    private $extra = '';
    /**
     * *#@-
     * @param mixed      $modHelper
     * @param mixed      $objHandler
     * @param null|mixed $criteria
     * @param null|mixed $field_name
     * @param mixed      $arg_name
     * @param null|mixed $url
     * @param mixed      $extra_arg
     * @param mixed      $caseSensitive
     */

    /**
     * Constructor
     *
     * @param                                $modHelper
     * @param \XoopsPersistableObjectHandler $objHandler {@link \XoopsPersistableObjectHandler}
     * @param null                           $criteria   {@link \CriteriaElement}
     * @param null                           $field_name search by field
     * @param array                          $alphabet   array of alphabet letters
     * @param string                         $arg_name   item on the current page
     * @param null                           $url
     * @param string                         $extra_arg  Additional arguments to pass in the URL
     * @param bool                           $caseSensitive
     */
    public function __construct(
        /**
         * *#@+
         */
        public $modHelper,
        private $objHandler,
        $criteria = null,
        $field_name = null,
        array $alphabet = [],
        private $arg_name = 'letter',
        $url = null,
        $extra_arg = '',
        private $caseSensitive = false
    ) {
        $this->criteria   = $criteria ?? new \CriteriaCompo();
        $this->field_name = $field_name ?? $this->objHandler->identifierName;
        //        $this->alphabet   = (count($alphabet) > 0) ? $alphabet : range('a', 'z'); // is there a way to get locale alphabet?
        //        $this->alphabet       = getLocalAlphabet();
        $config       = self::runtimeGlobal('xoopsConfig');
        $language     = is_array($config) ? (string) ($config['language'] ?? 'english') : 'english';
        PackageLanguage::load('common', $language);
        $languageFile = $this->modHelper->path('language/' . $language . '/alphabet.php');
        if (!is_file($languageFile)) {
            $languageFile = $this->modHelper->path('language/english/alphabet.php');
        }
        // A caller-supplied alphabet wins; otherwise the module's language/<lang>/alphabet.php, then a-z.
        $this->alphabet = [] !== $alphabet ? $alphabet : (is_file($languageFile) ? require $languageFile : range('a', 'z'));
        // Through Request: filtered, and '' (not a warning) when the server sets none.
        $this->url      = $url ?? \Xmf\Request::getString('SCRIPT_NAME', '', 'SERVER');
        if ('' !== $extra_arg && !Str::endsWith($extra_arg, ['&amp;', '&'])) {
            $this->extra = '&amp;' . $extra_arg;
        }
    }

    /**
     * Create choice by letter
     *
     * @param null|int $alphaCount
     * @param null|int $howmanyother
     */
    public function render($alphaCount = null, $howmanyother = null): string
    {
        $moduleDirName      = $this->modHelper->dirname();
        $moduleDirNameUpper = \mb_strtoupper($moduleDirName);
        \xoops_loadLanguage('common', $moduleDirName);
        \xoops_loadLanguage('alphabet', $moduleDirName);
        $all   = PackageLanguage::label('', 'ALL', 'All');
        $other = PackageLanguage::label('', 'OTHER', 'Other');

        $ret = '';

        $countsByLetters = $this->countsByLetter();
        // fill alphabet array
        $alphabetArray = [];
        $letter_array  = [];

        $letter                 = 'All';
        $letter_array['letter'] = $all;
        $letter_array['count']  = $alphaCount;
        $letter_array['url']    = $this->url;
        $alphabetArray[$letter] = $letter_array;

        foreach ($this->alphabet as $letter) {
            $letter_array           = [];
            $letter_array['letter'] = $letter;
            if (!$this->caseSensitive) {
                if (isset($countsByLetters[\mb_strtoupper($letter)])) {
                    $letter_array['count'] = $countsByLetters[\mb_strtoupper($letter)];
                    $letter_array['url']   = $this->url . '?' . $this->arg_name . '=' . $letter . $this->extra;
                } else {
                    $letter_array['count'] = 0;
                    $letter_array['url']   = '';
                }
            } else {
                if (isset($countsByLetters[$letter])) {
                    $letter_array['count'] = $countsByLetters[$letter];
                    $letter_array['url']   = $this->url . '?' . $this->arg_name . '=' . $letter . $this->extra;
                } else {
                    $letter_array['count'] = 0;
                    $letter_array['url']   = '';
                }
            }
            $alphabetArray[$letter] = $letter_array;
            unset($letter_array);
        }

        // Its own key: reusing $letter here overwrote the last letter of the alphabet ("Z" vanished).
        $letter_array['letter'] = $other;
        $letter_array['count']  = $howmanyother;
        $letter_array['url']    = $this->url . '?' . $this->arg_name . '=Other' . $this->extra;
        $alphabetArray['Other'] = $letter_array;

        // render output
        $theme = self::runtimeGlobal('xoTheme');
        $xoops = self::runtimeGlobal('xoops');
        if (!is_object($theme)) {
            require_once $xoops->path('/class/theme.php');
            self::setRuntimeGlobal('xoTheme', new \xos_opal_Theme());
        }
        require_once $xoops->path('/class/template.php');
        $choiceByLetterTpl          = new \XoopsTpl();
        $choiceByLetterTpl->setCaching(0); // Smarty::CACHING_OFF, written as 0 so it works with Smarty 4 (XOOPS 2.7.5) and Smarty 5
        $choiceByLetterTpl->assign('alphabet', $alphabetArray);
        // The module's template when it registers one, else the package default.
        $ret .= $choiceByLetterTpl->fetch(
            \Xoops\ModuleTools\Internal\Presentation\PackageTemplate::resolve($choiceByLetterTpl, "{$this->modHelper->dirname()}_letterschoice.tpl", 'moduletools_letterschoice.tpl')
        );
        unset($choiceByLetterTpl);

        return $ret;
    }

    /** @return array<int|string, int> */
    private function countsByLetter(): array
    {
        $field = $this->field_name;
        $table = $this->objHandler->table;
        if (
            !\is_string($field) || 1 !== \preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $field)
            || !\is_string($table) || 1 !== \preg_match('/\A[A-Za-z0-9_]+\z/', $table)
            || !\method_exists($this->objHandler, 'create')
        ) {
            return [];
        }
        $object = $this->objHandler->create(false);
        if (!$object instanceof \XoopsObject || !\array_key_exists($field, $object->getVars())) {
            return [];
        }

        $db = $this->objHandler->db;
        if (!\method_exists($db, 'fetchArray')) {
            return [];
        }
        $initial = "LEFT(`$field`, 1)";
        // Binary grouping keeps lowercase and uppercase initials distinct under a case-insensitive table collation.
        $expression = $this->caseSensitive ? "CAST($initial AS BINARY)" : "UPPER($initial)";
        $where = $this->criteria->renderWhere($db);
        $result = $db->query("SELECT $expression AS letter, COUNT(*) AS total FROM `$table` $where GROUP BY $expression");
        if (false === $result) {
            return [];
        }

        $counts = [];
        while (\is_array($row = $db->fetchArray($result))) {
            $letter = (string) $row['letter'];
            if ('' !== $letter) {
                $counts[$letter] = (int) $row['total'];
            }
        }

        return $counts;
    }

    /** @legacy-global-accessor */
    private static function runtimeGlobal(string $name): mixed
    {
        return $GLOBALS[$name] ?? null;
    }

    /** @legacy-global-accessor */
    private static function setRuntimeGlobal(string $name, mixed $value): void
    {
        $GLOBALS[$name] = $value;
    }
}
