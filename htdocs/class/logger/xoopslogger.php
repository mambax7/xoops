<?php
/**
 * Xoops Logger handlers - component main class file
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
 * @package             kernel
 * @subpackage          logger
 * @since               2.3.0
 * @author              Kazumi Ono  <onokazu@xoops.org>
 * @author              Skalpa Keo <skalpa@xoops.org>
 * @author              Taiwen Jiang <phppp@users.sourceforge.net>
 *
 * @todo                Not well written, just keep as it is. Refactored in 3.0
 */
defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/**
 * Collects information for a page request
 *
 * Records information about database queries, blocks, and execution time
 * and can display it as HTML. It also catches php runtime errors.
 *
 * @package kernel
 */
class XoopsLogger
{
    /**
     * *#@+
     *
     * @var array
     */
    public $queries    = [];
    public $blocks     = [];
    public $extra      = [];
    public $logstart   = [];
    public $logend     = [];
    public $errors     = [];
    public $deprecated = [];
    /**
     * *#@-
     */

    public $usePopup  = false;
    public $activated = true;

    /**
     * *@access protected
     */
    public $renderingEnabled = false;

    /**
     * Registered sub-loggers (composite pattern, ported from XOOPS 2.6)
     * @var object[]
     */
    private $loggers = [];

    /**
     * Whether successful database queries should be retained and dispatched.
     *
     * High-volume maintenance operations may turn this off for the remainder
     * of their request. Query errors are always retained and dispatched.
     *
     * @var bool
     */
    private $queryLoggingEnabled = true;

    /**
     * Who may receive the debug output, once settled; null until then.
     * @see canReceiveDebugOutput()
     */
    private ?bool $audience = null;

    /**
     * XoopsLogger::__construct()
     */
    public function __construct() {}

    /**
     * Register a sub-logger to receive dispatched log entries.
     * Ported from XOOPS 2.6 Logger::addLogger() composite pattern.
     *
     * The logger must be an object with a log($level, $message, $context) method.
     *
     * @param object $logger  a PSR-3 compatible logger instance
     * @return void
     */
    public function addLogger($logger)
    {
        if (is_object($logger) && method_exists($logger, 'log')) {
            $this->loggers[] = $logger;
        }
    }

    /**
     * Get all registered loggers
     *
     * @return object[]
     */
    public function getLoggers()
    {
        return $this->loggers;
    }

    /**
     * Enable or disable successful-query collection and dispatch.
     *
     * This is request-local and does not alter the site's debug setting.
     * Database errors continue through the normal logging pipeline.
     *
     * @param bool $enabled
     * @return void
     */
    public function setQueryLoggingEnabled($enabled)
    {
        $this->queryLoggingEnabled = (bool) $enabled;
    }

    /**
     * Report whether successful-query logging is enabled.
     *
     * @return bool
     */
    public function isQueryLoggingEnabled()
    {
        return $this->queryLoggingEnabled;
    }

    /**
     * PSR-3 compatible log method. Dispatches to all registered loggers.
     *
     * @param mixed  $level    PSR-3 log level
     * @param string $message  log message
     * @param array  $context  context array, may include 'channel' key for routing
     * @return void
     */
    public function log($level, $message, array $context = [])
    {
        foreach ($this->loggers as $logger) {
            try {
                $logger->log($level, $message, $context);
            } catch (\Throwable $e) {
                // Silently ignore logger errors to prevent cascading failures
            }
        }
    }

    /**
     * Suppress output from registered loggers (e.g. during AJAX requests).
     * Calls quiet() on each logger that supports it.
     *
     * @return void
     */
    public function quiet()
    {
        foreach ($this->loggers as $logger) {
            if (method_exists($logger, 'quiet')) {
                try {
                    $logger->quiet();
                } catch (\Throwable $e) {
                    // Silently ignore logger errors to prevent cascading failures
                }
            }
        }
    }

    /**
     * Deprecated, use getInstance() instead
     */
    public function instance()
    {
        return XoopsLogger::getInstance();
    }

    /**
     * Get a reference to the only instance of this class
     *
     * @return object XoopsLogger  reference to the only instance
     */
    public static function getInstance()
    {
        static $instance;
        if (!isset($instance)) {
            $instance = new XoopsLogger();
            // Always catch errors, for security reasons
            set_error_handler('XoopsErrorHandler_HandleError');
            // grab any uncaught exception
            set_exception_handler([$instance, 'handleException']);
        }

        return $instance;
    }

    /**
     * Enable logger output rendering
     * When output rendering is enabled, the logger will insert its output within the page content.
     * If the string <!--{xo-logger-output}--> is found in the page content, the logger output will
     * replace it, otherwise it will be inserted after all the page output.
     */
    public function enableRendering()
    {
        if (!$this->renderingEnabled) {
            ob_start([&$this, 'render']);
            $this->renderingEnabled = true;
        }
    }

    /**
     * Returns the current microtime in seconds.
     *
     * @return float
     */
    public function microtime()
    {
        /** @var array $now */
        $now = explode(' ', microtime());

        return (float) $now[0] + (float) $now[1];
    }

    /**
     * Start a timer
     *
     * @param string $name name of the timer
     */
    public function startTime($name = 'XOOPS')
    {
        if ($this->activated) {
            $this->logstart[$name] = $this->microtime();
        }
    }

    /**
     * Stop a timer
     *
     * @param string $name name of the timer
     */
    public function stopTime($name = 'XOOPS')
    {
        if ($this->activated) {
            $this->logend[$name] = $this->microtime();
        }
    }

    /**
     * Log a database query
     *
     * @param string $sql   SQL string
     * @param string|null $error error message (if any)
     * @param int|null    $errno error number (if any)
     * @param float|null   $query_time
     */
    public function addQuery($sql, $error = null, $errno = null, $query_time = null)
    {
        $hasError = null !== $error && '' !== (string) $error;
        if (!$this->queryLoggingEnabled && !$hasError) {
            return;
        }

        if ($this->activated) {
            $this->queries[] = ['sql' => $sql, 'error' => $error, 'errno' => $errno, 'query_time' => $query_time];
        }
        // Dispatch raw SQL to registered loggers; sub-loggers format from context
        $this->log($hasError ? 'error' : 'debug', $sql, [
            'channel'    => 'Queries',
            'sql'        => $sql,
            'error'      => $error,
            'errno'      => $errno,
            'query_time' => $query_time,
        ]);
    }

    /**
     * Log display of a block
     *
     * @param string $name      name of the block
     * @param bool   $cached    was the block cached?
     * @param int    $cachetime cachetime of the block
     */
    public function addBlock($name, $cached = false, $cachetime = 0)
    {
        if ($this->activated) {
            $this->blocks[] = ['name' => $name, 'cached' => $cached, 'cachetime' => $cachetime];
        }
        // Dispatch raw block name to registered loggers; sub-loggers format from context
        $this->log('debug', $name, [
            'channel'   => 'Blocks',
            'name'      => $name,
            'cached'    => $cached,
            'cachetime' => $cachetime,
        ]);
    }

    /**
     * Log extra information
     *
     * @param string $name name for the entry
     * @param int    $msg  text message for the entry
     */
    public function addExtra($name, $msg)
    {
        if ($this->activated) {
            $this->extra[] = ['name' => $name, 'msg' => $msg];
        }
        // Dispatch raw msg to registered loggers; sub-loggers format from context
        $this->log('debug', $msg, [
            'channel' => 'Extra',
            'name'    => $name,
            'msg'     => $msg,
        ]);
    }

    /**
     * Log messages for deprecated functions
     *
     * this was deprecated, but is still in broad use?
     *
     * @param string $msg text message for the entry
     *
     */
    public function addDeprecated($msg)
    {
        if ($this->activated) {
            // Deployment roots to strip, resolved once. Guarded so a deprecation raised
            // before mainfile.php finishes cannot turn into an "Undefined constant" fatal
            // of its own.
            $paths = [];
            foreach (['XOOPS_VAR_PATH', 'XOOPS_PATH', 'XOOPS_ROOT_PATH'] as $pathConstant) {
                if (defined($pathConstant)) {
                    $paths[] = constant($pathConstant);
                }
            }

            $backTrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
            $miniTrace = '<br> trace: ';
            foreach ($backTrace as $i => $trace) {
                // Check if 'file' and 'line' exist in the current trace step
                $file = $trace['file'] ?? '(unknown file)';
                $line = $trace['line'] ?? '(unknown line)';

                // Strip the deployment root BEFORE escaping. Doing it afterwards, on the
                // finished string, silently stops matching when an installation path
                // contains a character htmlspecialchars rewrites -- /var/www/AT&T/... is
                // escaped to AT&amp;T, the raw root no longer matches, and the full server
                // path is published in the debug panel.
                if ([] !== $paths) {
                    $file = str_replace($paths, '', (string) $file);
                }

                // Escaped as each value enters the markup. The string is stored
                // pre-rendered, mixing these values with the <br> separators, and
                // render.php emits it as raw HTML -- so escaping cannot be deferred to
                // the renderer without destroying the separators.
                $miniTrace .= htmlspecialchars((string) $file, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    . ':' . htmlspecialchars((string) $line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '<br>';
            }

            // $msg is escaped here, not in render.php. The array entry is a pre-rendered
            // HTML fragment -- caller text followed by the <br>-separated trace above --
            // so the renderer cannot tell the two apart and escaping there would either
            // miss the message or destroy the trace markup.
            $this->deprecated[] = htmlspecialchars((string) $msg, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . $miniTrace;
        }

        // Dispatched OUTSIDE the activated guard, matching addQuery/addBlock/addExtra.
        // activated gates the in-memory collectors that feed the in-page dump; a
        // registered logger writing to a file has nothing to do with that, and a
        // file-logging-only configuration switches the collectors off to save memory.
        //
        // Dispatched with the RAW message: a file or PSR-3 logger wants the text, not the
        // HTML entities the panel entry above needs.
        $this->log('warning', $msg, ['channel' => 'Deprecated']);
    }

    /**
     * Error handling callback (called by the zend engine)
     *
     * @param integer $errno
     * @param string  $errstr
     * @param string  $errfile
     * @param string  $errline
     * @param array|null $trace
     */
    public function handleError($errno, $errstr, $errfile, $errline, $trace = null, $exceptionClass = null)
    {
        if ($errno & error_reporting()) {
            // Sanitize to relative pathnames before storing or dispatching
            $errfile = $this->sanitizePath($errfile);

            if ($this->activated) {
                $this->errors[] = compact('errno', 'errstr', 'errfile', 'errline');
            }

            // Dispatch to registered loggers with appropriate PSR-3 level
            $levelMap = [
                E_USER_ERROR        => 'error',
                E_USER_WARNING      => 'warning',
                E_USER_NOTICE       => 'notice',
                E_USER_DEPRECATED   => 'notice',
                E_WARNING           => 'warning',
                E_NOTICE            => 'notice',
                E_DEPRECATED        => 'notice',
            ];
            $psrLevel = $levelMap[$errno] ?? 'error';
            $this->log($psrLevel, $errstr, [
                'channel' => 'messages',
                'errno'   => $errno,
                'errfile' => $errfile,
                'errline' => $errline,
                // Passed through so a logger can record where the error came from. Only
                // forwarded when a caller supplied one -- building a backtrace here for
                // every notice would cost more than the logging is worth, so a logger that
                // wants one and did not get one captures its own.
                'trace'   => $trace,
                // Set only by handleException(); lets a logger label the entry as an
                // uncaught exception rather than an ordinary error.
                'exception' => $exceptionClass,
            ]);
        }

        if ($errno == E_USER_ERROR) {
            $includeTrace = true;
            if (substr($errstr, 0, '8') === 'notrace:') {
                $includeTrace  = false;
                $errstr = substr($errstr, 8);
            }
            // The message and trace name files, classes and sometimes data. Only a
            // developer request sees them; everyone else gets the generic page. The
            // registered loggers above have already received the full detail.
            if (!$this->canSeeErrorDetail()) {
                $this->logHiddenFatal(
                    (string) $errstr,
                    (string) $errfile,
                    $errline,
                    is_string($exceptionClass) ? $exceptionClass : null
                );
                $errstr       = 'Internal server error';
                $includeTrace = false;
                // The panel lists the stored message too, and exit() below flushes it
                // through render(): debugLevel 0 or 1 would show it to this requester.
                $this->activated = false;
            }
            if (!headers_sent()) {
                http_response_code(500);
            }
            // Guarded: an E_USER_ERROR can be raised before the language files are loaded,
            // and an "Undefined constant" here would replace the real fatal with a useless
            // one. Fall back to the constant name's plain-English intent.
            $fatalMessage = defined('_XOOPS_FATAL_MESSAGE') ? _XOOPS_FATAL_MESSAGE : '%s';
            echo sprintf($fatalMessage, htmlspecialchars((string) $errstr, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
            if ($includeTrace) {
                $backtraceLabel = defined('_XOOPS_FATAL_BACKTRACE') ? _XOOPS_FATAL_BACKTRACE : 'Backtrace';
                // Escaped like every other value echoed here. It is a language constant
                // today, but translations are user-editable files.
                $backtraceLabel = htmlspecialchars((string) $backtraceLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                echo "<div style='color:#f0f0f0;background-color:#f0f0f0;'>" . $backtraceLabel . ':<br>';
                if ($trace === null && function_exists('debug_backtrace')) {
                    $trace = \debug_backtrace();
                    array_shift($trace);  // Remove the first element, which is this function itself
                }
                foreach ($trace as $step) {
                    if (isset($step['file'])) {
                        echo htmlspecialchars($this->sanitizePath($step['file']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                        // The line number is escaped too. Engine-generated traces give an
                        // int, but handleError() is public and $trace is untyped, so a
                        // caller can supply any string here.
                        echo ' (' . htmlspecialchars((string) ($step['line'] ?? '?'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ")\n<br>";
                    }
                }
                echo '</div>';
            }
            exit();
        }
    }

    /**
     * Exception handling callback.
     *
     * @param \Exception|\Throwable $e uncaught Exception or Error
     *
     * @return void
     */
    public function handleException($e)
    {
        if ($this->isThrowable($e)) {
            $msg = get_class($e) . ': ' . $this->sanitizePath($this->sanitizeDbMessage($e->getMessage()));
            // The class is forwarded so a logger can tell an uncaught exception from a
            // triggered error. Both arrive as E_USER_ERROR, and matching on the message
            // text would be guesswork.
            $this->handleError(E_USER_ERROR, $msg, $e->getFile(), $e->getLine(), $e->getTrace(), get_class($e));
        }
    }

    /**
     * Whether the current requester may receive the in-page debug output.
     *
     * The debugLevel rule from xoops_data/configs/xoopsconfig.php: 0 everyone, 1 members,
     * 2 (the default) administrators. Any other value, including one that is not a whole
     * number, is treated as 2. Before the site
     * configuration or the user is known the answer is no, so output flushed early in the
     * bootstrap never reaches a visitor the rule would have refused.
     *
     * common.php settles the answer once authentication is complete. From then on the
     * settled answer is returned, because $xoopsUserIsAdmin is later narrowed to the
     * current module's admin right, and render() runs at shutdown, when asking the
     * database again is not safe.
     *
     * @param bool $settle record this answer for the rest of the request
     *
     * @return bool
     */
    public function canReceiveDebugOutput(bool $settle = false): bool
    {
        if (null !== $this->audience) {
            return $this->audience;
        }
        $allowed = is_array($GLOBALS['xoopsConfig'] ?? null) && match (self::debugLevel()) {
            0       => true,
            1       => is_object($GLOBALS['xoopsUser'] ?? null),
            default => !empty($GLOBALS['xoopsUserIsAdmin']),
        };
        if ($settle) {
            $this->audience = $allowed;
        }

        return $allowed;
    }

    /**
     * The configured debugLevel: 0 everyone, 1 members, 2 administrators.
     *
     * Only 0 and 1 (as int or digit string) widen the audience; anything else, including
     * a missing setting, '' or a typo, is 2. A plain (int) cast would turn '' or a typo
     * into 0, "everyone". Shared by every check that decides who sees debug output
     * (logger panel, Smarty console, member handler).
     *
     * @return int 0, 1 or 2
     */
    public static function debugLevel(): int
    {
        $config = $GLOBALS['xoopsConfig'] ?? null;
        $raw    = is_array($config) ? ($config['debugLevel'] ?? null) : null;

        return match ($raw) {
            0, '0'  => 0,
            1, '1'  => 1,
            default => 2,
        };
    }

    /**
     * Whether the current requester may see a fatal error's message and backtrace.
     *
     * Debugging must be on and the requester must be a webmaster; see
     * xoops_isDeveloperRequest(). Anything that prevents the answer, including the helper
     * not being loaded yet or the check itself failing, counts as no.
     *
     * @return bool
     */
    protected function canSeeErrorDetail(): bool
    {
        if (!function_exists('xoops_isDeveloperRequest')) {
            return false;
        }
        try {
            return xoops_isDeveloperRequest();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Write a fatal error whose detail the requester does not get to the PHP error log.
     *
     * The requester sees only "Internal server error". The registered loggers have the
     * detail, but a site without debug.php registers none, so a missing PHP extension or
     * a database that is down left no trace anywhere. The PHP error log is the last
     * resort here on purpose: it needs no configuration, and it works before the
     * bootstrap has loaded anything a PSR-3 logger would need.
     *
     * It is written even when loggers are registered: log() cannot tell whether one of
     * them kept the entry (a failed write is swallowed there, and a collector such as
     * the debug bar keeps it for the request only).
     *
     * Only the message is cut. It is the one part without a natural bound; the file and
     * line that follow are short, and they are what an administrator needs to find the
     * place, so a cut over the whole entry would drop them from exactly the long ones.
     *
     * @param string      $message        the error message; handleError() has already removed
     *                                    a "notrace:" marker that opened it
     * @param string      $file           the file the error was raised in
     * @param int|string  $line           the line number
     * @param string|null $exceptionClass the class of the uncaught exception, as
     *                                    handleException() passes it; null for an error
     *
     * @return void
     */
    protected function logHiddenFatal(string $message, string $file, $line, ?string $exceptionClass = null): void
    {
        // handleException() puts the class name in front of the message, so the marker of
        // an exception follows that name. Only that exact prefix counts: the same text
        // anywhere else, or after another word, is part of the message and stays.
        if (null !== $exceptionClass && str_starts_with($message, $exceptionClass . ': notrace:')) {
            $message = $exceptionClass . ': ' . substr($message, strlen($exceptionClass) + 10);
        }
        // strlen() and substr(), not mb_*: mbstring may be the extension that is missing.
        if (strlen($message) > 2048) {
            $message = substr($message, 0, 2048) . ' [truncated]';
        }
        $entry = 'XOOPS fatal error: ' . $message . ' in ' . $file . ' on line ' . $line;
        // One error, one line: a message can carry text from a request, and a line break
        // in it would start what looks like a separate log entry.
        $entry = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $entry) ?? $entry;
        error_log($entry); // pre-commit: allow error_log
    }

    /**
     * Determine if an object implements Throwable
     *
     * @param mixed $e Expected to be an object related to Exception or Throwable
     *
     * @return bool true if related to Throwable or Exception, otherwise false
     */
    protected function isThrowable($e)
    {
        $type = interface_exists('\Throwable', false) ? '\Throwable' : '\Exception';
        return $e instanceof $type;
    }

    /**
     *
     * @access protected
     *
     * @param string $path
     *
     * @return mixed|string
     */
    public function sanitizePath($path)
    {
        $path = str_replace(['\\', XOOPS_ROOT_PATH, str_replace('\\', '/', realpath(XOOPS_ROOT_PATH))], ['/', '', ''], $path);

        return $path;
    }

    /**
     * sanitizeDbMessage
     * @access protected
     *
     * @param string $message
     *
     * @return string
     */
    protected function sanitizeDbMessage($message)
    {
        // Guarded: this runs from the exception handler, which must survive an error raised
        // BEFORE mainfile.php has defined the database constants. Unguarded, the handler
        // itself fataled on "Undefined constant XOOPS_DB_PREFIX" and masked the real error.
        if (defined('XOOPS_DB_PREFIX')) {
            $message = str_replace(XOOPS_DB_PREFIX . '_', '', $message);
        }
        if (defined('XOOPS_DB_NAME')) {
            $message = str_replace(XOOPS_DB_NAME . '.', '', $message);
        }

        return $message;
    }

    /**
     * Output buffering callback inserting logger dump in page output
     * @param $output
     * @return string
     */
    public function render($output)
    {
        if (!$this->activated) {
            return $output;
        }
        // Decided here, not only in common.php: that gate runs after the auth.success
        // preload event, and anything that exits before it still flushes this buffer.
        if (!$this->canReceiveDebugOutput()) {
            $this->renderingEnabled = $this->activated = false;

            return $output;
        }

        $log                    = $this->dump($this->usePopup ? 'popup' : '');
        $this->renderingEnabled = $this->activated = false;
        $pattern                = '<!--{xo-logger-output}-->';
        $pos                    = strpos($output, $pattern);
        if ($pos !== false) {
            return substr($output, 0, $pos) . $log . substr($output, $pos + strlen($pattern));
        } else {
            return $output . $log;
        }
    }

    /**
     * *#@+
     *
     * @protected
     * @param string $mode
     * @return
     */
    public function dump($mode = '')
    {
        include XOOPS_ROOT_PATH . '/class/logger/render.php';

        return $ret;
    }

    /**
     * get the current execution time of a timer
     *
     * @param  string $name  name of the counter
     * @param  bool   $unset removes counter from global log
     * @return float  current execution time of the counter
     */
    public function dumpTime($name = 'XOOPS', $unset = false)
    {
        if (!$this->activated) {
            return null;
        }

        if (!isset($this->logstart[$name])) {
            return 0;
        }
        $stop  = $this->logend[$name] ?? $this->microtime();
        $start = $this->logstart[$name];

        if ($unset) {
            unset($this->logstart[$name]);
        }

        return $stop - $start;
    }

    /**
     * XoopsLogger::triggerError()
     *
     * @deprecated
     * @param  int     $errkey
     * @param  string  $errStr
     * @param  string  $errFile
     * @param  string  $errLine
     * @param  int $errNo
     * @return void
     */
    public function triggerError($errkey = 0, $errStr = '', $errFile = '', $errLine = '', $errNo = 0)
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . '  is deprecated since XOOPS 2.5.4');

        if (!empty($errStr)) {
            $errStr = sprintf($errStr, $errkey);
        }
        $errFile = $this->sanitizePath($errFile);
        $this->handleError($errNo, $errStr, $errFile, $errLine);
    }

    /**
     * *#@+
     *
     * @deprecated
     */
    public function dumpAll()
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . '  is deprecated since XOOPS 2.5.4, please use \'$xoopsLogger->dump(\'\');\' instead.');

        return $this->dump('');
    }

    /**
     * dumpBlocks @deprecated
     *
     * @return dump
     */
    public function dumpBlocks()
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . '  is deprecated since XOOPS 2.5.4, please use \'$xoopsLogger->dump(\'blocks\');\' instead.');

        return $this->dump('blocks');
    }

    /**
     * dumpExtra @deprecated
     *
     * @return dump
     */
    public function dumpExtra()
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . '  is deprecated since XOOPS 2.5.4, please use \'$xoopsLogger->dump(\'extra\');\' instead.');

        return $this->dump('extra');
    }

    /**
     * dump Queries @deprecated
     *
     * @return mixed
     */
    public function dumpQueries()
    {
        $GLOBALS['xoopsLogger']->addDeprecated(__METHOD__ . '  is deprecated since XOOPS 2.5.4, please use \'$xoopsLogger->dump(\'queries\');\' instead.');

        return $this->dump('queries');
    }
    /**
     * *#@-
     */
}

/**
 * PHP Error handler
 *
 * NB: You're not supposed to call this function directly, if you don't understand why, then
 * you'd better spend some time reading your PHP manual before you hurt somebody
 *
 * @internal Using a function and not calling the handler method directly because of old PHP versions
 * set_error_handler() have problems with the array( obj,methodname ) syntax
 * @param       $errNo
 * @param       $errStr
 * @param       $errFile
 * @param       $errLine
 * @param  null $errContext
 * @return bool
 */
function XoopsErrorHandler_HandleError($errNo, $errStr, $errFile, $errLine, $errContext = null)
{
    /*
    // We don't want every error to come through this will help speed things up'
    if ($errNo == '2048') {
        return true;
    }
    // XOOPS should always be STRICT compliant thus the above lines makes no sense and will be removed! -- Added by Taiwen Jiang
    */
    $logger = XoopsLogger::getInstance();
    $logger->handleError($errNo, $errStr, $errFile, $errLine, $errContext);
    return null;
}
