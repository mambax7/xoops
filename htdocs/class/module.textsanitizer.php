<?php
/**
 * XOOPS TextSanitizer extension
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright       (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license             GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package             class
 * @since               2.0.0
 * @author              Kazumi Ono (http://www.myweb.ne.jp/, http://jp.xoops.org/)
 * @author              Goghs Cheng (http://www.eqiao.com, http://www.devbeez.com/)
 * @author              Taiwen Jiang <phppp@users.sourceforge.net>
 */

/**
 * Abstract class for extensions
 *
 * @author              Taiwen Jiang <phppp@users.sourceforge.net>
 * @copyright       (c) 2000-2026 XOOPS Project (https://xoops.org)
 */
class MyTextSanitizerExtension
{
    public $instance;
    public $myts;
    public $config;
    public $image_path;

    /**
     * Constructor
     *
     * @param MyTextSanitizer $myts
     */
    public function __construct(MyTextSanitizer $myts)
    {
        $this->myts         = $myts;
        $this->image_path = XOOPS_URL . '/images/form';
    }

    /**
     * loadConfig
     *
     * @param  string $path
     * @return string|array
     */
    public static function loadConfig($path = null)
    {
        $myts   = \MyTextSanitizer::getInstance();
        $extensionName = (null === $path) ? '' : basename($path);
        $pathDist = $myts->path_basic;
        $pathConfig = $myts->path_config;

        if ('' !== $extensionName) {
            $configFileName = $pathConfig . '/config.' . $extensionName . '.php';
            $distFileName = $pathDist . '/' . $extensionName . '/config.' . $extensionName . '.dist.php';
        } else {
            $configFileName = $pathConfig . '/config.php';
            $distFileName = $pathDist . '/config.dist.php';
        }
        if (!file_exists($configFileName)) {
            if (false === copy($distFileName, $configFileName)) {
                trigger_error('Could not create textsanitizer config file ' . basename($configFileName));
                // The shipped defaults are what the copy would have held.
                return is_file($distFileName) ? include $distFileName : [];
            }
        }
        $configs = include $configFileName;
        return $configs;
    }

    /**
     * Merge Config
     *
     * @param  array $config_default
     * @param  array $config_custom
     * @return array
     */
    public static function mergeConfig($config_default, $config_custom)
    {
        if (is_array($config_custom)) {
            foreach ($config_custom as $key => $val) {
                if (is_array($config_default[$key])) {
                    $config_default[$key] = self::mergeConfig($config_default[$key], $config_custom[$key]);
                } else {
                    $config_default[$key] = $val;
                }
            }
        }

        return $config_default;
    }

    /**
     * encode
     *
     * @param string $textarea_id id attribute of text area
     *
     * @return array
     */
    public function encode($textarea_id)
    {
        return [[], []];
    }

    /**
     * decode
     *
     * @param string $url
     * @param string|integer $width
     * @param string|integer $height
     *
     * @return Null
     */
    public static function decode($url, $width, $height)
    {
        return null;
    }
}

/**
 * Class to "clean up" text for various uses
 *
 * <strong>Singleton</strong>
 *
 * @package       kernel
 * @subpackage    core
 * @author        Kazumi Ono <onokazu@xoops.org>
 * @author        Taiwen Jiang <phppp@users.sourceforge.net>
 * @author        Goghs Cheng
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 */
class MyTextSanitizer
{
    /** Nested [quote] levels converted; deeper levels stay as text. */
    public const MAX_QUOTE_DEPTH = 16;

    /**
     *
     * @var array
     */
    public $smileys = [];

    /**
     */
    public $censorConf;

    /**
     *
     * @var string holding reference to text
     */
    public $text         = '';
    public $patterns     = [];
    public $replacements = [];
    public $callbackPatterns = [];
    public $callbacks        = [];

    public $path_basic;
    public $path_config;
    public $path_plugin;

    public $config;

    /**
     * Constructor of this class
     *
     * Gets allowed html tags from admin config settings
     * <br> should not be allowed since nl2br will be used
     * when storing data.
     *
     * @access private
     */

    public function __construct()
    {
        $this->path_basic  = XOOPS_ROOT_PATH . '/class/textsanitizer';
        $this->path_config = XOOPS_VAR_PATH . '/configs/textsanitizer';
        $this->path_plugin = XOOPS_ROOT_PATH . '/Frameworks/textsanitizer';
        $this->config      = $this->loadConfig();
    }

    /**
     * Enter description here...
     *
     * @param  string $name
     * @return array|string
     */
    public function loadConfig($name = null)
    {
        // NB: sending a null name results in an infinite loop
        if (!empty($name)) {
            return MyTextSanitizerExtension::loadConfig($name);
        }

        $configFileName = $this->path_config . '/config.php';
        $distFileName = $this->path_basic . '/config.dist.php';

        if (!file_exists($configFileName)) {
            if (false === copy($distFileName, $configFileName)) {
                trigger_error('Could not create textsanitizer config file ' . basename($configFileName));
                // The shipped defaults are what the copy would have held.
                return is_file($distFileName) ? include $distFileName : [];
            }
        }
        return include $configFileName;
    }

    /**
     * Enter description here...
     *
     * @param  array $config_default
     * @param  array $config_custom
     * @return mixed
     */
    public function mergeConfig($config_default, $config_custom)
    {
        if (is_array($config_custom)) {
            foreach ($config_custom as $key => $val) {
                if (isset($config_default[$key]) && \is_array($config_default[$key])) {
                    $config_default[$key] = $this->mergeConfig($config_default[$key], $config_custom[$key]);
                } else {
                    $config_default[$key] = $val;
                }
            }
        }

        return $config_default;
    }

    /**
     * Access the only instance of this class
     *
     * @return MyTextSanitizer
     */
    public static function getInstance()
    {
        static $instance;
        if (!isset($instance)) {
            $instance = new MyTextSanitizer();
        }

        return $instance;
    }

    /**
     * Get the smileys
     *
     * @param bool $isAll TRUE for all smileys, FALSE for smileys with display = 1
     *
     * @return array
     */
    public function getSmileys($isAll = true)
    {
        if (count($this->smileys) == 0) {
            /** @var XoopsMySQLDatabase $xoopsDB */
            $xoopsDB = XoopsDatabaseFactory::getDatabaseConnection();
            $sql     = 'SELECT * FROM ' . $xoopsDB->prefix('smiles');
            $result  = $xoopsDB->query($sql);
            if ($xoopsDB->isResultSet($result)) {
                while (false !== ($smiles = $xoopsDB->fetchArray($result))) {
                    $this->smileys[] = $smiles;
                }
            }
        }
        if ($isAll) {
            return $this->smileys;
        }

        $smileys = [];
        foreach ($this->smileys as $smile) {
            if (empty($smile['display'])) {
                continue;
            }
            $smileys[] = $smile;
        }

        return $smileys;
    }

    /**
     * Replace emoticons in the message with smiley images
     *
     * @param  string $message
     * @return string
     */
    public function smiley($message)
    {
        $map = [];
        foreach ($this->getSmileys() as $smile) {
            $code = (string) $smile['code'];
            if ($code === '') {
                continue;
            }
            $img = '<img class="imgsmile" src="' . XOOPS_UPLOAD_URL . '/' . htmlspecialchars($smile['smile_url'], ENT_QUOTES | ENT_HTML5) . '" alt="" />';
            // displayTarea() escapes before this runs, so <3 arrives as &lt;3.
            $map[$code] = $img;
            $map[htmlspecialchars($code, ENT_COMPAT)] = $img;
            $map[htmlspecialchars($code, ENT_QUOTES)] = $img;
        }

        // One pass, longest code first: no code matches part of another code, or
        // markup inserted for an earlier smiley.
        return $map === [] ? $message : strtr($message, $map);
    }

    /**
     * Callback to process email address match
     *
     * @param array $match array of matched elements
     *
     * @return string
     */
    protected function makeClickableCallbackEmailAddress($match)
    {
        // Decode only this matched token (never the whole buffer) so a pre-encoded
        // address round-trips to a single, safely re-encoded output.
        $email = html_entity_decode($match[2], ENT_QUOTES, 'UTF-8');
        return $match[1] . '<a href="mailto:' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . '</a>';
    }

    public function makeClickable($text) {
        // Do NOT entity-decode the whole buffer here. displayTarea() may have
        // already encoded this text for safe display, and decoding everything back
        // would undo that encoding. Each match below decodes only its own URL or
        // email token and then re-encodes it, so links render correctly while the
        // surrounding text keeps the encoding displayTarea() applied.

        // Convert line breaks and multiple spaces to a single space, except inside
        // <pre>: there whitespace is content (code indentation, alignment).
        $text = preg_replace_callback(
            '#<pre(?=[\s/>]).*?(?:</pre\s*>|\z)|\s+#is',
            static fn(array $m): string => $m[0][0] === '<' ? $m[0] : ' ',
            $text
        ) ?? $text;

        // Link only text between tags. A URL inside an attribute that BBCode
        // generated (href, src, title) must never get an anchor written into it,
        // and the text of an existing anchor is never linked a second time.
        // Tag names follow HTML (any name, custom elements included); a quote
        // opens a value only after "=". A bare "<http://...>" stays text: the
        // anchor written into it leaves "<<a", which the browser shows as text.
        // Comments, CDATA, <!...> and <?...> are one part each and run to the end
        // of the text when unclosed, so they never end before the browser's.
        $bareUrl = '(?!(?:https?|s?ftp|file|custom)://[^\s<>"\']*>)';
        $parts = preg_split(
            '#(<!--.*?(?:-->|\z)|<!\[CDATA\[.*?(?:\]\]>|\z)|<[!?][^<>]*+(?:>|\z)|</[^a-z<>][^<>]*+(?:>|\z)'
            . '|</?' . $bareUrl . '[a-z][^\s/<>]*+(?:[\s/](?:[^<>"\'=]|=\s*+(?:"[^"]*"|\'[^\']*\'|[^\s<>"\'][^\s<>]*+)?)*+)?>)#is',
            $text,
            -1,
            PREG_SPLIT_DELIM_CAPTURE
        );
        if (false === $parts) {
            return $text; // PCRE failure: leave it unlinked rather than guess
        }
        $inAnchor = 0;
        $rawText  = ''; // open script/style/textarea/...: its content is not markup
        $broken   = false;
        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                if ($rawText !== '') {
                    if (preg_match('#^</' . $rawText . '(?=[\s/>])#i', $part)) {
                        $rawText = '';
                    }
                } elseif (preg_match('#^<(script|style|textarea|title|xmp|iframe|noembed|noframes|noscript|plaintext|pre)(?=[\s/>])#i', $part, $m)) {
                    // <pre> holds code: shown literally, never linked.
                    $rawText = strtolower($m[1]);
                    $broken  = $broken || 'plaintext' === $rawText; // never closes
                } elseif (preg_match('#^<(/?)a(?=[\s/>])#i', $part, $m)) {
                    // <a/> opens an anchor in HTML, and </a/ > closes one.
                    $inAnchor = max(0, $inAnchor + ($m[1] === '' ? 1 : -1));
                }
            } elseif (!$broken && $rawText === '' && $part !== '') {
                // A tag that did not parse (unclosed, a stray quote) may hold every
                // later "tag" in one of its attributes, inside an anchor or not:
                // link nothing from its "<" on.
                $cut = preg_split('#<(?=[!?/]|' . $bareUrl . '[a-z])#i', $part, 2);
                $broken = isset($cut[1]);
                if ($inAnchor === 0) {
                    $parts[$i] = $this->makeClickableText($cut[0]) . ($broken ? '<' . $cut[1] : '');
                }
            }
        }

        return implode('', $parts);
    }

    /**
     * Link URLs and email addresses in a run of text that contains no tags
     *
     * @param string $text
     *
     * @return string
     */
    private function makeClickableText(string $text): string
    {
        // Convert email addresses into clickable mailto links
        $pattern = "/(^|[\s\n]|<br\s*\/?>)([-_a-z0-9\'+*$^&%=~!?{}]+(?:\.[-_a-z0-9\'+*$^&%=~!?{}]+)*@[-a-z0-9.]+\.[a-z]{2,6})/i";
        $text = preg_replace_callback($pattern, [$this, 'makeClickableCallbackEmailAddress'], $text);

        // Convert URLs into clickable links, allowing for angle brackets, file paths, and custom protocols
        $pattern = "/(\s|^|[\(\[\{>])(<)?((https?:\/\/|s?ftp:\/\/|file:\/\/|custom:\/\/|www\.)[^\s<>\(\)\[\]]+[^\s<>\(\)\[\]\.,!\"'\(\)\[\]{}<>])(?<![\.,!\"'\(\)\[\]{}])/";
        $text = preg_replace_callback(
            $pattern,
            function ($matches) {
                // Decode only the matched URL token so a pre-encoded URL round-trips
                // to a single, safely re-encoded href (&amp; stays &amp;, not &amp;amp;).
                $url = html_entity_decode($matches[3], ENT_QUOTES, 'UTF-8');
                $prefix = $matches[1]; // space, bracket or '' at the start of the text
                $openingBracket = $matches[2]; // opening angle bracket, if any

                // Ensure the URL is not a javascript: URL
                if (stripos($url, 'javascript:') === 0) {
                    return $matches[0];
                }

                // Add http prefix if missing
                if (strpos($url, 'www.') === 0) {
                    $url = 'http://' . $url;
                }

                // Allow only specific protocols
                $allowedProtocols = ['http://', 'https://', 'ftp://', 'sftp://', 'file://', 'custom://'];
                $protocolAllowed = false;
                foreach ($allowedProtocols as $protocol) {
                    if (strpos($url, $protocol) === 0) {
                        $protocolAllowed = true;
                        break;
                    }
                }
                if (!$protocolAllowed) {
                    return $matches[0];
                }

                $relAttr = (strpos($url, 'ftp://') === 0 || strpos($url, 'sftp://') === 0 || strpos($url, 'file://') === 0 || strpos($url, 'custom://') === 0) ? 'external' : 'external noopener nofollow';
                return $prefix . $openingBracket . '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="' . $relAttr . '">' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '</a>';
            },
            $text
        );

        return (string) $text;
    }

    /**
     * MyTextSanitizer::truncate()
     *
     * @param  mixed $text
     * @return mixed|string
     */
    public function truncate($text)
    {
        $instance = \MyTextSanitizer::getInstance();
        if (empty($text) || empty($instance->config['truncate_length']) || strlen($text) < $instance->config['truncate_length']) {
            return $text;
        }
        $len = floor($instance->config['truncate_length'] / 2);
        $ret = substr($text, 0, $len) . ' ... ' . substr($text, 5 - $len);

        return $ret;
    }

    /**
     * Replace XoopsCodes with their equivalent HTML formatting
     *
     * @param  string   $text
     * @param  bool|int $allowimage Allow images in the text?
     *                              On FALSE, uses links to the images.
     * @return string
     */
    public function &xoopsCodeDecode(&$text, $allowimage = 1)
    {
        $patterns       = [];
        $replacements   = [];
        $patterns[]     = "/\[siteurl=(['\"]?)([^\"'<>\[\]]*)\\1](.*)\[\/siteurl\]/sU";
        $replacements[] = '<a href="' . XOOPS_URL . '/\\2" title="">\\3</a>';
        $patterns[]     = "/\[url=(['\"]?)(http[s]?:\/\/[^\"'<>\[\]]*)\\1](.*)\[\/url\]/sU";
        $replacements[] = '<a href="\\2" rel="noopener external" title="">\\3</a>';
        $patterns[]     = "/\[url=(['\"]?)(ftp?:\/\/[^\"'<>\[\]]*)\\1](.*)\[\/url\]/sU";
        $replacements[] = '<a href="\\2" rel="external" title="">\\3</a>';
        $patterns[]     = "/\[url=(['\"]?)([^'\"<>\[\]]*)\\1](.*)\[\/url\]/sU";
        $replacements[] = '<a href="http://\\2" rel="noopener external" title="">\\3</a>';
        $patterns[]     = "/\[color=(['\"]?)(rgb\(\s*(?:\d{1,3}\s*,\s*){2}\d{1,3}\s*\))\\1?](.*)\[\/color\]/sU";
        $replacements[] = '<span style="color: \\2;">\\3</span>';
        // The '#' is added here; one written by an editor is dropped, not doubled.
        $patterns[]     = "/\[color=(['\"]?)#?([a-zA-Z0-9]+)\\1?](.*)\[\/color\]/sU";
        $replacements[] = '<span style="color: #\\2;">\\3</span>';
        $patterns[]     = "/\[size=(['\"]?)([a-zA-Z0-9-]+)\\1?](.*)\[\/size\]/sU";
        $replacements[] = '<span style="font-size: \\2;">\\3</span>';
        $patterns[]     = "/\[font=(['\"]?)([^;<>\*\(\)\"'&\\\\\[\]]*)\\1](.*)\[\/font\]/sU";
        $replacements[] = '<span style="font-family: \\2;">\\3</span>';
        $patterns[]     = "/\[email]([^;<>\*\(\)\"'\[\]]*)\[\/email\]/sU";
        $replacements[] = '<a href="mailto:\\1" title="">\\1</a>';

        $patterns[]     = '/\[b](.*)\[\/b\]/sU';
        $replacements[] = '<strong>\\1</strong>';
        $patterns[]     = '/\[i](.*)\[\/i\]/sU';
        $replacements[] = '<em>\\1</em>';
        $patterns[]     = '/\[u](.*)\[\/u\]/sU';
        $replacements[] = '<span style="text-decoration: underline;">\\1</span>';
        $patterns[]     = '/\[d](.*)\[\/d\]/sU';
        $replacements[] = '<del>\\1</del>';
        $patterns[]     = '/\[center](.*)\[\/center\]/sU';
        $replacements[] = '<div style="text-align: center;">\\1</div>';
        $patterns[]     = '/\[left](.*)\[\/left\]/sU';
        $replacements[] = '<div style="text-align: left;">\\1</div>';
        $patterns[]     = '/\[right](.*)\[\/right\]/sU';
        $replacements[] = '<div style="text-align: right;">\\1</div>';
        // Tags written by SCEditor's toolbar. Paired tags only, so an unclosed
        // [table] or [ol] stays text instead of leaving an open element. List
        // items are [li], decoded by the li extension.
        $patterns[]     = '/\[justify](.*)\[\/justify\]/sU';
        $replacements[] = '<div style="text-align: justify;">\\1</div>';
        $patterns[]     = '/\[(ltr|rtl)](.*)\[\/\\1\]/sU';
        $replacements[] = '<div dir="\\1">\\2</div>';
        $patterns[]     = '/\[sub](.*)\[\/sub\]/sU';
        $replacements[] = '<sub>\\1</sub>';
        $patterns[]     = '/\[sup](.*)\[\/sup\]/sU';
        $replacements[] = '<sup>\\1</sup>';
        $patterns[]     = '/\[s](.*)\[\/s\]/sU';
        $replacements[] = '<s>\\1</s>';
        $patterns[]     = '/\[hr]/';
        $replacements[] = '<hr>';
        $patterns[]     = '/\[ol](.*)\[\/ol\]/sU';
        $replacements[] = '<ol>\\1</ol>';
        $patterns[]     = '/\[table](.*)\[\/table\]/sU';
        $replacements[] = '<table class="table">\\1</table>';
        $patterns[]     = '/\[tr](.*)\[\/tr\]/sU';
        $replacements[] = '<tr>\\1</tr>';
        $patterns[]     = '/\[th](.*)\[\/th\]/sU';
        $replacements[] = '<th>\\1</th>';
        $patterns[]     = '/\[td](.*)\[\/td\]/sU';
        $replacements[] = '<td>\\1</td>';

        $this->text         = $text;
        $this->patterns     = $patterns;
        $this->replacements = $replacements;

        $this->config['allowimage'] = $allowimage;
        $this->executeExtensions();

        $text = preg_replace($this->patterns, $this->replacements, $this->text);
        //-------------------------------------------------------------------------------
        $count = count($this->callbackPatterns);

        for ($i = 0; $i < $count; ++$i) {
            $text = preg_replace_callback($this->callbackPatterns[$i], $this->callbacks[$i], $text);
        }
        //------------------------------------------------------------------------------
        $text = $this->quoteConv($text);

        return $text;
    }

    /**
     * Convert quote tags
     *
     * @param  string $text
     * @return string
     */
    public function quoteConv($text)
    {
        //look for both open and closing tags in the correct order
        $pattern     = '/\[quote](.*)\[\/quote\]/sU';
        $replacement = _QUOTEC . '<div class="xoopsQuote"><blockquote>\\1</blockquote></div>';

        // Each pass converts one nesting level across the whole text. Deeper
        // nesting stays as literal [quote] text, so the work is bounded.
        for ($pass = 0; $pass < self::MAX_QUOTE_DEPTH; ++$pass) {
            $text = preg_replace($pattern, $replacement, $text, -1, $count);
            if (!$count) {
                break;
            }
        }

        return $text;
    }

    /**
     * A quick, non-authoritative scheme denylist.
     *
     * This is a coarse denylist, NOT a complete XSS filter: it neutralises a
     * handful of dangerous URL schemes but does not cover HTML event handlers,
     * CSS expressions, or every obfuscation. It is disabled by default and must
     * not be relied on as the primary XSS control — use XoopsPurifier (HTMLPurifier)
     * for untrusted HTML.
     *
     * @param string $text
     * @return mixed
     */
    public function filterXss($text)
    {
        $patterns       = [];
        $replacements   = [];
        $text           = str_replace("\x00", '', $text);
        $c              = "[\x01-\x1f]*";
        $patterns[]     = "/\bj{$c}a{$c}v{$c}a{$c}s{$c}c{$c}r{$c}i{$c}p{$c}t{$c}[\s]*:/si";
        $replacements[] = 'javascript;';
        $patterns[]     = "/\bv{$c}b{$c}s{$c}c{$c}r{$c}i{$c}p{$c}t{$c}[\s]*:/si";
        $replacements[] = 'vbscript;';
        $patterns[]     = "/\bd{$c}a{$c}t{$c}a{$c}[\s]*:/si";
        $replacements[] = 'data;';
        $patterns[]     = "/\ba{$c}b{$c}o{$c}u{$c}t{$c}[\s]*:/si";
        $replacements[] = 'about;';
        $patterns[]     = "/\bx{$c}s{$c}s{$c}[\s]*:/si";
        $replacements[] = 'xss;';
        $text           = preg_replace($patterns, $replacements, $text);

        return $text;
    }

    /**
     * Convert linebreaks to <br> tags
     *
     * @param  string $text
     * @return string
     */
    public function nl2Br($text)
    {
        return preg_replace('/(\015\012)|(\015)|(\012)/', '<br>', $text);
    }

    /**
     * Add slashes to the text if magic_quotes_gpc is turned off.
     *
     * @param  string $text
     * @return string
     * @deprecated
     */
    public function addSlashes($text)
    {
        global $xoopsDB;
        $GLOBALS['xoopsLogger']->addDeprecated(
            __METHOD__ . ' is deprecated. Use $xoopsDB->escape() or $xoopsDB->quote() instead.'
        );
        return $xoopsDB->escape($text);
    }

    /**
     * Convert special characters to HTML entities
     *
     * $text accepts any scalar, not just string. Callers legitimately pass ints, floats and
     * bools -- ids, counts, years, timestamps, flags -- and the body has always cast to string
     * on the first line, so the value was never used as anything but a string. A bare "string"
     * declaration made that cast unreachable for such callers: strict_types is decided by the
     * CALLING file, so any module with declare(strict_types=1) got an uncaught
     *   TypeError: Argument #1 ($text) must be of type string, int given
     * instead of the intended coercion. That took the xoops.org front page down from
     * wgtimelines/blocks/timelines.php, and this was the only method in this class carrying
     * such a declaration -- every sibling sanitizer is untyped.
     *
     * The union covers exactly what (string) handles predictably: bool casts to '1'/'',
     * null to ''. Arrays and objects are still rejected, which is the check actually worth
     * keeping.
     *
     * @param  string|int|float|bool|null $text string being converted
     * @param  int|null    $quote_style
     * @param  string|null $charset character set used in conversion
     * @param  bool   $double_encode
     * @return string
     * @since  2.7.3 widened from string
     */
    public function htmlSpecialChars(string|int|float|bool|null $text, ?int $quote_style = null, ?string $charset = null, $double_encode = true)
    {
        if ($quote_style === null) {
            $quote_style = ENT_QUOTES;
        }
        $text = (string) $text;
        $text = htmlspecialchars($text, $quote_style, $charset ?: (defined('_CHARSET') ? _CHARSET : 'UTF-8'), $double_encode);

        return preg_replace(['/&amp;/i', '/&nbsp;/i'], ['&', '&amp;nbsp;'], $text);
    }

    /**
     * Reverses {@link htmlSpecialChars()}
     *
     * @param  string $text
     * @return string
     */
    public function undoHtmlSpecialChars($text)
    {
        return preg_replace(['/&gt;/i', '/&lt;/i', '/&quot;/i', '/&#039;/i', '/&amp;nbsp;/i'], ['>', '<', '"', '\'', '&nbsp;'], $text);
    }

    /**
     * Filters textarea form data in DB for display
     *
     * @param  string   $text
     * @param  bool|int $html   allow html?
     * @param  bool|int $smiley allow smileys?
     * @param  bool|int $xcode  allow xoopscode?
     * @param  bool|int $image  allow inline images?
     * @param  bool|int $br     convert linebreaks?
     * @return string
     */
    public function &displayTarea($text, $html = 0, $smiley = 1, $xcode = 1, $image = 1, $br = 1)
    {
        $text = (string) $text;
        $markdown = [];
        if (str_contains($text, '[xoops:markdown=')) {
            require_once __DIR__ . '/xoopsmarkdown.php';
            $source = XoopsMarkdown::source($text);
            if ($source !== null) {
                $text = XoopsMarkdown::render($source, (bool) $image);
                return $text;
            }
            $markdown = XoopsMarkdown::protect($text, (bool) $image);
        }
        $charset = (defined('_CHARSET') ? _CHARSET : 'UTF-8');
        if (function_exists('mb_convert_encoding')) {
            $text = mb_convert_encoding($text, $charset, mb_detect_encoding($text, mb_detect_order(), true));
        }
        if ($html && $br) {
            $testText = strip_tags($text);
            if (mb_strlen($text) != mb_strlen($testText)) {
                $br = 0;
            }
            unset($testText);
        }
        if ($html != 1) {
            // html not allowed
            $text = $this->htmlSpecialChars($text, ENT_COMPAT, $charset);
        }
        if ($xcode != 0 && $html != 1) {
            // Visual editors quote attributes ([size="x-large"]), and storage or
            // htmlSpecialChars() may have encoded those quotes. Only with HTML
            // off: then no raw tag exists, so a restored quote cannot close an
            // HTML attribute (title="[a=&quot; onerror=...&quot;]"). Restore only a
            // quote pair around a plain value inside a tag; never <, > or an
            // encoded quote ('&' stays: URL query strings need it).
            // Every attribute pattern in xoopsCodeDecode() excludes '"'.
            $text = preg_replace_callback('/\[[a-z][^\]\r\n]*\]/i', static function (array $match): string {
                return preg_replace('/=(?:&amp;)?&quot;((?:(?!(?:&amp;)?&quot;)[^"<>])*)(?:&amp;)?&quot;/', '="$1"', $match[0]) ?? $match[0];
            }, $text) ?? $text;
        }
        $text = $this->codePreConv($text, $xcode); // Ryuji_edit(2003-11-18)
        if ($smiley != 0) {
            // process smiley
            $text = $this->smiley($text);
        }
        if ($xcode != 0) {
            // decode xcode
            if ($image != 0) {
                // image allowed
                $text = & $this->xoopsCodeDecode($text);
            } else {
                // image not allowed
                $text = & $this->xoopsCodeDecode($text, 0);
            }
        }
        if ($br != 0) {
            $text = $this->nl2Br($text);
            // Newlines used to format XOOPS [ul]/[li] and [table] source are not
            // content between list items or table cells. Do not turn them into
            // visible empty rows (a <br> inside a table is moved above it).
            // Only after nl2Br(): without it, every <br> here was authored.
            $text = preg_replace([
                '/(<(?:ul|ol)>)\s*<br\s*\/?>(?=<li>)/i',
                '/<br\s*\/?>(?=\s*<\/\s*(?:ul|ol)>)/i',
                '/<\/li>\s*<br\s*\/?>\s*(?=<li>)/i',
                '/(<table class="table">|<\/?tr>|<\/t[hd]>|<hr>)\s*<br\s*\/?>/i',
                '/<br\s*\/?>\s*(?=<\/(?:table|tr)>)/i',
            ], ['$1', '', '</li>', '$1', ''], $text);
        }
        $text = $this->codeConv($text, $xcode);
        $text = $this->trimBlockBreaks($text);
        $text = $this->makeClickable($text);
        if (!empty($this->config['filterxss_on_display'])) {
            $text = $this->filterXss($text);
        }

        if ($markdown !== []) {
            $text = XoopsMarkdown::restore($text, $markdown);
        }

        return $text;
    }

    /**
     * Filters textarea form data submitted for preview
     *
     * @param  string   $text
     * @param  bool|int $html   allow html?
     * @param  bool|int $smiley allow smileys?
     * @param  bool|int $xcode  allow xoopscode?
     * @param  bool|int $image  allow inline images?
     * @param  bool|int $br     convert linebreaks?
     * @return string
     */
    public function &previewTarea($text, $html = 0, $smiley = 1, $xcode = 1, $image = 1, $br = 1)
    {
        if (class_exists('XoopsMarkdown', false)) {
            $text = XoopsMarkdown::previewSource((string) $text);
        }
        $text = & $this->displayTarea($text, $html, $smiley, $xcode, $image, $br);

        return $text;
    }

    /**
     * Replaces banned words in a string with their replacements
     *
     * @param  string $text
     * @return string
     * @throws \RuntimeException when the censor extension cannot be loaded
     */
    public function &censorString(&$text)
    {
        // Nothing to censor. A setting can hold false, and the extension hands it back unchanged, so without
        // this the false would be taken for a missing extension and stop the installation of the module.
        if ($text === false || $text === null || $text === '') {
            return $text;
        }
        $ret = $this->executeExtension('censor', $text);
        if ($ret === false) {
            // MytsCensor::load() never returns false: the extension did not load (damaged install).
            throw new \RuntimeException("Text sanitizer extension 'censor' is not available");
        }

        return $ret;
    }

    /**
     * MyTextSanitizer::codePreConv()
     *
     * @param  mixed $text
     * @param  mixed $xcode
     * @return mixed
     */
    public function codePreConv($text, $xcode = 1)
    {
        if ($xcode != 0) {
            //            $patterns = "/\[code([^\]]*?)\](.*)\[\/code\]/esU";
            //            $replacements = "'[code\\1]'.base64_encode('\\2').'[/code]'";

            $patterns = '/\[code([^\]]*?)\](.*)\[\/code\]/sU';
            $text = preg_replace_callback(
                $patterns,
                fn($matches) => '[code'. $matches[1] . ']' . base64_encode($matches[2]) . '[/code]',
                $text,
            );
        }

        return $text;
    }

    /**
     * @param $match
     *
     * @return string
     */
    public function codeConvCallback($match)
    {
        $source = str_replace('\\\"', '\"', base64_decode($match[2]));
        $code   = $this->executeExtension('syntaxhighlight', $source, $match[1]);
        if ($code === false) {
            // Show the code as literal text. With HTML on $source is raw, so it must never pass through as markup.
            // makeClickable() keeps whitespace inside <pre> and links nothing there.
            $charset = defined('_CHARSET') ? _CHARSET : 'UTF-8';
            $code    = '<pre>' . htmlspecialchars($this->undoHtmlSpecialChars($source), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, $charset, false) . '</pre>';
        }

        return '<div class="xoopsCode">' . $code . '</div>';
    }

    /**
     * Drop the stray <br /> that sits immediately against a block-level [code] / [quote] box.
     *
     * Both boxes end up carrying a trailing `<br />`, by two different routes. `quoteConv()`
     * runs inside {@see self::xoopsCodeDecode()}, BEFORE `nl2Br()`, so the newline the author
     * typed after `[/quote]` is still a newline when the quote is wrapped and only becomes a
     * `<br />` afterwards. `codeConv()` runs AFTER `nl2Br()`, so for a code block that newline
     * is already a `<br />` by the time the wrapping happens. Either way the rendered result
     * is a `<br />` sitting immediately after the closing `</div>`.
     *
     * The div is block-level and supplies its own vertical separation, so that `<br />` renders
     * as an extra empty line — one after a code block, and after a quote as well.
     *
     * Only the TRAILING break is removed, and only one of them. The two sides are not
     * symmetrical: a `<br />` that PRECEDES a block element merely terminates the previous
     * line and shows no gap of its own, so an author's blank line before `[code]` is carried
     * by two breaks and removing one visibly closes the gap. After the block there is no such
     * line to terminate, so the break renders as a whole empty line on top of the div's own
     * spacing. An author who deliberately left a blank line after the block still keeps one.
     *
     * The pattern is anchored at BOTH ends of the generated box. It has to open on the
     * `xoopsCode` / `xoopsQuote` wrapper, because those classes are the only thing that marks
     * the div as ours: matching the closing side alone would also strike a break the author
     * deliberately wrote after their own `<div><code>…</code></div>`, which is reachable
     * whenever HTML is permitted. It closes on the inner tag rather than a bare `</div>` for
     * the same reason from the other side. `pre` is listed alongside `code` because
     * {@see MytsSyntaxhighlight::load()} falls back to a plain `<pre>…</pre>` when its
     * `highlight` option is off, so the box then closes `</pre></div>`.
     *
     * The span between the two anchors stays lazy so that nested quotes still work: the inner
     * `</blockquote></div>` is not followed by a break, so the match keeps growing out to the
     * outer one that is.
     *
     * Anything that is not a string is handed back untouched. `codeConv()` above is documented
     * `@return mixed` and the whole display chain is untyped, so a non-string can reach here;
     * coercing it would turn an array into the literal "Array" rather than leave the value for
     * the next filter to deal with as it always has.
     *
     * @param  mixed $text rendered text
     * @return mixed the text with the break removed, or $text unchanged if it is not a string
     */
    protected function trimBlockBreaks($text)
    {
        if (!is_string($text)) {
            return $text;
        }

        return preg_replace(
            '#(<div class="xoops(?:Code|Quote)">.*?</(?:code|pre|blockquote)>\s*</div>)\s*<br\s*/?>#is',
            '$1',
            $text
        );
    }

    /**
     * MyTextSanitizer::codeConv()
     *
     * @param  mixed $text
     * @param  mixed $xcode
     * @return mixed
     */
    public function codeConv($text, $xcode = 1)
    {
        if (empty($xcode)) {
            return $text;
        }
        $patterns = '/\[code([^\]]*?)\](.*)\[\/code\]/sU';
        $text1    = preg_replace_callback($patterns, [$this, 'codeConvCallback'], $text);

        return $text1;
    }

    /**
     * MyTextSanitizer::executeExtensions()
     *
     * @return bool
     */
    public function executeExtensions()
    {
        $extensions = array_filter($this->config['extensions'] ?? []);
        if (empty($extensions)) {
            return true;
        }
        foreach (array_keys($extensions) as $extension) {
            $this->executeExtension($extension);
        }
        return null;
    }

    /**
     * MyTextSanitizer::loadExtension()
     *
     * @param  mixed $name
     * @return MyTextSanitizerExtension|false
     */
    public function loadExtension($name)
    {
        if (file_exists($file = $this->path_basic . '/' . $name . '/' . $name . '.php')) {
            include_once $file;
        } elseif (file_exists($file = $this->path_plugin . '/' . $name . '/' . $name . '.php')) {
            include_once $file;
        } else {
            return false;
        }
        $class = 'Myts' . ucfirst($name);
        if (!class_exists($class)) {
            trigger_error("Extension '{$name}' does not exist", E_USER_WARNING);

            return false;
        }
        return new $class($this);
    }

    /**
     * MyTextSanitizer::executeExtension()
     *
     * @param  mixed $name
     * @return mixed the extension's load() result, or false (with an E_USER_WARNING) when it cannot be loaded
     */
    public function executeExtension($name)
    {
        $extension = $this->loadExtension($name);
        // A site upgraded from 2.5.x can still enable an extension that is gone (flash, removed in 2.7.0).
        // is_callable() is false for both a false return and an object without load().
        if (!is_callable([$extension, 'load'])) {
            trigger_error("Text sanitizer extension '{$name}' is not available", E_USER_WARNING);

            return false;
        }
        $args      = array_slice(func_get_args(), 1);
        array_unshift($args, $this);

        return call_user_func_array([$extension, 'load'], $args);
    }

    /**
     * Filter out possible malicious text
     * kses project at SF could be a good solution to check
     *
     * @param  string $text  text to filter
     * @param  bool   $force force filtering
     * @return string filtered text
     * @throws \RuntimeException when the textfilter extension cannot be loaded
     */
    public function textFilter($text, $force = false)
    {
        $ret = $this->executeExtension('textfilter', $text, $force);
        if ($ret === false) {
            // MytsTextfilter::load() never returns false: the extension did not load (damaged install).
            throw new \RuntimeException("Text sanitizer extension 'textfilter' is not available");
        }

        return $ret;
    }

    // #################### Deprecated Methods ######################

    /**
     * if magic_quotes_gpc is on, strip back slashes
     *
     * @param  string $text
     * @return string
     * @deprecated as of XOOPS 2.5.11 and will be removed in next XOOPS version
     *
     * This remains here until we officially drop support for PHP 5.3 in next release
     */
    public function stripSlashesGPC($text)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated');

        return $text;
    }

    /**
     * MyTextSanitizer::codeSanitizer()
     *
     * @param  mixed $str
     * @param  mixed $image
     * @return mixed|string
     * @deprecated will be removed in next XOOPS version
     */
    public function codeSanitizer($str, $image = 1)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated');
        $str = $this->htmlSpecialChars(str_replace('\"', '"', base64_decode($str)));
        $str = & $this->xoopsCodeDecode($str, $image);

        return $str;
    }

    /**
     * MyTextSanitizer::sanitizeForDisplay()
     *
     * @param  mixed   $text
     * @param  integer $allowhtml
     * @param  integer $smiley
     * @param  mixed   $bbcode
     * @return mixed|string
     * @deprecated will be removed in next XOOPS version
     */
    public function sanitizeForDisplay($text, $allowhtml = 0, $smiley = 1, $bbcode = 1)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated');
        if ($allowhtml == 0) {
            $text = $this->htmlSpecialChars($text);
        } else {
            // $config =& $GLOBALS['xoopsConfig'];
            // $allowed = $config['allowed_html'];
            // $text = strip_tags($text, $allowed);
            $text = $this->makeClickable($text);
        }
        if ($smiley == 1) {
            $text = $this->smiley($text);
        }
        if ($bbcode == 1) {
            $text = & $this->xoopsCodeDecode($text);
        }
        $text = $this->nl2Br($text);

        return $text;
    }

    /**
     * MyTextSanitizer::sanitizeForPreview()
     *
     * @param  mixed   $text
     * @param  integer $allowhtml
     * @param  integer $smiley
     * @param  mixed   $bbcode
     * @return mixed|string
     * @deprecated will be removed in next XOOPS version
     */
    public function sanitizeForPreview($text, $allowhtml = 0, $smiley = 1, $bbcode = 1)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated');
        if ($allowhtml == 0) {
            $text = $this->htmlSpecialChars($text);
        } else {
            // $config =& $GLOBALS['xoopsConfig'];
            // $allowed = $config['allowed_html'];
            // $text = strip_tags($text, $allowed);
            $text = $this->makeClickable($text);
        }
        if ($smiley == 1) {
            $text = $this->smiley($text);
        }
        if ($bbcode == 1) {
            $text = & $this->xoopsCodeDecode($text);
        }
        $text = $this->nl2Br($text);

        return $text;
    }

    /**
     * MyTextSanitizer::makeTboxData4Save()
     *
     * @param  mixed $text
     * @return string
     * @deprecated will be removed in next XOOPS version
     */
    public function makeTboxData4Save($text)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated');

        // $text = $this->undoHtmlSpecialChars($text);
        return $this->addSlashes($text);
    }

    /**
     * MyTextSanitizer::makeTboxData4Show()
     *
     * @param  mixed $text
     * @param  mixed $smiley
     * @return mixed|string
     * @deprecated will be removed in next XOOPS version
     */
    public function makeTboxData4Show($text, $smiley = 0)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated');
        $text = $this->htmlSpecialChars($text);

        return $text;
    }

    /**
     * MyTextSanitizer::makeTboxData4Edit()
     *
     * @param  mixed $text
     * @return string
     * @deprecated will be removed in next XOOPS version
     */
    public function makeTboxData4Edit($text)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated');

        return $this->htmlSpecialChars($text);
    }

    /**
     * MyTextSanitizer::makeTboxData4Preview()
     *
     * @param  mixed $text
     * @param  mixed $smiley
     * @return mixed|string
     * @deprecated will be removed in next XOOPS version
     */
    public function makeTboxData4Preview($text, $smiley = 0)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated');
        $text = $this->htmlSpecialChars($text);

        return $text;
    }

    /**
     * MyTextSanitizer::makeTboxData4PreviewInForm()
     *
     * @param  mixed $text
     * @return string
     * @deprecated will be removed in next XOOPS version
     */
    public function makeTboxData4PreviewInForm($text)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated');

        return $this->htmlSpecialChars($text);
    }

    /**
     * MyTextSanitizer::makeTareaData4Save()
     *
     * @param  mixed $text
     * @return string
     * @deprecated will be removed in next XOOPS version
     */
    public function makeTareaData4Save($text)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated');

        return $this->addSlashes($text);
    }

    /**
     * MyTextSanitizer::makeTareaData4Show()
     *
     * @param  mixed   $text
     * @param  integer $html
     * @param  integer $smiley
     * @param  mixed   $xcode
     * @return mixed|string
     * @deprecated will be removed in next XOOPS version
     */
    public function &makeTareaData4Show($text, $html = 1, $smiley = 1, $xcode = 1)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated');
        $text = & $this->displayTarea($text, $html, $smiley, $xcode);

        return $text;
    }

    /**
     * MyTextSanitizer::makeTareaData4Edit()
     *
     * @param  mixed $text
     * @return string
     * @deprecated will be removed in next XOOPS version
     */
    public function makeTareaData4Edit($text)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated');

        return $this->htmlSpecialChars($text);
    }

    /**
     * MyTextSanitizer::makeTareaData4Preview()
     *
     * @param  mixed   $text
     * @param  integer $html
     * @param  integer $smiley
     * @param  mixed   $xcode
     * @return mixed|string
     * @deprecated will be removed in next XOOPS version
     */
    public function &makeTareaData4Preview($text, $html = 1, $smiley = 1, $xcode = 1)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated');
        $text = & $this->previewTarea($text, $html, $smiley, $xcode);

        return $text;
    }

    /**
     * MyTextSanitizer::makeTareaData4PreviewInForm()
     *
     * @param  mixed $text
     * @return string
     * @deprecated will be removed in next XOOPS version
     */
    public function makeTareaData4PreviewInForm($text)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated');

        return $this->htmlSpecialChars($text);
    }

    /**
     * MyTextSanitizer::makeTareaData4InsideQuotes()
     *
     * @param  mixed $text
     * @return string
     * @deprecated will be removed in next XOOPS version
     */
    public function makeTareaData4InsideQuotes($text)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated');

        return $this->htmlSpecialChars($text);
    }

    /**
     * MyTextSanitizer::oopsStripSlashesGPC()
     *
     * @param  mixed $text
     * @return string
     * @deprecated will be removed in next XOOPS version
     */
    public function oopsStripSlashesGPC($text)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated');

        return $text;
    }

    /**
     * MyTextSanitizer::oopsStripSlashesRT()
     *
     * @param  mixed $text
     * @return mixed|string
     * @deprecated will be removed in next XOOPS version
     */
    public function oopsStripSlashesRT($text)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated');

        return $text;
    }

    /**
     * MyTextSanitizer::oopsAddSlashes()
     *
     * @param  mixed $text
     * @return string
     * @deprecated will be removed in next XOOPS version
     */
    public function oopsAddSlashes($text)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated');

        return $this->addSlashes($text);
    }

    /**
     * MyTextSanitizer::oopsHtmlSpecialChars()
     *
     * @param  mixed $text
     * @return string
     * @deprecated will be removed in next XOOPS version
     */
    public function oopsHtmlSpecialChars($text)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated');

        return $this->htmlSpecialChars($text);
    }

    /**
     * MyTextSanitizer::oopsNl2Br()
     *
     * @param  mixed $text
     * @return string
     * @deprecated will be removed in next XOOPS version
     */
    public function oopsNl2Br($text)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . ' is deprecated');

        return $this->nl2Br($text);
    }
}
