<?php
/**
 * Seed failure report: the process ID and the full stack trace of a failed seed run
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package   core
 * @since     2.7.5
 */
declare(strict_types=1);

// Included by the seed scripts, which run as command-line children whose standard output
// and standard error both go to the test's seed.log. On failure, XOOPS's exception handler
// prints the "Internal server error" page and logs only the last message, so this writes
// the process ID and every stack trace to standard error instead.
//
// Returns the exception handler. The seed sets it here and sets it again after
// `new Db_manager()`, which installs XoopsLogger's handler in its place.
$report = static function (\Throwable $e): void {
    $text = sprintf("Seed failed in process %d:\n", getmypid());
    for ($t = $e; null !== $t; $t = $t->getPrevious()) {
        $text .= sprintf("%s: %s in %s:%d\nStack trace:\n%s\n", get_class($t), $t->getMessage(), $t->getFile(), $t->getLine(), $t->getTraceAsString());
    }
    // A failed connect leaves a closed mysqli object: the next query throws "mysqli object
    // is already closed", which does not say why the connect failed. This does.
    $connectError = function_exists('mysqli_connect_error') ? mysqli_connect_error() : null;
    if (null !== $connectError) {
        $text .= sprintf("Last MySQL connect error in this process: (%d) %s\n", mysqli_connect_errno(), $connectError);
    }
    fwrite(STDERR, $text);
    exit(1);
};
set_exception_handler($report);
// A fatal error that is not an exception (memory, compile) has no stack trace to give.
register_shutdown_function(static function (): void {
    $error = error_get_last();
    if (null !== $error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        fwrite(STDERR, sprintf("Seed failed in process %d: %s in %s:%d (fatal error, no stack trace)\n", getmypid(), $error['message'], $error['file'], $error['line']));
    }
});

return $report;
