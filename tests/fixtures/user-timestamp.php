<?php

// The real function lives in include/functions.php, which is not loaded in the test bootstrap.
if (!function_exists('xoops_getUserTimestamp')) {
    function xoops_getUserTimestamp($time, $timeoffset = '')
    {
        return (int) $time;
    }
}
