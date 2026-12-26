<?php
/**
 * image.php category permissions over HTTP against an installed, seeded site
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Tests
 * @package   core
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 * @since     2.7.5
 */
/** image.php?id= serves an image only to visitors whose groups may see its category. */
declare(strict_types=1);

if (!getenv('XOOPS_2FA_TEST_DATABASE')) {
    echo "SKIP: set XOOPS_2FA_TEST_DATABASE to an explicitly disposable database.\n";
    exit(0);
}
require dirname(__DIR__) . '/site/InstalledSite.php';

const IMAGE_MEMBER   = 'smokemember';
const IMAGE_PASSWORD = 'member-password-only';

/**
 * @throws RuntimeException when the condition is false
 */
function imgtCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/**
 * A small PNG of one color: each seeded image has its own bytes.
 */
function imgtPng(int $red, int $green, int $blue): string
{
    $canvas = imagecreatetruecolor(4, 4);
    imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, $red, $green, $blue));
    ob_start();
    imagepng($canvas);

    return (string) ob_get_clean();
}

/**
 * The color of one pixel as "red,green,blue,alpha"; the alpha of a transparent pixel is 127.
 */
function imgtPixel(string $image, int $x, int $y): string
{
    $canvas = imagecreatefromstring($image);
    imgtCheck($canvas instanceof GdImage, 'The answer is not an image');

    return implode(',', imagecolorsforindex($canvas, (int) imagecolorat($canvas, $x, $y)));
}

/**
 * Adds an image category, the groups that may read it, and one image stored in the database.
 *
 * @param list<int> $readGroups
 *
 * @return int the image id
 */
function imgtSeed(InstalledSite $site, string $name, array $readGroups, string $png): int
{
    $db = $site->db();
    $db->execute_query("INSERT INTO `{$site->prefix}_imagecategory` (imgcat_name, imgcat_maxsize, imgcat_maxwidth, imgcat_maxheight, imgcat_display, imgcat_weight, imgcat_type, imgcat_storetype) VALUES (?, 50000, 120, 120, 1, 0, 'C', 'db')", [$name]);
    $category = (int) $db->insert_id;
    foreach ($readGroups as $group) {
        $db->execute_query("INSERT INTO `{$site->prefix}_group_permission` (gperm_groupid, gperm_itemid, gperm_modid, gperm_name) VALUES (?, ?, 1, 'imgcat_read')", [$group, $category]);
    }
    $db->execute_query("INSERT INTO `{$site->prefix}_image` (image_name, image_nicename, image_mimetype, image_created, image_display, image_weight, imgcat_id) VALUES (?, ?, 'image/png', ?, 1, 0, ?)", [strtolower($name) . '.png', $name, time() - 60, $category]);
    $image = (int) $db->insert_id;
    $db->execute_query("INSERT INTO `{$site->prefix}_imagebody` (image_id, image_body) VALUES (?, ?)", [$image, $png]);

    return $image;
}

/**
 * Sets one general preference, as Admin -> Preferences would.
 */
function imgtConfig(InstalledSite $site, string $name, string $value): void
{
    $site->db()->execute_query("UPDATE `{$site->prefix}_config` SET conf_value=? WHERE conf_name=? AND conf_modid=0", [$value, $name]);
}

/**
 * A GET with extra request headers, for what request() does not send.
 *
 * @param list<string> $headers
 *
 * @return array{headers:string, body:string}
 */
function imgtRaw(InstalledSite $site, string $path, array $jar, array $headers): array
{
    $headers[] = 'Connection: close';
    if ($jar !== []) {
        $headers[] = 'Cookie: ' . implode('; ', array_map(static fn ($k, $v) => $k . '=' . $v, array_keys($jar), $jar));
    }
    $stream = fopen($site->url . $path, 'r', false, stream_context_create(['http' => ['header' => implode("\r\n", $headers), 'ignore_errors' => true, 'timeout' => 20]]));
    imgtCheck(is_resource($stream), 'HTTP request failed: ' . $path);
    $lines = stream_get_meta_data($stream)['wrapper_data'];
    $body  = (string) stream_get_contents($stream);
    fclose($stream);

    return ['headers' => implode("\n", (array) $lines), 'body' => $body];
}

/**
 * The value of a response header, or '' when it is absent.
 */
function imgtHeader(string $headers, string $name): string
{
    return preg_match('/^' . preg_quote($name, '/') . ':\s*(.*)$/mi', $headers, $match) === 1 ? trim($match[1]) : '';
}

/**
 * @throws RuntimeException when the server logged errors since the last call
 */
function imgtQuiet(InstalledSite $site, string $step): void
{
    $problems = $site->newProblems();
    imgtCheck($problems === [], "PHP errors after $step:\n" . implode("\n", $problems));
}

$status = 0;
$site = new InstalledSite('images');
try {
    // Errors are recorded, so each step can require a quiet log. The
    // configuration directories a shipped install has are created first, and
    // the blank image a refusal sends is copied (the fixture copies code only).
    $site->start([], true);
    mkdir($site->temp . '/data/configs/textsanitizer', 0700);
    mkdir($site->temp . '/data/configs/captcha', 0700);
    imgtCheck(copy($site->source . '/uploads/blank.gif', $site->docroot . '/uploads/blank.gif'), 'Cannot copy uploads/blank.gif');
    $db    = $site->db();
    $blank = (string) file_get_contents($site->docroot . '/uploads/blank.gif');
    imgtCheck($blank !== '', 'uploads/blank.gif is empty');
    $public  = imgtPng(200, 30, 30);
    $members = imgtPng(30, 200, 30);
    $hidden  = imgtPng(30, 30, 200);
    $publicId  = imgtSeed($site, 'Public', [1, 2, 3], $public);
    $membersId = imgtSeed($site, 'Members', [1, 2], $members);
    $hiddenId  = imgtSeed($site, 'Hidden', [], $hidden);
    // Members may upload to this category but not read it.
    $uploadsId = imgtSeed($site, 'Uploads', [], imgtPng(90, 90, 90));
    $db->execute_query("INSERT INTO `{$site->prefix}_group_permission` (gperm_groupid, gperm_itemid, gperm_modid, gperm_name) SELECT 2, imgcat_id, 1, 'imgcat_write' FROM `{$site->prefix}_image` WHERE image_id=?", [$uploadsId]);
    $db->execute_query("INSERT INTO `{$site->prefix}_users` (uname, name, email, pass, level, user_regdate, user_avatar, theme, timezone_offset, notify_method, notify_mode) VALUES (?, 'Member', 'member@example.invalid', ?, 1, ?, 'blank.gif', '', 0.0, 1, 0)", [IMAGE_MEMBER, password_hash(IMAGE_PASSWORD, PASSWORD_DEFAULT), time()]);
    $db->execute_query("INSERT INTO `{$site->prefix}_groups_users_link` (groupid, uid) VALUES (2, ?)", [(int) $db->insert_id]);

    $visitor = [];
    $page = $site->request("/image.php?id=$publicId", $visitor);
    imgtCheck($page['status'] === 200 && $page['body'] === $public, 'A visitor did not get the image of a category every group may read');
    imgtCheck(imgtHeader($page['headers'], 'Cache-Control') === 'private, max-age=31536000', 'A public image is not kept by the browser alone: ' . imgtHeader($page['headers'], 'Cache-Control'));
    imgtCheck(imgtHeader($page['headers'], 'Pragma') === '', 'The session no-cache Pragma was left on a cacheable image');
    foreach ([$membersId, $hiddenId] as $id) {
        imgtCheck($site->request("/image.php?id=$id", $visitor)['body'] === $blank, "A visitor got image $id of a category Anonymous may not read");
        imgtCheck($site->request("/image.php?id=$id&width=2", $visitor)['body'] === $blank, "A visitor got a resized copy of image $id");
    }
    // A refusal, or an id that selects no image, is kept by no cache.
    foreach (["/image.php?id=$membersId", '/image.php?id=999999'] as $path) {
        $page = $site->request($path, $visitor);
        imgtCheck($page['body'] === $blank && imgtHeader($page['headers'], 'Cache-Control') === 'private, no-store', "The blank image for $path may be kept: " . imgtHeader($page['headers'], 'Cache-Control'));
    }
    $page = $site->request("/image.php?id=$publicId&width=2", $visitor);
    imgtCheck($page['status'] === 200 && imgtHeader($page['headers'], 'Content-Type') === 'image/png', 'A visitor did not get a resized public image');
    imgtCheck(imgtHeader($page['headers'], 'Cache-Control') === 'private, max-age=31536000', 'A resized public image is not kept by the browser alone: ' . imgtHeader($page['headers'], 'Cache-Control'));
    imgtCheck(imgtPixel($page['body'], 0, 0) === '200,30,30,0', 'A resized PNG lost its color: ' . imgtPixel($page['body'], 0, 0));
    // A red square on a transparent, and on a white background: both backgrounds stay as they are.
    foreach (['transparent' => 127, 'white' => 0] as $name => $alpha) {
        $canvas = imagecreatetruecolor(80, 80);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefilledrectangle($canvas, 0, 0, 79, 79, (int) imagecolorallocatealpha($canvas, 255, 255, 255, $alpha));
        imagefilledrectangle($canvas, 30, 30, 49, 49, (int) imagecolorallocate($canvas, 200, 30, 30));
        imagepng($canvas, $site->docroot . "/uploads/$name.png");
        $page = $site->request("/image.php?src=/uploads/$name.png&width=40", $visitor);
        imgtCheck(array_slice((array) getimagesizefromstring($page['body']), 0, 2) === [40, 40], "The copy of $name.png has the wrong size");
        $corner = imgtPixel($page['body'], 2, 2);
        $seen   = [127 === $alpha ? explode(',', $corner)[3] : $corner, imgtPixel($page['body'], 20, 20)];
        imgtCheck($seen === [127 === $alpha ? '127' : '255,255,255,0', '200,30,30,0'], "The resized copy of a PNG with a $name background is wrong: " . implode(' | ', $seen));
    }
    imgtQuiet($site, 'visitor requests');
    echo "PASS: a visitor gets images of categories Anonymous may read, and a blank image for the others\n";

    $member = [];
    $site->request('/user.php', $member, ['op' => 'login', 'uname' => IMAGE_MEMBER, 'pass' => IMAGE_PASSWORD]);
    imgtCheck((int) ($site->session($member)['xoopsUserId'] ?? 0) > 0, 'The member sign-in failed');
    $page = $site->request("/image.php?id=$membersId", $member);
    imgtCheck($page['body'] === $members, 'A member did not get the image of a members-only category');
    imgtCheck(imgtHeader($page['headers'], 'Cache-Control') === 'private, no-cache', 'A members-only image may be reused without a new check: ' . imgtHeader($page['headers'], 'Cache-Control'));
    $page = $site->request("/image.php?id=$membersId&nocache=1", $member);
    imgtCheck($page['body'] === $members && imgtHeader($page['headers'], 'Cache-Control') === 'private, no-store', 'A members-only image asked for without cache is not private: ' . imgtHeader($page['headers'], 'Cache-Control'));
    $page = $site->request("/image.php?id=$membersId&width=2&nocache=1", $member);
    imgtCheck($page['status'] === 200 && imgtHeader($page['headers'], 'Content-Type') === 'image/png', 'A member did not get a resized members-only image');
    imgtCheck(imgtHeader($page['headers'], 'Cache-Control') === 'private, no-store', 'A resized members-only image asked for without cache is not private: ' . imgtHeader($page['headers'], 'Cache-Control'));
    // The browser's copy is confirmed only to a visitor who may still see it.
    $page = $site->request("/image.php?id=$membersId", $member);
    $etag = imgtHeader($page['headers'], 'ETag');
    imgtCheck($etag !== '', 'A members-only image was sent without an ETag');
    $raw = imgtRaw($site, "/image.php?id=$membersId", $member, ['If-None-Match: ' . $etag]);
    imgtCheck(str_contains(strtok($raw['headers'], "\n"), ' 304 '), 'A member revalidating an unchanged image did not get 304: ' . strtok($raw['headers'], "\n"));
    $raw = imgtRaw($site, "/image.php?id=$membersId", [], ['If-None-Match: ' . $etag]);
    imgtCheck(str_contains(strtok($raw['headers'], "\n"), ' 200 ') && $raw['body'] === $blank, 'A visitor revalidating a members-only image was told to reuse it: ' . strtok($raw['headers'], "\n"));
    imgtCheck($site->request("/image.php?id=$hiddenId", $member)['body'] === $blank, 'A member got the image of a category no group may read');
    imgtCheck($site->request("/image.php?id=$uploadsId", $member)['body'] === $blank, 'A member got the image of a category they may write but not read');
    imgtQuiet($site, 'member requests');
    echo "PASS: a signed-in member gets members-only images, and not those no group may read\n";

    $admin = [];
    $site->request('/user.php', $admin, ['op' => 'login', 'uname' => 'smokeadmin', 'pass' => 'test-password-only']);
    imgtCheck($site->request("/image.php?id=$hiddenId", $admin)['body'] === $hidden, 'A webmaster did not get the image of a category no group may read');
    imgtConfig($site, 'debug_mode', '1');
    imgtCheck($site->request("/image.php?id=$hiddenId", $admin)['body'] === $hidden, 'Debug output was added to an image served to a webmaster in debug mode');
    imgtConfig($site, 'debug_mode', '0');
    imgtConfig($site, 'gzip_compression', '1');
    $raw = imgtRaw($site, '/user.php', [], ['Accept-Encoding: gzip']);
    imgtCheck(imgtHeader($raw['headers'], 'Content-Encoding') === 'gzip', 'The compression preference did not take effect on a page, so the image check below proves nothing');
    $raw = imgtRaw($site, "/image.php?id=$publicId", [], ['Accept-Encoding: gzip']);
    imgtCheck($raw['body'] === $public && imgtHeader($raw['headers'], 'Content-Encoding') === '', 'Compression was applied to, or announced for, an image served by id');
    imgtCheck(imgtHeader($raw['headers'], 'Content-Length') === (string) strlen($public), 'Content-Length does not match the image sent');
    imgtConfig($site, 'gzip_compression', '0');
    imgtQuiet($site, 'webmaster, debug and compression requests');
    echo "PASS: a webmaster gets every image, unchanged in debug mode and with compression on\n";

    // A fresh jar: with the visitor's cookie, a resumed session would send no new cookie.
    $fresh = [];
    $page = $site->request('/image.php?src=/uploads/blank.gif', $fresh);
    imgtCheck($page['body'] === $blank && $page['cookies'] === [], 'A plain file request started a session or did not return the file');
    $fresh = [];
    $page  = $site->request('/image.php?src=/uploads/blank.gif&width=2&nocache=1', $fresh);
    imgtCheck($page['status'] === 200 && $page['cookies'] === [], 'A resized plain file failed or started a session');
    imgtCheck(imgtHeader($page['headers'], 'Cache-Control') === 'private, no-store', 'A resized plain file asked for without cache may be kept: ' . imgtHeader($page['headers'], 'Cache-Control'));
    imgtQuiet($site, 'plain file request');
    $fresh = [];
    $page  = $site->request('/image.php?id=abc&src=/uploads/blank.gif', $fresh);
    imgtCheck($page['body'] === $blank && $page['cookies'] === [], 'An id that selects no image started a session for a plain file');
    imgtQuiet($site, 'plain file request with an id that selects nothing');
    echo "PASS: a plain file (?src=) is served without a session\n";
} catch (Throwable $e) {
    $status = 1;
    fwrite(STDERR, $e->getMessage() . "\n");
    fwrite(STDERR, substr($site->serverLog(), -6000));
} finally {
    $site->stop();
}
exit($status);
