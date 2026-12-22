<?php

// Isolated request runner; never bootstrap mainfile.php from the development site.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$site = realpath($argv[1]);
$temporary = str_replace('\\', '/', realpath(sys_get_temp_dir())) . '/xoops-installer-pack-test-';
if ($site === false || !str_starts_with(str_replace('\\', '/', $site), $temporary) || is_file($site . '/mainfile.php')) {
    exit(2);
}
chdir($site . '/install');
$_POST = json_decode($argv[2], true, flags: JSON_THROW_ON_ERROR);
$_COOKIE = [];
$_SERVER['REQUEST_METHOD'] = $_POST === [] ? 'GET' : 'POST';
$_SERVER['PHP_SELF'] = '/install/page_langselect.php';
$_SERVER['REQUEST_URI'] = '/install/page_langselect.php';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SERVER_NAME'] = 'localhost';
session_save_path(dirname($site) . '/sessions');
session_id('installer-test');
session_start();
$_SESSION = ['language_pack_token' => str_repeat('a', 64), 'settings' => ['sentinel' => 'preserved']];
session_write_close();
register_shutdown_function(static function (): void {
    echo "\n__STATE__", json_encode(['status' => http_response_code(), 'session' => $_SESSION]);
});
include $site . '/install/page_langselect.php';
