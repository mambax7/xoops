<?php

/**
 * Class Protector
 */
class Protector
{
    public $mydirname;

    public $_conn;
    public $_conf            = [];
    public $_conf_serialized = '';

    public $_bad_globals = [];

    public $message                = '';
    public $warning                = false;
    public $error                  = false;
    public $_doubtful_requests     = [];
    public $_bigumbrella_doubtfuls = [];

    public $_dblayertrap_doubtfuls        = [];
    public $_dblayertrap_doubtful_needles = [
        'information_schema',
        'select',
        "'",
        '"',
    ];

    public $_logged = false;

    public $_done_badext   = false;
    public $_done_intval   = false;
    public $_done_dotdot   = false;
    public $_done_nullbyte = false;
    public $_done_contami  = false;
    public $_done_isocom   = false;
    public $_done_union    = false;
    public $_done_dos      = false;

    public $_safe_badext  = true;
    public $_safe_contami = true;
    public $_safe_isocom  = true;
    public $_safe_union   = true;

    public $_spamcount_uri = 0;

    public $_should_be_banned_time0 = false;
    public $_should_be_banned       = false;

    public $_dos_stage;

    public $ip_matched_info;

    public $last_error_type = 'UNKNOWN';

    /**
     * Constructor
     */
    protected function __construct()
    {
        $this->mydirname = 'protector';

        // Preferences from configs/cache
        $confcache = $this->get_filepath4confighcache();
        $this->_conf_serialized = is_file($confcache) ? (string)file_get_contents($confcache) : '';
        $this->_conf            = @unserialize($this->_conf_serialized, ['allowed_classes' => false]);
        if (empty($this->_conf)) {
            $this->_conf = [];
        }

        if (!empty($this->_conf['global_disabled'])) {
            return;
        }

        // die if PHP_SELF XSS found (disabled in 2.53)
        //    if ( preg_match( '/[<>\'";\n ]/' , @$_SERVER['PHP_SELF'] ) ) {
        //        $this->message .= "Invalid PHP_SELF '{$_SERVER['PHP_SELF']}' found.\n" ;
        //        $this->output_log( 'PHP_SELF XSS' ) ;
        //        die( 'invalid PHP_SELF' ) ;
        //    }

        // sanitize against PHP_SELF/PATH_INFO XSS (disabled in 3.33)
        //    $_SERVER['PHP_SELF'] = strtr( @$_SERVER['PHP_SELF'] , array( '<' => '%3C' , '>' => '%3E' , "'" => '%27' , '"' => '%22' ) ) ;
        //    if( ! empty( $_SERVER['PATH_INFO'] ) ) $_SERVER['PATH_INFO'] = strtr( @$_SERVER['PATH_INFO'] , array( '<' => '%3C' , '>' => '%3E' , "'" => '%27' , '"' => '%22' ) ) ;

        $this->_bad_globals = [
            'GLOBALS',
            '_SESSION',
            'HTTP_SESSION_VARS',
            '_GET',
            'HTTP_GET_VARS',
            '_POST',
            'HTTP_POST_VARS',
            '_COOKIE',
            'HTTP_COOKIE_VARS',
            '_SERVER',
            'HTTP_SERVER_VARS',
            '_REQUEST',
            '_ENV',
            '_FILES',
            'xoopsDB',
            'xoopsUser',
            'xoopsUserId',
            'xoopsUserGroups',
            'xoopsUserIsAdmin',
            'xoopsConfig',
            'xoopsOption',
            'xoopsModule',
            'xoopsModuleConfig',
        ];

        $this->_initial_recursive($_GET, 'G');
        $this->_initial_recursive($_POST, 'P');
        $this->_initial_recursive($_COOKIE, 'C');
    }

    /**
     * @param $val
     * @param $key
     */
    protected function _initial_recursive($val, $key)
    {
        if (is_array($val)) {
            foreach ($val as $subkey => $subval) {
                // check bad globals
                if (in_array($subkey, $this->_bad_globals, true)) {
                    $this->message .= "Attempt to inject '$subkey' was found.\n";
                    $this->_safe_contami   = false;
                    $this->last_error_type = 'CONTAMI';
                }
                $this->_initial_recursive($subval, $key . '_' . base64_encode($subkey));
            }
        } else {
            // check nullbyte attack
            if (isset($this->_conf['san_nullbyte']) && $this->_conf['san_nullbyte'] && false !== strpos($val, chr(0))) {
                $val = str_replace(chr(0), ' ', $val);
                $this->replace_doubtful($key, $val);
                $this->message .= "Injecting Null-byte '$val' found.\n";
                $this->output_log('NullByte', 0, false, 32);
                // $this->purge() ;
            }

            // register as doubtful requests against SQL Injections
            // Fix 1.1: pin the PCRE delimiter to '#' for clarity. The legacy '?' form
            // parsed correctly (PHP accepts '?' as a delimiter) but was visually
            // ambiguous because '?' also serves as the zero-or-one quantifier. No
            // detection-semantic change — the character class and match behaviour
            // are identical to the previous form.
            if (preg_match('#[\s\'"`/]#', $val)) {
                $this->_doubtful_requests[(string)$key] = $val;
            }
        }
    }

    /**
     * @return Protector
     */
    public static function getInstance()
    {
        static $instance;
        if (!isset($instance)) {
            $instance = new Protector();
        }

        return $instance;
    }

    /**
     * @return bool
     */
    public function updateConfFromDb()
    {
        $constpref = '_MI_' . strtoupper($this->mydirname);

        if (empty($this->_conn)) {
            return false;
        }

        $result = @mysqli_query($this->_conn, 'SELECT conf_name,conf_value FROM ' . XOOPS_DB_PREFIX . "_config WHERE conf_title like '" . $constpref . "%'");
        if (!$result || mysqli_num_rows($result) < 5) {
            return false;
        }
        $db_conf = [];
        while ([$key, $val] = mysqli_fetch_row($result)) {
            $db_conf[$key] = $val;
        }
        $db_conf_serialized = serialize($db_conf);

        // update config cache
        if ($db_conf_serialized != $this->_conf_serialized) {
            $fp = fopen($this->get_filepath4confighcache(), 'w');
            fwrite($fp, $db_conf_serialized);
            fclose($fp);
            $this->_conf = $db_conf;
        }

        return true;
    }

    /**
     * @param $conn
     */
    public function setConn($conn)
    {
        $this->_conn = $conn;
    }

    /**
     * @return array
     */
    public function getConf()
    {
        return $this->_conf;
    }

    /**
     * @param bool $redirect_to_top
     */
    public function purge($redirect_to_top = false)
    {
        $this->purgeNoExit();

        if ($redirect_to_top) {
            header('Location: ' . XOOPS_URL . '/');
            exit;
        } else {
            $ret = $this->call_filter('prepurge_exit');
            if (false == $ret) {
                die('Protector detects attacking actions');
            }
        }
    }

    public function purgeSession()
    {
        // clear all session values
        if (isset($_SESSION)) {
            foreach ($_SESSION as $key => $val) {
                $_SESSION[$key] = '';
                if (isset($GLOBALS[$key])) {
                    $GLOBALS[$key] = '';
                }
            }
        }
    }

    public function purgeCookies()
    {
        if (!headers_sent()) {
            // Fix 1.2: defined() requires the constant name as a string literal.
            // Without quotes PHP 8 throws a Fatal Error when XOOPS_COOKIE_DOMAIN is absent;
            // when it is defined, PHP evaluates it first and passes its value to defined(),
            // so defined() checks the wrong constant name and will typically return false.
            $domain =  defined('XOOPS_COOKIE_DOMAIN') ? XOOPS_COOKIE_DOMAIN : '';
            $past = time() - 3600;
            foreach ($_COOKIE as $key => $value) {
                setcookie($key, '', $past, '', $domain);
                setcookie($key, '', $past, '/', $domain);
            }
        }
    }

    public function purgeNoExit()
    {
        $this->purgeSession();
        $this->purgeCookies();
    }

    public function deactivateCurrentUser()
    {
        /** @var XoopsUser $xoopsUser */
        global $xoopsUser;

        if (is_object($xoopsUser)) {
            /** @var XoopsMemberHandler $memberHandler */
            $memberHandler = xoops_getHandler('member');
            $xoopsUser->setVar('level', 0);
            try {
                $actkey = bin2hex(random_bytes(4));
            } catch (\Throwable $e) {
                trigger_error('CSPRNG unavailable for activation key generation', E_USER_WARNING);
                $actkey = ''; // empty key blocks activation (activate.php rejects empty actkey)
            }
            $xoopsUser->setVar('actkey', $actkey);
            // Through the member handler, which also forgets the account's remembered devices.
            $memberHandler->insertUser($xoopsUser);
        }
        $this->purgeNoExit();
    }

    /**
     * @param string $type
     * @param int    $uid
     * @param bool   $unique_check
     * @param int    $level
     *
     * @return bool
     */
    public function output_log($type = 'UNKNOWN', $uid = 0, $unique_check = false, $level = 1)
    {
        if ($this->_logged) {
            return true;
        }

        if (!($this->_conf['log_level'] & $level)) {
            return true;
        }

        if (empty($this->_conn)) {
            mysqli_report(MYSQLI_REPORT_OFF);
            $this->_conn = new mysqli(XOOPS_DB_HOST, XOOPS_DB_USER, XOOPS_DB_PASS);
            if (0 !== $this->_conn->connect_errno) {
                die('db connection failed.');
            }
            if (!mysqli_select_db($this->_conn, XOOPS_DB_NAME)) {
                die('db selection failed.');
            }
        }

        $ip    = \Xmf\IPAddress::fromRequest()->asReadable();
        $agent = $_SERVER['HTTP_USER_AGENT'] ?? '';


        if ($unique_check) {
            $result = mysqli_query($this->_conn, 'SELECT ip,type FROM ' . XOOPS_DB_PREFIX . '_' . $this->mydirname . '_log ORDER BY timestamp DESC LIMIT 1');
            [$last_ip, $last_type] = mysqli_fetch_row($result);
            if ($last_ip == $ip && $last_type == $type) {
                $this->_logged = true;

                return true;
            }
        }

        mysqli_query(
            $this->_conn,
            'INSERT INTO ' . XOOPS_DB_PREFIX . '_' . $this->mydirname . "_log SET ip='"
            . mysqli_real_escape_string($this->_conn, $ip) . "',agent='"
            . mysqli_real_escape_string($this->_conn, $agent) . "',type='"
            . mysqli_real_escape_string($this->_conn, $type) . "',description='"
            . mysqli_real_escape_string($this->_conn, $this->message) . "',uid='"
            . (int) $uid . "',timestamp=NOW()",
        );
        $this->_logged = true;

        return true;
    }

    /**
     * @param $expire
     *
     * @return bool
     */
    public function write_file_bwlimit($expire)
    {
        $expire = min((int) $expire, time() + 300);

        return static::writeFileAtomic(static::get_filepath4bwlimit(), $expire . "\n");
    }

    /**
     * Read a file under a shared lock.
     *
     * Pairs with writeFileInPlace(): that fallback truncates and rewrites under
     * an exclusive lock, so a reader holding a shared lock never sees the
     * emptied or half-written file in between.
     *
     * @param string $path file to read
     * @return string|null its content, null when it cannot be opened, locked or read
     */
    private static function readFileLocked(string $path): ?string
    {
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }
        $fp = fopen($path, 'r');
        if (false === $fp) {
            return null;
        }
        // Without the lock (a filesystem that has none) the file is still read:
        // a list taken as empty would lift every ban.
        $locked  = flock($fp, LOCK_SH);
        $content = stream_get_contents($fp);
        if ($locked) {
            flock($fp, LOCK_UN);
        }
        fclose($fp);

        return false === $content ? null : $content;
    }

    /**
     * Replace a file's contents in place under an exclusive lock.
     *
     * The fallback for a directory that refuses new files, such as a document
     * root PHP may not write to that holds a writable .htaccess: the ban still
     * applies, a reader of the ban list takes a shared lock (readFileLocked()),
     * and a write that fails after truncation can leave the file empty or
     * partial instead of keeping the old content. Every step is checked; the
     * caller holds the error handler.
     *
     * @param string $path    existing, writable file
     * @param string $content new contents
     * @return bool true when the whole content was written
     */
    private static function writeFileInPlace(string $path, string $content): bool
    {
        $fp = fopen($path, 'c');
        if (false === $fp) {
            return false;
        }
        $locked   = flock($fp, LOCK_EX);
        $complete = $locked
            && ftruncate($fp, 0)
            && strlen($content) === fwrite($fp, $content)
            && fflush($fp);
        if ($locked) {
            flock($fp, LOCK_UN);
        }

        return fclose($fp) && $complete;
    }

    /**
     * Replace a file's contents atomically.
     *
     * The new content is written in full to a temporary file next to the
     * target (same directory, so the rename cannot cross filesystems),
     * flushed, given the target's current permissions, and then renamed over
     * the target. Readers do not lock, so this is what keeps them from ever
     * seeing an emptied or half-written ban list, bandwidth file or
     * .htaccess: they see the old file or the new one. A failed write leaves
     * the old content in place and removes the temporary file, and an existing
     * file this process cannot write, or a symlink, is left alone. A scoped error
     * handler keeps PHP's warnings, which name the full server path, out of
     * the page.
     *
     * @param string $path    file to write
     * @param string $content new contents
     * @return bool true when the target now holds the whole new content
     */
    protected static function writeFileAtomic(string $path, string $content, bool $inPlaceFallback = true): bool
    {
        $tmp = '';
        set_error_handler(static fn (): bool => true);
        try {
            // An existing file PHP cannot write (another owner's .htaccess, say)
            // is refused, as fopen('w') refused it: a rename would replace it
            // although its content could not be read and carried over. A
            // symlink is refused too: the rename would replace the link, and
            // following it would write wherever a planted link points.
            if (is_link($path) || is_dir($path) || (is_file($path) && !is_writable($path))) {
                return false;
            }
            $tmp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
            // Created private: another local user who opened a umask-wide
            // temporary file would keep reading it after any later chmod().
            $umask = umask(0077);
            try {
                $fp = fopen($tmp, 'x');
            } finally {
                umask($umask);
            }
            if (false === $fp) {
                $tmp = '';

                // Only a directory that refuses new files justifies the in-place
                // fallback (the ban must still apply). A full disk or quota also
                // fails this open, and there the old content must stay.
                return $inPlaceFallback
                    && !is_writable(dirname($path))
                    && is_file($path)
                    && self::writeFileInPlace($path, $content);
            }
            $complete = strlen($content) === fwrite($fp, $content) && fflush($fp);
            $complete = fclose($fp) && $complete;
            if ($complete) {
                // The target's mode, or the mode a new file would get anyway.
                $mode     = is_file($path) ? fileperms($path) : 0666 & ~$umask;
                $complete = false !== $mode && chmod($tmp, $mode & 0777);
            }
            if ($complete && static::moveIntoPlace($tmp, $path)) {
                $tmp = '';

                return true;
            }

            return false;
        } catch (\Throwable $e) {
            return false;
        } finally {
            if ('' !== $tmp && is_file($tmp)) {
                unlink($tmp);
            }
            restore_error_handler();
        }
    }

    /**
     * Rename the complete temporary file over the target.
     *
     * The one step of writeFileAtomic() a test can make fail.
     *
     * @param string $tmp  complete temporary file
     * @param string $path target
     * @return bool
     */
    protected static function moveIntoPlace(string $tmp, string $path): bool
    {
        return rename($tmp, $path);
    }

    /**
     * @return mixed
     */
    public function get_bwlimit()
    {
        [$expire] = @file(Protector::get_filepath4bwlimit());
        $expire = min((int) $expire, time() + 300);

        return $expire;
    }

    /**
     * @return string
     */
    public static function get_filepath4bwlimit()
    {
        return XOOPS_VAR_PATH . '/protector/bwlimit' . substr(md5(XOOPS_ROOT_PATH . XOOPS_DB_USER . XOOPS_DB_PREFIX), 0, 6);
    }

    /**
     * @param $bad_ips
     *
     * @return bool
     */
    public function write_file_badips($bad_ips)
    {
        asort($bad_ips);

        return static::writeFileAtomic(static::get_filepath4badips(), serialize($bad_ips) . "\n");
    }

    /**
     * @return list<string>|null Empty disables the restriction. Null rejects the whole submission.
     */
    public function group1IpsForUpdate(?string $text): ?array
    {
        if (null === $text) {
            return null;
        }
        $ips = [];
        foreach (preg_split('/\r\n?|\n/', $text) as $line) {
            $ip = strtolower(trim($line, " \t"));
            if ('' === $ip) {
                continue;
            }
            if (false !== filter_var($ip, FILTER_VALIDATE_IP)) {
                $ip = (new \Xmf\IPAddress($ip))->asReadable();
            } elseif (str_ends_with($ip, '.') && substr_count($ip, '.') <= 3) {
                $padded = $ip . '0' . str_repeat('.0', 3 - substr_count($ip, '.'));
                if (false === filter_var($padded, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    return null;
                }
            } elseif (!preg_match('/\A(?:[a-f0-9]{1,4}:){1,7}\z/', $ip)
                && !(str_ends_with($ip, ':') && filter_var($ip . '1', FILTER_VALIDATE_IP, FILTER_FLAG_IPV6))
            ) {
                return null;
            }
            $ips[] = $ip;
        }

        // Use the same request address and prefix semantics as the Group 1 postcheck.
        return ([] === $ips || $this->ip_match(array_flip($ips))) ? $ips : null;
    }

    /**
     * Replace the administrator IP allowlist (group1 IPs) atomically.
     *
     * Readers take no lock, so the file is never truncated in place (an empty
     * allowlist would lift the restriction); the existing file's mode is kept.
     * No in-place fallback: in a directory that refuses new files the write
     * fails and the old list stays, rather than truncating the live file.
     *
     * @param string[] $ips
     *
     * @return bool
     */
    public function write_file_group1ips(array $ips): bool
    {
        return static::writeFileAtomic(static::get_filepath4group1ips(), serialize(array_unique($ips)) . "\n", false);
    }

    /**
     * @param int  $jailed_time
     * @param string|false|null $ip
     *
     * @return bool
     */
    public function register_bad_ips($jailed_time = 0, $ip = null)
    {
        if (empty($ip)) {
            $ip = \Xmf\IPAddress::fromRequest()->asReadable();
        }
        if (empty($ip)) {
            return false;
        }

        $bad_ips      = $this->get_bad_ips(true);
        $bad_ips[$ip] = $jailed_time ?: 0x7fffffff;

        return $this->write_file_badips($bad_ips);
    }

    /**
     * @param bool $with_jailed_time
     *
     * @return array|mixed
     */
    public function get_bad_ips($with_jailed_time = false)
    {
        $bad_ips_serialized = null;
        $filepath = Protector::get_filepath4badips();
        if (file_exists($filepath)) {
            // Shared lock: the in-place fallback writer truncates under LOCK_EX.
            $content = self::readFileLocked($filepath);
            if (null !== $content && '' !== $content) {
                $bad_ips_serialized = strtok($content, "\n");
            }
        }
        // trim() required: write_file_badips() appends "\n" after the serialized payload
        $bad_ips = empty($bad_ips_serialized) ? [] : unserialize(trim($bad_ips_serialized), ['allowed_classes' => false]);
        if (!is_array($bad_ips) || isset($bad_ips[0])) {
            $bad_ips = [];
        }

        // expire jailed_time
        $pos = 0;
        foreach ($bad_ips as $bad_ip => $jailed_time) {
            if ($jailed_time >= time()) {
                break;
            }
            ++$pos;
        }
        $bad_ips = array_slice($bad_ips, $pos);

        if ($with_jailed_time) {
            return $bad_ips;
        } else {
            return array_keys($bad_ips);
        }
    }

    /**
     * @return string
     */
    public static function get_filepath4badips()
    {
        return XOOPS_VAR_PATH . '/protector/badips' . substr(md5(XOOPS_ROOT_PATH . XOOPS_DB_USER . XOOPS_DB_PREFIX), 0, 6);
    }

    /**
     * @param bool $with_info
     *
     * @return array|mixed
     */
    public function get_group1_ips($with_info = false)
    {
        //        list($group1_ips_serialized) = @file(Protector::get_filepath4group1ips());
        $group1_ips = [];
        // Check if the file exists before attempting to read it
        $filepath = Protector::get_filepath4group1ips();
        if (file_exists($filepath)) {
            $filepath4group1ips = file($filepath);
            if (false === $filepath4group1ips) {
                // Handle the error condition when file reading fails
            } else {
                // Proceed with your logic here
                if (is_array($filepath4group1ips) && isset($filepath4group1ips[0])) {
                    [$group1_ips_serialized] = $filepath4group1ips;
                }

                $group1_ips = empty($group1_ips_serialized) ? [] : @unserialize(trim($group1_ips_serialized), ['allowed_classes' => false]);
                if (!is_array($group1_ips)) {
                    $group1_ips = [];
                }

                if ($with_info) {
                    $group1_ips = array_flip($group1_ips);
                }
            }
        } else {
            // File does not exist; handle this condition
        }

        return $group1_ips;
    }

    /**
     * @return string
     */
    public static function get_filepath4group1ips()
    {
        return XOOPS_VAR_PATH . '/protector/group1ips' . substr(md5(XOOPS_ROOT_PATH . XOOPS_DB_USER . XOOPS_DB_PREFIX), 0, 6);
    }

    /**
     * @return string
     */
    public function get_filepath4confighcache()
    {
        return XOOPS_VAR_PATH . '/protector/configcache' . substr(md5(XOOPS_ROOT_PATH . XOOPS_DB_USER . XOOPS_DB_PREFIX), 0, 6);
    }

    /**
     * @param $ips
     *
     * @return bool
     */
    public function ip_match($ips)
    {
        $requestIp = \Xmf\IPAddress::fromRequest()->asReadable();
        if (false === $requestIp) { // nothing to match
            $this->ip_matched_info = null;
            return false;
        }
        foreach ($ips as $ip => $info) {
            if ($ip) {
                switch (strtolower(substr($ip, -1))) {
                    case '.':
                    case ':':
                        // forward match
                        if (substr($requestIp, 0, strlen($ip)) == $ip) {
                            $this->ip_matched_info = $info;
                            return true;
                        }
                        break;
                    case '0':
                    case '1':
                    case '2':
                    case '3':
                    case '4':
                    case '5':
                    case '6':
                    case '7':
                    case '8':
                    case '9':
                    case 'a':
                    case 'b':
                    case 'c':
                    case 'd':
                    case 'e':
                    case 'f':
                        // full match
                        if ($requestIp == $ip) {
                            $this->ip_matched_info = $info;
                            return true;
                        }
                        break;
                    default:
                        // perl regex
                        if (@preg_match($ip, $requestIp)) {
                            $this->ip_matched_info = $info;
                            return true;
                        }
                        break;
                }
            }
        }
        $this->ip_matched_info = null;
        return false;
    }

    /**
     * Does the request address match a configured reliable IP?
     *
     * A literal address matches only itself and "address/bits" matches its
     * subnet; any other entry is the legacy regular expression form. The
     * shipped default 127.0.0.1 is a literal, so an IPv6 address whose text
     * happens to fit that pattern no longer counts as reliable.
     *
     * @param array<int|string, mixed> $reliableIps configured entries
     * @param string                   $remoteAddr  request address
     *
     * @return bool
     */
    public function reliableIpMatches(array $reliableIps, string $remoteAddr): bool
    {
        $request = new \Xmf\IPAddress($remoteAddr);
        if (false === $request->ipVersion()) {
            return false;
        }
        foreach ($reliableIps as $entry) {
            $entry = trim((string) $entry);
            if ('' === $entry) {
                continue;
            }
            // The default shipped before 2.7.4 is a regex whose dots match any
            // character; a stored copy is read as the escaped pattern it meant.
            if ('^192.168.' === $entry) {
                $entry = '^192\.168\.';
            }
            if (false !== filter_var($entry, FILTER_VALIDATE_IP)) {
                if ((new \Xmf\IPAddress($entry))->asReadable() === $request->asReadable()) {
                    return true;
                }
                continue;
            }
            if (preg_match('/\A([0-9A-Fa-f.:]+)\/([0-9]{1,3})\z/', $entry, $cidr)
                && false !== filter_var($cidr[1], FILTER_VALIDATE_IP)
            ) {
                $bits = 4 === (new \Xmf\IPAddress($cidr[1]))->ipVersion() ? 32 : 128;
                if ((int) $cidr[2] <= $bits && $request->sameSubnet($cidr[1], (int) $cidr[2], (int) $cidr[2])) {
                    return true;
                }
                continue;
            }
            // Legacy regex entry, compiled exactly as before (so no stored entry
            // changes meaning): a pattern that fails to compile, or one that hits
            // the PCRE backtrack limit, is no match (the list fails closed), and
            // its warning (which names the pattern) stays off the page.
            set_error_handler(static fn (): bool => true);
            try {
                $hit = preg_match('/' . $entry . '/', $remoteAddr);
            } finally {
                restore_error_handler();
            }
            if (1 === $hit) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string|false|null $ip
     *
     * @return bool
     */
    public function deny_by_htaccess($ip = null)
    {
        if (empty($ip)) {
            $ip = \Xmf\IPAddress::fromRequest()->asReadable();
        }
        if (empty($ip)) {
            return false;
        }
        if (!function_exists('file_get_contents')) {
            return false;
        }

        $target_htaccess = XOOPS_ROOT_PATH . '/.htaccess';
        $backup_htaccess = XOOPS_ROOT_PATH . '/uploads/.htaccess.bak';

        $ht_body = file_get_contents($target_htaccess);

        // make backup as uploads/.htaccess.bak automatically (best effort: a
        // missing backup must not block the ban itself)
        if ($ht_body && !file_exists($backup_htaccess)) {
            static::writeFileAtomic($backup_htaccess, $ht_body);
        }

        // if .htaccess is broken, restore from backup
        if (!$ht_body && file_exists($backup_htaccess)) {
            $ht_body = file_get_contents($backup_htaccess);
        }

        // new .htaccess
        if (false === $ht_body) {
            $ht_body = '';
        }

        if (preg_match("/^(.*)#PROTECTOR#\s+(DENY FROM .*)\n#PROTECTOR#\n(.*)$/si", $ht_body, $regs)) {
            if (substr($regs[2], -strlen($ip)) == $ip) {
                return true;
            }
            $new_ht_body = $regs[1] . "#PROTECTOR#\n" . $regs[2] . " $ip\n#PROTECTOR#\n" . $regs[3];
        } else {
            $new_ht_body = "#PROTECTOR#\nDENY FROM $ip\n#PROTECTOR#\n" . $ht_body;
        }

        // error_log( "$new_ht_body\n" , 3 , "/tmp/error_log" ) ;

        return static::writeFileAtomic($target_htaccess, $new_ht_body);
    }

    /**
     * @return array
     */
    public function getDblayertrapDoubtfuls()
    {
        return $this->_dblayertrap_doubtfuls;
    }

    /**
     * @param $val
     * @return null
     */
    protected function _dblayertrap_check_recursive($val)
    {
        if (is_array($val)) {
            foreach ($val as $subval) {
                $this->_dblayertrap_check_recursive($subval);
            }
        } else {
            if (strlen($val) < 6) {
                return null;
            }
            foreach ($this->_dblayertrap_doubtful_needles as $needle) {
                if (false !== stripos($val, (string) $needle)) {
                    $this->_dblayertrap_doubtfuls[] = $val;
                }
            }
        }
    }

    /**
     * @param  bool $force_override
     * @return null
     */
    public function dblayertrap_init($force_override = false)
    {
        if (!empty($GLOBALS['xoopsOption']['nocommon']) || defined('_LEGACY_PREVENT_EXEC_COMMON_') || defined('_LEGACY_PREVENT_LOAD_CORE_')) {
            return null;
        } // skip

        $this->_dblayertrap_doubtfuls = [];
        $this->_dblayertrap_check_recursive($_GET);
        $this->_dblayertrap_check_recursive($_POST);
        $this->_dblayertrap_check_recursive($_COOKIE);
        if (empty($this->_conf['dblayertrap_wo_server'])) {
            // Fix 1.5: scan only a positive allowlist of server-intrinsic $_SERVER keys.
            // Any denylist over this surface is incomplete. Request-derived keys are
            // excluded — attacker-controlled values in them would otherwise poison
            // _dblayertrap_doubtfuls and trigger false-positive cascades on queries
            // that happen to share a substring with the attacker's input.
            //
            // Excluded classes:
            //   - HTTP_* (all request headers expand to this namespace)
            //   - CONTENT_TYPE, CONTENT_LENGTH (request headers outside HTTP_*)
            //   - PHP_AUTH_USER, PHP_AUTH_PW, PHP_AUTH_DIGEST, AUTH_TYPE (auth headers)
            //   - QUERY_STRING, REQUEST_URI, PATH_INFO, PATH_TRANSLATED, ORIG_PATH_INFO (URL parts)
            //   - REDIRECT_* (mod_rewrite/redirect context)
            //   - PHP_SELF, SCRIPT_NAME (request-derived on URL-rewriting deployments;
            //     Protector itself has documented XSS handling for these elsewhere)
            //   - SERVER_NAME (reflects the Host header when UseCanonicalName is Off,
            //     which is common on Apache and default on many reverse-proxied setups)
            //   - REQUEST_METHOD (client-supplied token from the request line; Apache
            //     and many other servers pass arbitrary method names like SELECT or
            //     UNION straight through to PHP)
            //   - SERVER_PROTOCOL (client-supplied token from the request line; a
            //     lenient server can surface values like SELECT/1.0, and its realistic
            //     contents HTTP/1.0 | HTTP/1.1 | HTTP/2.0 offer no SQLi signal anyway)
            //
            // The existing dblayertrap_wo_server config flag remains as the escape hatch
            // for admins who want to skip the $_SERVER scan entirely.
            static $serverScanAllowlist = [
                'SERVER_ADDR'       => true,
                'SERVER_PORT'       => true,
                'SERVER_SOFTWARE'   => true,
                'GATEWAY_INTERFACE' => true,
                'DOCUMENT_ROOT'     => true,
                'REQUEST_SCHEME'    => true,
                'REMOTE_ADDR'       => true,
                'REMOTE_PORT'       => true,
                'SCRIPT_FILENAME'   => true,
            ];
            $serverSafe = array_intersect_key($_SERVER, $serverScanAllowlist);
            $this->_dblayertrap_check_recursive($serverSafe);
        }

        if (!empty($this->_dblayertrap_doubtfuls) || $force_override) {
            defined('XOOPS_DB_ALTERNATIVE') || define('XOOPS_DB_ALTERNATIVE', 'ProtectorMysqlDatabase');
            require_once dirname(__DIR__) . '/class/ProtectorMysqlDatabase.class.php';
        }
    }

    /**
     * @param $val
     */
    protected function _bigumbrella_check_recursive($val)
    {
        if (is_array($val)) {
            foreach ($val as $subval) {
                $this->_bigumbrella_check_recursive($subval);
            }
        } else {
            if (preg_match('/[<\'"].{15}/s', $val, $regs)) {
                $this->_bigumbrella_doubtfuls[] = $regs[0];
            }
        }
    }

    public function bigumbrella_init()
    {
        $this->_bigumbrella_doubtfuls = [];
        $this->_bigumbrella_check_recursive($_GET);
        $this->_bigumbrella_check_recursive($_SERVER['PHP_SELF'] ?? '');

        if (!empty($this->_bigumbrella_doubtfuls)) {
            ob_start([$this, 'bigumbrella_outputcheck']);
        }
    }

    /**
     * @param $s
     *
     * @return string
     */
    public function bigumbrella_outputcheck($s)
    {
        if (defined('BIGUMBRELLA_DISABLED')) {
            return $s;
        }

        if (function_exists('headers_list')) {
            foreach (headers_list() as $header) {
                if (false !== stripos($header, 'Content-Type:') && false === stripos($header, 'text/html')) {
                    return $s;
                }
            }
        }

        if (!is_array($this->_bigumbrella_doubtfuls)) {
            return 'bigumbrella injection found.';
        }

        foreach ($this->_bigumbrella_doubtfuls as $doubtful) {
            if (false !== strpos($s, (string) $doubtful)) {
                return 'XSS found by Protector.';
            }
        }

        return $s;
    }

    /**
     * @return bool
     */
    public function intval_allrequestsendid()
    {
        global $_GET, $_POST, $_COOKIE;

        if ($this->_done_intval) {
            return true;
        } else {
            $this->_done_intval = true;
        }

        foreach ($_GET as $key => $val) {
            if (substr($key, -2) === 'id' && !is_array($_GET[$key])) {
                $newval     = preg_replace('/[^0-9a-zA-Z_-]/', '', $val);
                $_GET[$key] = $_GET[$key] = $newval;
                if ($_REQUEST[$key] == $_GET[$key]) {
                    $_REQUEST[$key] = $newval;
                }
            }
        }
        foreach ($_POST as $key => $val) {
            if (substr($key, -2) === 'id' && !is_array($_POST[$key])) {
                $newval      = preg_replace('/[^0-9a-zA-Z_-]/', '', $val);
                $_POST[$key] = $_POST[$key] = $newval;
                if ($_REQUEST[$key] == $_POST[$key]) {
                    $_REQUEST[$key] = $newval;
                }
            }
        }
        foreach ($_COOKIE as $key => $val) {
            if (substr($key, -2) === 'id' && !is_array($_COOKIE[$key])) {
                $newval        = preg_replace('/[^0-9a-zA-Z_-]/', '', $val);
                $_COOKIE[$key] = $_COOKIE[$key] = $newval;
                if ($_REQUEST[$key] == $_COOKIE[$key]) {
                    $_REQUEST[$key] = $newval;
                }
            }
        }

        return true;
    }

    /**
     * @return bool
     */
    public function eliminate_dotdot()
    {
        global $_GET, $_POST, $_COOKIE;

        if ($this->_done_dotdot) {
            return true;
        } else {
            $this->_done_dotdot = true;
        }

        foreach ($_GET as $key => $val) {
            if (is_array($_GET[$key])) {
                continue;
            }
            if ('../' === substr(trim($val), 0, 3) || false !== strpos($val, '/../')) {
                $this->last_error_type = 'DirTraversal';
                $this->message .= "Directory Traversal '$val' found.\n";
                $this->output_log($this->last_error_type, 0, false, 64);
                $sanitized_val = str_replace(chr(0), '', $val);
                if (' .' !== substr($sanitized_val, -2)) {
                    $sanitized_val .= ' .';
                }
                $_GET[$key] = $sanitized_val;
                if ($_REQUEST[$key] == $_GET[$key]) {
                    $_REQUEST[$key] = $sanitized_val;
                }
            }
        }

        /*    foreach ($_POST as $key => $val) {
                if( is_array( $_POST[ $key ] ) ) continue ;
                if ( substr( trim( $val ) , 0 , 3 ) == '../' || false !== strpos( $val , '../../' ) ) {
                    $this->last_error_type = 'ParentDir' ;
                    $this->message .= "Doubtful file specification '$val' found.\n" ;
                    $this->output_log( $this->last_error_type , 0 , false , 128 ) ;
                    $sanitized_val = str_replace( chr(0) , '' , $val ) ;
                    if( substr( $sanitized_val , -2 ) != ' .' ) $sanitized_val .= ' .' ;
                    $_POST[ $key ] = $HTTP_POST_VARS[ $key ] = $sanitized_val ;
                    if ($_REQUEST[ $key ] == $_POST[ $key ]) {
                        $_REQUEST[ $key ] = $sanitized_val ;
                    }
                }
            }
            foreach ($_COOKIE as $key => $val) {
                if( is_array( $_COOKIE[ $key ] ) ) continue ;
                if ( substr( trim( $val ) , 0 , 3 ) == '../' || false !== strpos( $val , '../../' ) ) {
                    $this->last_error_type = 'ParentDir' ;
                    $this->message .= "Doubtful file specification '$val' found.\n" ;
                    $this->output_log( $this->last_error_type , 0 , false , 128 ) ;
                    $sanitized_val = str_replace( chr(0) , '' , $val ) ;
                    if( substr( $sanitized_val , -2 ) != ' .' ) $sanitized_val .= ' .' ;
                    $_COOKIE[ $key ] = $HTTP_COOKIE_VARS[ $key ] = $sanitized_val ;
                    if ($_REQUEST[ $key ] == $_COOKIE[ $key ]) {
                        $_REQUEST[ $key ] = $sanitized_val ;
                    }
                }
            }*/

        return true;
    }

    /**
     * @param array|mixed $current superglobal to walk; passed by reference
     * @param string[]    $indexes base64-encoded keys, outermost first
     *
     * @return mixed reference to the addressed value, or false when a key is missing
     */
    public function &get_ref_from_base64index(&$current, $indexes)
    {
        $notFound = false;
        foreach ($indexes as $index) {
            $index = base64_decode($index);
            if (!is_array($current) || !array_key_exists($index, $current)) {
                return $notFound;
            }
            $current = & $current[$index];
        }

        return $current;
    }

    /**
     * @param $key
     * @param $val
     */
    public function replace_doubtful($key, $val)
    {
        $indexes    = explode('_', $key);
        $base_array = array_shift($indexes);

        switch ($base_array) {
            case 'G':
                $main_ref = & $this->get_ref_from_base64index($_GET, $indexes);
                break;
            case 'P':
                $main_ref = & $this->get_ref_from_base64index($_POST, $indexes);
                break;
            case 'C':
                $main_ref = & $this->get_ref_from_base64index($_COOKIE, $indexes);
                break;
            default:
                exit;
        }
        // The value is gone, e.g. stopforumspam() emptied $_POST earlier in the request
        if (false === $main_ref) {
            return;
        }
        $request_ref = & $this->get_ref_from_base64index($_REQUEST, $indexes);
        if (false !== $request_ref && $main_ref === $request_ref) {
            $request_ref = $val;
        }
        $main_ref = $val;
        // Later checks rewrite from this copy, so keep earlier rewrites in it
        if (isset($this->_doubtful_requests[$key])) {
            $this->_doubtful_requests[$key] = $val;
        }
    }

    /**
     * @return bool
     */
    public function check_uploaded_files()
    {
        if ($this->_done_badext) {
            return $this->_safe_badext;
        } else {
            $this->_done_badext = true;
        }

        // extensions never uploaded
        $bad_extensions = ['php', 'phtml', 'phtm', 'php3', 'php4', 'cgi', 'pl', 'asp'];
        // extensions needed image check (anti-IE Content-Type XSS)
        $image_extensions = [
            1  => 'gif',
            2  => 'jpg',
            3  => 'png',
            4  => 'swf',
            5  => 'psd',
            6  => 'bmp',
            7  => 'tif',
            8  => 'tif',
            9  => 'jpc',
            10 => 'jp2',
            11 => 'jpx',
            12 => 'jb2',
            13 => 'swc',
            14 => 'iff',
            15 => 'wbmp',
            16 => 'xbm',
        ];

        foreach ($_FILES as $_file) {
            if (!empty($_file['error'])) {
                continue;
            }
            if (!empty($_file['name']) && is_string($_file['name'])) {
                $ext = strtolower(substr(strrchr($_file['name'], '.'), 1));
                if ('jpeg' === $ext) {
                    $ext = 'jpg';
                } elseif ('tiff' === $ext) {
                    $ext = 'tif';
                }

                // anti multiple dot file (Apache mod_mime.c)
                if (count(explode('.', str_replace('.tar.gz', '.tgz', $_file['name']))) > 2) {
                    $this->message .= "Attempt to multiple dot file {$_file['name']}.\n";
                    $this->_safe_badext    = false;
                    $this->last_error_type = 'UPLOAD';
                }

                // anti dangerous extensions
                if (in_array($ext, $bad_extensions)) {
                    $this->message .= "Attempt to upload {$_file['name']}.\n";
                    $this->_safe_badext    = false;
                    $this->last_error_type = 'UPLOAD';
                }

                // anti camouflaged image file
                if (in_array($ext, $image_extensions)) {
                    $image_attributes = @getimagesize($_file['tmp_name']);
                    if (false === $image_attributes) {
                        // Not an image, or the upload cannot be read for inspection
                        // (e.g. an open_basedir that excludes the PHP upload directory).
                        // Either way it is rejected: it is never moved somewhere
                        // readable just to look at it.
                        $this->message .= "Rejected image file {$_file['name']}: it could not be inspected as an image (not a valid image, or the upload is not readable by PHP).\n";
                        $this->_safe_badext    = false;
                        $this->last_error_type = 'UPLOAD';
                    } elseif (($image_extensions[(int) $image_attributes[2]] ?? null) !== $ext) {
                        $this->message .= "Attempt to upload camouflaged image file {$_file['name']}.\n";
                        $this->_safe_badext    = false;
                        $this->last_error_type = 'UPLOAD';
                    }
                }
            }
        }

        return $this->_safe_badext;
    }

    /**
     * @return bool
     */
    public function check_contami_systemglobals()
    {
        /*    if( $this->_done_contami ) return $this->_safe_contami ;
    else $this->_done_contami = true ; */

        /*    foreach ($this->_bad_globals as $bad_global) {
                if ( isset( $_REQUEST[ $bad_global ] ) ) {
                    $this->message .= "Attempt to inject '$bad_global' was found.\n" ;
                    $this->_safe_contami = false ;
                    $this->last_error_type = 'CONTAMI' ;
                }
            }*/

        return $this->_safe_contami;
    }

    /**
     * @param bool $sanitize
     *
     * @return bool
     */
    public function check_sql_isolatedcommentin($sanitize = true)
    {
        if ($this->_done_isocom) {
            return $this->_safe_isocom;
        } else {
            $this->_done_isocom = true;
        }

        foreach ($this->_doubtful_requests as $key => $val) {
            $str = $val;
            while ($str = strstr($str, '/*')) { /* */
                $str = strstr(substr($str, 2), '*/');
                if (false === $str) {
                    $this->message .= "Isolated comment-in found. ($val)\n";
                    if ($sanitize) {
                        $this->replace_doubtful($key, $val . '*/');
                    }
                    $this->_safe_isocom    = false;
                    $this->last_error_type = 'ISOCOM';
                }
            }
        }

        return $this->_safe_isocom;
    }

    /**
     * @param bool $sanitize
     *
     * @return bool
     */
    public function check_sql_union($sanitize = true)
    {
        if ($this->_done_union) {
            return $this->_safe_union;
        } else {
            $this->_done_union = true;
        }

        foreach ($this->_doubtful_requests as $key => $val) {
            $str = str_replace(['/*', '*/'], '', preg_replace('?/\*.+\*/?sU', '', $val));
            if (preg_match('/\sUNION\s+(ALL|SELECT)/i', $str)) {
                $this->message .= "Pattern like SQL injection found. ($val)\n";
                if ($sanitize) {
                    //                    $this->replace_doubtful($key, preg_replace('/union/i', 'uni-on', $val));
                    $this->replace_doubtful($key, str_ireplace('union', 'uni-on', $val));
                }
                $this->_safe_union     = false;
                $this->last_error_type = 'UNION';
            }
        }

        return $this->_safe_union;
    }

    /**
     * @param $uid
     *
     * @return bool
     */
    public function stopforumspam($uid)
    {
        if ('POST' !== $_SERVER['REQUEST_METHOD']) {
            return false;
        }

        $result = $this->stopForumSpamLookup(
            $_POST['email'] ?? null,
            $_SERVER['REMOTE_ADDR'],
            $_POST['uname'] ?? null,
        );

        if (false === $result || isset($result['http_code'])) {
            return false;
        }

        $spammer = false;
        if (isset($result['email']) && isset($result['email']['lastseen'])) {
            $spammer = true;
        }

        if (isset($result['ip']) && isset($result['ip']['lastseen'])) {
            $last        = strtotime($result['ip']['lastseen']);
            $oneMonth    = 60 * 60 * 24 * 31;
            $oneMonthAgo = time() - $oneMonth;
            if ($last > $oneMonthAgo) {
                $spammer = true;
            }
        }

        if (!$spammer) {
            return false;
        }

        $this->last_error_type = 'SPAMMER POST';

        switch ($this->_conf['stopforumspam_action']) {
            default:
            case 'log':
                break;
            case 'san':
                $_POST = [];
                $this->message .= 'POST deleted for IP:' . $_SERVER['REMOTE_ADDR'];
                break;
            case 'biptime0':
                $_POST = [];
                $this->message .= 'BAN and POST deleted for IP:' . $_SERVER['REMOTE_ADDR'];
                $this->_should_be_banned_time0 = true;
                break;
            case 'bip':
                $_POST = [];
                $this->message .= 'Ban and POST deleted for IP:' . $_SERVER['REMOTE_ADDR'];
                $this->_should_be_banned = true;
                break;
        }

        $this->output_log($this->last_error_type, $uid, false, 16);

        return true;
    }

    public function stopForumSpamLookup($email, $ip, $username)
    {
        if (!function_exists('curl_init')) {
            return false;
        }

        // Encoded per parameter: an email holding "#" or "&" must not cut off or add parameters.
        $params = array_filter(['ip' => $ip, 'email' => $email, 'username' => $username], static fn($v): bool => !empty($v));
        if ([] === $params) {
            return false;
        }

        // HTTPS: the identifiers are personal data, and the verdict must not be replaceable in transit.
        $url = 'https://www.stopforumspam.com/api?f=json&' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $ch  = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        $result = curl_exec($ch);
        if (false === $result) {
            $result = curl_getinfo($ch);
        } else {
            // Decode the response already in hand. This line previously called
            // curl_exec($ch) a second time, issuing another request to
            // stopforumspam.com on every successful lookup and decoding that
            // second response instead of the one just tested for failure.
            $result = json_decode($result, true);
        }

        return $result;
    }

    /**
     * @param int  $uid
     * @param bool $can_ban
     *
     * @return bool
     */
    public function check_dos_attack($uid = 0, $can_ban = false)
    {
        global $xoopsDB;

        if ($this->_done_dos) {
            return true;
        }

        $ip      = \Xmf\IPAddress::fromRequest();
        if (false === $ip->asReadable()) {
            return true;
        }
        $uri = $_SERVER['REQUEST_URI'] ?? '';

        $ip4sql = $xoopsDB->quote($ip->asReadable());
        $uri4sql = $xoopsDB->quote($uri);

        // gargage collection
        $result = $xoopsDB->exec(
            'DELETE FROM ' . $xoopsDB->prefix($this->mydirname . '_access')
            . ' WHERE expire < UNIX_TIMESTAMP()',
        );

        // for older versions before updating this module
        if (false === $result) {
            $this->_done_dos = true;

            return true;
        }

        // sql for recording access log (INSERT should be placed after SELECT)
        $sql4insertlog = 'INSERT INTO ' . $xoopsDB->prefix($this->mydirname . '_access')
                         . " SET ip={$ip4sql}, request_uri={$uri4sql},"
                         . " expire=UNIX_TIMESTAMP()+'" . (int) $this->_conf['dos_expire'] . "'";

        // bandwidth limitation
        if (isset($this->_conf['bwlimit_count']) && $this->_conf['bwlimit_count'] >= 10) {
            $sql = 'SELECT COUNT(*) FROM ' . $xoopsDB->prefix($this->mydirname . '_access');
            $result = $xoopsDB->query($sql);
            if ($xoopsDB->isResultSet($result)) {
                [$bw_count] = ($xoopsDB->fetchRow($result) ?: null);
                if ($bw_count > $this->_conf['bwlimit_count']) {
                    $this->write_file_bwlimit(time() + $this->_conf['dos_expire']);
                }
            }
        }

        // F5 attack check (High load & same URI)

        $sql = 'SELECT COUNT(*) FROM ' . $xoopsDB->prefix($this->mydirname . '_access') . " WHERE ip={$ip4sql} AND request_uri={$uri4sql}";
        $result = $xoopsDB->query($sql);
        if (!$xoopsDB->isResultSet($result)) {
            throw new \RuntimeException(
                \sprintf(_DB_QUERY_ERROR, $sql) . $xoopsDB->error(),
                E_USER_ERROR,
            );
        }
        [$f5_count] = ($xoopsDB->fetchRow($result) ?: null);
        if ($f5_count > $this->_conf['dos_f5count']) {

            // delayed insert
            $xoopsDB->exec($sql4insertlog);

            // extends the expires of the IP with 5 minutes at least (pending)
            // $result = $xoopsDB->queryF( "UPDATE ".$xoopsDB->prefix($this->mydirname.'_access')." SET expire=UNIX_TIMESTAMP()+300 WHERE ip='$ip4sql' AND expire<UNIX_TIMESTAMP()+300" ) ;

            // call the filter first
            $ret = $this->call_filter('f5attack_overrun');

            // actions for F5 Attack
            $this->_done_dos       = true;
            $this->last_error_type = 'DoS';
            switch ($this->_conf['dos_f5action']) {
                default:
                case 'exit':
                    $this->output_log($this->last_error_type, $uid, true, 16);
                    exit;
                case 'none':
                    $this->output_log($this->last_error_type, $uid, true, 16);

                    return true;
                case 'biptime0':
                    if ($can_ban) {
                        $this->register_bad_ips(time() + $this->_conf['banip_time0']);
                    }
                    break;
                case 'bip':
                    if ($can_ban) {
                        $this->register_bad_ips();
                    }
                    break;
                case 'hta':
                    if ($can_ban) {
                        $this->deny_by_htaccess();
                    }
                    break;
                case 'sleep':
                    sleep(5);
                    break;
            }

            return false;
        }

        // Check its Agent
        // Fix 1.3 (runtime guard): an admin-supplied regex that is syntactically invalid
        // would emit a PHP warning on every request. Probe validity against an empty
        // subject first; silently ignore the setting if invalid.
        // NOTE: this check covers SYNTAX only. A syntactically-valid but catastrophically
        // backtracking pattern (ReDoS) still runs against the real User-Agent. Full
        // admin-side validation and PCRE backtrack-limit handling defer to 3.7.0.
        $crsafe_pattern = trim((string)($this->_conf['dos_crsafe'] ?? ''));
        $crsafe_valid   = '' !== $crsafe_pattern && false !== @preg_match($crsafe_pattern, '');
        if ($crsafe_valid && isset($_SERVER['HTTP_USER_AGENT']) && preg_match($crsafe_pattern, $_SERVER['HTTP_USER_AGENT'])) {
            // welcomed crawler
            $this->_done_dos = true;

            return true;
        }

        // Crawler check (High load & different URI)
        $sql = 'SELECT COUNT(*) FROM ' . $xoopsDB->prefix($this->mydirname . '_access') . " WHERE ip={$ip4sql}";
        $result = $xoopsDB->query($sql);
        if (!$xoopsDB->isResultSet($result)) {
            return false;
        }
        [$crawler_count] = ($xoopsDB->fetchRow($result) ?: null);

        // delayed insert
        $xoopsDB->exec($sql4insertlog);

        if ($crawler_count > $this->_conf['dos_crcount']) {

            // call the filter first
            $ret = $this->call_filter('crawler_overrun');

            // actions for bad Crawler
            $this->_done_dos       = true;
            $this->last_error_type = 'CRAWLER';
            switch ($this->_conf['dos_craction']) {
                default:
                case 'exit':
                    $this->output_log($this->last_error_type, $uid, true, 16);
                    exit;
                case 'none':
                    $this->output_log($this->last_error_type, $uid, true, 16);

                    return true;
                case 'biptime0':
                    if ($can_ban) {
                        $this->register_bad_ips(time() + $this->_conf['banip_time0']);
                    }
                    break;
                case 'bip':
                    if ($can_ban) {
                        $this->register_bad_ips();
                    }
                    break;
                case 'hta':
                    if ($can_ban) {
                        $this->deny_by_htaccess();
                    }
                    break;
                case 'sleep':
                    sleep(5);
                    break;
            }

            return false;
        }

        return true;
    }

    //
    /**
     * @return bool|null
     */
    public function check_brute_force()
    {
        global $xoopsDB;

        $ip      = \Xmf\IPAddress::fromRequest();
        if (false === $ip->asReadable()) {
            return true;
        }
        $uri     = $_SERVER['REQUEST_URI'] ?? '';
        $ip4sql  = $xoopsDB->quote($ip->asReadable());
        $uri4sql = $xoopsDB->quote($uri);

        // A password POST always counts against the name it submits; an
        // autologin cookie (which the client controls) must not replace it.
        // Read as postcheck_functions.php does when it decides to call this.
        $victim_uname = \Xmf\Request::getString('uname', '', 'POST');
        if ('' === $victim_uname) {
            $victim_uname = \Xmf\Request::getString('autologin_uname', '', 'COOKIE');
            // some UA send 'deleted' as a value of the deleted cookie.
            if ('' === $victim_uname || 'deleted' === $victim_uname) {
                return null;
            }
        }
        $mal4sql = $xoopsDB->quote("BRUTE FORCE: $victim_uname");

        // gargage collection
        $result = $xoopsDB->exec(
            'DELETE FROM ' . $xoopsDB->prefix($this->mydirname . '_access') . ' WHERE expire < UNIX_TIMESTAMP()',
        );

        // sql for recording access log (INSERT should be placed after SELECT)
        $sql4insertlog = 'INSERT INTO ' . $xoopsDB->prefix($this->mydirname . '_access')
                         . " SET ip={$ip4sql}, request_uri={$uri4sql}, malicious_actions={$mal4sql}, expire=UNIX_TIMESTAMP()+600";

        // count check
        $bf_count = 0;
        $sql = 'SELECT COUNT(*) FROM ' . $xoopsDB->prefix($this->mydirname . '_access') . " WHERE ip={$ip4sql} AND malicious_actions like 'BRUTE FORCE:%'";
        $result = $xoopsDB->query($sql);
        if ($xoopsDB->isResultSet($result)) {
            [$bf_count] = ($xoopsDB->fetchRow($result) ?: null);
        } else {
            throw new \RuntimeException(
                \sprintf(_DB_QUERY_ERROR, $sql) . $xoopsDB->error(),
                E_USER_ERROR,
            );
        }
        if ($bf_count > $this->_conf['bf_count']) {
            $this->register_bad_ips(time() + $this->_conf['banip_time0']);
            $this->last_error_type = 'BruteForce';
            $this->message .= "Trying to login as '" . addslashes($victim_uname) . "' found.\n";
            $this->output_log('BRUTE FORCE', 0, true, 1);
            $ret = $this->call_filter('bruteforce_overrun');
            if (false == $ret) {
                exit;
            }
        }
        // delayed insert
        $xoopsDB->exec($sql4insertlog);
        return null;
    }

    /**
     * Lower-case host of a link written without its scheme ("host:port/path",
     * or text following "http://"): the authority ends at a path, query,
     * fragment, quote, bracket or white space, a userinfo part ("user@") is
     * dropped and so is a port. An IPv6 literal keeps its brackets, as
     * parse_url() reports it ("[::1]").
     *
     * @param string $link link text after the scheme
     * @return string host, '' for none
     */
    protected static function linkHost(string $link): string
    {
        // the literal must end the authority ("[::1]@attacker.test" is userinfo, not this host)
        if (1 === preg_match('#^(?:[^/?\#\s\[\]"\'<>\\\\@]*@)?(\[[0-9a-f:.%]+\])(?::\d*)?(?=$|[/?\#\s\[\]"\'<>\\\\])#i', $link, $ipv6)) {
            return strtolower($ipv6[1]);
        }
        $authority = (string) preg_replace('#[/?\#\s\[\]"\'<>\\\\].*$#s', '', $link);
        $at        = strrpos($authority, '@');
        if (false !== $at) {
            $authority = substr($authority, $at + 1);
        }

        return strtolower((string) preg_replace('#:\d*$#', '', $authority));
    }

    /**
     * @param $val
     */
    protected function _spam_check_point_recursive($val)
    {
        if (is_array($val)) {
            foreach ($val as $subval) {
                $this->_spam_check_point_recursive($subval);
            }
        } else {
            // http_host
            $path_array = parse_url(XOOPS_URL);
            $http_host  = empty($path_array['host']) ? 'www.xoops.org' : $path_array['host'];

            // count URI up; a link is local only when its parsed host IS this host
            // (example.com.attacker.test and example.com:80@attacker.test are other sites)
            $localHost = strtolower($http_host);
            // the text before the first scheme is no link, whatever it starts with
            foreach (array_slice(preg_split('#https?\:\/\/#i', $val), 1) as $fragment) {
                if (self::linkHost($fragment) !== $localHost) {
                    ++$this->_spamcount_uri;
                }
            }

            // count BBCode like [url=www....] up (without [url=http://...], counted above)
            if (preg_match_all('/\[url=\\\\?["\']?([^\]\s"\'\\\\]*)/i', $val, $targets)) {
                foreach ($targets[1] as $target) {
                    if (1 !== preg_match('#^https?://#i', $target) && self::linkHost($target) !== $localHost) {
                        ++$this->_spamcount_uri;
                    }
                }
            }
        }
    }

    /**
     * @param $points4deny
     * @param $uid
     */
    public function spam_check($points4deny, $uid)
    {
        $this->_spamcount_uri = 0;
        $this->_spam_check_point_recursive($_POST);

        if ($this->_spamcount_uri >= $points4deny) {
            $this->message .= ($_SERVER['REQUEST_URI'] ?? '') . " SPAM POINT: $this->_spamcount_uri\n";
            $this->output_log('URI SPAM', $uid, false, 128);
            $ret = $this->call_filter('spamcheck_overrun');
            if (false == $ret) {
                exit;
            }
        }
    }

    public function disable_features()
    {
        global $_POST, $_GET, $_COOKIE;

        // disable "Notice: Undefined index: ..."
        $error_reporting_level = error_reporting(0);

        //
        // bit 1 : disable XMLRPC , criteria bug
        //
        if ($this->_conf['disable_features'] & 1) {

            // zx 2005/1/5 disable xmlrpc.php in root
            if (isset($_SERVER['SCRIPT_NAME']) && 'xmlrpc.php' === substr($_SERVER['SCRIPT_NAME'], -10)) {
                $this->output_log('xmlrpc', 0, true, 1);
                exit;
            }

            // security bug of class/criteria.php 2005/6/27
            if ((isset($_POST['uname']) && '0' === $_POST['uname']) || (isset($_COOKIE['autologin_pass']) && '0' === $_COOKIE['autologin_pass'])) {
                $this->output_log('CRITERIA');
                exit;
            }
        }

        //
        // bit 11 : XSS+CSRFs in XOOPS < 2.0.10
        //
        if ($this->_conf['disable_features'] & 1024) {

            // root controllers
            if (isset($_SERVER['SCRIPT_NAME']) && false === stripos($_SERVER['SCRIPT_NAME'], 'modules')) {
                // zx 2004/12/13 misc.php debug (file check)
                if ('misc.php' === substr($_SERVER['SCRIPT_NAME'], -8) && ((isset($_GET['type']) && 'debug' === $_GET['type']) || (isset($_POST['type']) && 'debug' === $_POST['type'])) && isset($_GET['file']) && !preg_match('/^dummy_\d+\.html$/', $_GET['file'])) {
                    $this->output_log('misc debug');
                    exit;
                }

                // zx 2004/12/13 misc.php smilies
                if ('misc.php' === substr($_SERVER['SCRIPT_NAME'], -8) && ((isset($_GET['type']) && 'smilies' === $_GET['type']) || (isset($_POST['type']) && 'smilies' === $_POST['type'])) && isset($_GET['target']) && !preg_match('/^[0-9a-z_]*$/i', $_GET['target'])) {
                    $this->output_log('misc smilies');
                    exit;
                }

                // zx 2005/1/5 edituser.php avatarchoose
                if ('edituser.php' === substr($_SERVER['SCRIPT_NAME'], -12) && isset($_POST['op']) && 'avatarchoose' === $_POST['op'] && isset($_POST['user_avatar']) && false !== strpos($_POST['user_avatar'], '..')) {
                    $this->output_log('edituser avatarchoose');
                    exit;
                }
            }

            // zx 2005/1/4 findusers
            if (isset($_SERVER['SCRIPT_NAME']) && 'modules/system/admin.php' === substr($_SERVER['SCRIPT_NAME'], -24) && ((isset($_GET['fct']) && 'findusers' === $_GET['fct']) || (isset($_POST['fct']) && 'findusers' === $_POST['fct']))) {
                foreach ($_POST as $key => $val) {
                    if (false !== strpos($key, "'") || false !== strpos($val, "'")) {
                        $this->output_log('findusers');
                        exit;
                    }
                }
            }

            // preview CSRF zx 2004/12/14
            // news submit.php
            if (isset($_SERVER['SCRIPT_NAME']) && substr($_SERVER['SCRIPT_NAME'], -23) === 'modules/news/submit.php' && isset($_POST['preview']) && isset($_SERVER['HTTP_REFERER']) && strpos($_SERVER['HTTP_REFERER'], XOOPS_URL . '/modules/news/submit.php') !== 0) {
                $_POST['nohtml'] = 1;
            }

            // news admin/index.php
            if (isset($_SERVER['SCRIPT_NAME']) && substr($_SERVER['SCRIPT_NAME'], -28) === 'modules/news/admin/index.php' && (isset($_POST['op']) && $_POST['op'] === 'preview' || isset($_GET['op']) && $_GET['op'] === 'preview') && isset($_SERVER['HTTP_REFERER']) && strpos($_SERVER['HTTP_REFERER'], XOOPS_URL . '/modules/news/admin/index.php') !== 0) {
                $_POST['nohtml'] = 1;
            }

            // comment comment_post.php
            if (isset($_POST['com_dopreview']) && isset($_SERVER['HTTP_REFERER']) && strpos(substr($_SERVER['HTTP_REFERER'], -16), 'comment_post.php') === false) {
                $_POST['dohtml'] = 0;
            }

            // disable preview of system's blocksadmin
            if (isset($_SERVER['SCRIPT_NAME']) && substr($_SERVER['SCRIPT_NAME'], -24) === 'modules/system/admin.php' && (isset($_GET['fct']) && $_GET['fct'] === 'blocksadmin' || isset($_POST['fct']) && $_POST['fct'] === 'blocksadmin') && isset($_POST['previewblock'])) {
                die("Danger! Don't use this preview. Use 'altsys module' instead. (by Protector)");
            }

            // tpl preview
            if (isset($_SERVER['SCRIPT_NAME']) && substr($_SERVER['SCRIPT_NAME'], -24) === 'modules/system/admin.php' && (isset($_GET['fct']) && $_GET['fct'] === 'tplsets' || isset($_POST['fct']) && $_POST['fct'] === 'tplsets')) {
                if (isset($_POST['op']) && $_POST['op'] === 'previewpopup' || isset($_GET['op']) && $_GET['op'] === 'previewpopup' || isset($_POST['previewtpl'])) {
                    die("Danger! Don't use this preview. (by Protector)");
                }
            }
        }

        // restore reporting level
        error_reporting($error_reporting_level);
    }

    /**
     * @param string $type
     * @param string $dying_message
     *
     * @return int|mixed
     */
    public function call_filter($type, $dying_message = '')
    {
        require_once __DIR__ . '/ProtectorFilter.php';
        $filter_handler = ProtectorFilterHandler::getInstance();
        $ret            = $filter_handler->execute($type);
        if (false == $ret && $dying_message) {
            die($dying_message);
        }

        return $ret;
    }
}
