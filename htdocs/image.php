<?php
/**
 * XOOPS image access/edit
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
 * @package             core
 * @since               2.5.7
 * @author              luciorota <lucio.rota@gmail.com>, Joe Lencioni <joe@shiftingpixel.com>
 *
 * Enhanced image access/edit
 * This enhanced version is very useful in many cases, for example when you need the
 * smallest version of an image. This script uses Xoops cache to minimize server load.
 *
 *
 * Parameters need to be passed in through the URL's query string:
 * @param int      id             Xoops image id;
 * @param string   url            relative to XOOPS_ROOT_PATH, path of local image starting with "/"
 *                                 (e.g. /images/toast.jpg);
 * @param string   src            relative to XOOPS_ROOT_PATH, path of local image starting with "/"
 * @param int      width          (optional) maximum width of final image in pixels (e.g. 700);
 * @param int      height         (optional) maximum height of final image in pixels (e.g. 700);
 * @param string   color          (optional) background hex color for filling transparent PNGs (e.g. 900 or 16a942);
 * @param string   cropratio      (optional) ratio of width to height to crop final image (e.g. 1:1 or 3:2);
 * @param boolean  nocache        (optional) don't read image from the cache;
 * @param boolean  noservercache  (optional) don't read image from the server cache;
 * @param boolean  nobrowsercache (optional) don't read image from the browser cache;
 * @param int      quality        (optional, 0-100, default: 90) quality of output image;
 * @param mixed    filter         (optional, imagefilter 2nd, 3rd, 4th, 5th arguments, more info on php.net manual)
 *                                 a filter or an array of filters;
 * @param int      radius         (optional, 1, 2, 3 or 4 integer values, CW) round corner radius
 * @param float    angle          (optional), rotation angle)
 *
 */

use Xmf\Request;

/* @example         image.php
 * Resizing a JPEG:
 * <img src="/image.php?url=image-name.jpg&width=100&height=100" alt="Don't forget your alt text" />
 * Resizing and cropping a JPEG into a square:
 * <img src="/image.php?url=image-name.jpg?width=100&height=100&cropratio=1:1" alt="Don't forget your alt text" />
 * Matting a PNG with #990000:
 * <img src="/image.php?url=image-name.png?color=900&image=/path/to/image.png" alt="Don't forget your alt text" />
 * Apply a filter:
 * <img src="/image.php?url=/path/to/image.png&filter=IMG_FILTER_COLORIZE,128,60,256" alt="Don't forget the alt text" />
 * Apply more filters (array) :
 * <img src="/image.php?url=/path/to/image.png&filter[]=IMG_FILTER_GRAYSCALE&filter[]=IMG_FILTER_COLORIZE,128,60,256" />
 * Round the image corners:
 * All corners with same radius:
 * <img src="/image.php?url=/path/to/image.png&radius=20" alt="Don't forget your alt text" />
 * Left and right corners with different radius (20 for left corners and 40 for right corners)
 * <img src="/image.php?url=/path/to/image.png&radius=20,40" alt="Don't forget your alt text" />
 * 4 corners, 4 radius, clockwise order
 * <img src="/image.php?url=/path/to/image.png&radius=20,40,0,10" alt="Don't forget your alt text" />
 *
 */
define('MEMORY_TO_ALLOCATE', '100M');
define('DEFAULT_IMAGE_QUALITY', 90);
define('DEFAULT_BACKGROUND_COLOR', '000000');
define('ONLY_LOCAL_IMAGES', true);
define('ENABLE_IMAGEFILTER', true); // Set to false to avoid excessive server load
define('MAX_IMAGE_FILTERS', 8); // Each filter walks the whole destination canvas once
define('ENABLE_ROUNDCORNER', true); // Set to false to avoid excessive server load
define('ENABLE_IMAGEROTATE', true); // Set to false to avoid excessive server load
if (function_exists('mb_http_output')) {
    mb_http_output('pass');
}

// A XOOPS image (?id=) is served only to visitors whose groups may see its
// category, so that request loads the session and the signed-in user; a plain
// file (?url= or ?src=) keeps the light bootstrap. The id is read once, the way
// Request::getInt() reads it (the first integer run), and only a positive one
// selects a XOOPS image, so the bootstrap, the source and the cache key agree.
// Xmf\Request is not loaded before mainfile.php; filter_input() gives false for an array.
$requestedImageId = 0;
$rawImageId       = filter_input(INPUT_GET, 'id');
if (is_string($rawImageId) && preg_match('/-?\d+/', $rawImageId, $idMatch) === 1) {
    $requestedImageId = max(0, (int) $idMatch[0]);
}
$loadVisitor = $requestedImageId > 0;
if (!$loadVisitor) {
    $xoopsOption['nocommon'] = true;
} else {
    // Every image of a page is a request of its own: keep them out of
    // Protector's flood and crawler counts, as before image.php loaded the
    // session. Protector's other checks still run.
    define('PROTECTOR_SKIP_DOS_CHECK', 1);
}
require_once __DIR__ . '/mainfile.php';

include_once __DIR__ . '/include/defines.php';
include_once __DIR__ . '/include/functions.php';
include_once __DIR__ . '/include/version.php';
include_once __DIR__ . '/kernel/object.php';
include_once __DIR__ . '/class/xoopsload.php';
include_once __DIR__ . '/class/preload.php';
include_once __DIR__ . '/class/module.textsanitizer.php';
include_once __DIR__ . '/class/database/databasefactory.php';
require_once __DIR__ . '/class/criteria.php';
XoopsLoad::load('xoopslogger');
$xoopsLogger = XoopsLogger::getInstance();
$xoopsLogger->startTime();
error_reporting(0);
if ($loadVisitor) {
    // The response is image bytes: no debug output appended by the logger,
    // and no output buffer (logger, gzip, Protector) wrapped around them.
    $xoopsLogger->activated = false;
    while (ob_get_level() > 0 && ob_end_clean()) {
        // discard
    }
    // Until the visitor may see the image, nothing keeps the response (not
    // whatever session.cache_limiter sent, which may be "public").
    header('Cache-Control: private, no-store');
}
$cacheControl = 'max-age=31536000';

/**
 * @param $etag
 * @param $lastModified
 * @return null
 */
function doConditionalGet($etag, $lastModified)
{
    header("Last-Modified: $lastModified");
    header("ETag: \"{$etag}\"");
    $ifNoneMatch = isset($_SERVER['HTTP_IF_NONE_MATCH']) ? stripslashes($_SERVER['HTTP_IF_NONE_MATCH']) : false;
    $ifModifiedSince = isset($_SERVER['HTTP_IF_MODIFIED_SINCE'])
        ? stripslashes($_SERVER['HTTP_IF_MODIFIED_SINCE']) : false;
    if (!$ifModifiedSince && !$ifNoneMatch) {
        return null;
    }
    if ($ifNoneMatch && $ifNoneMatch != $etag && $ifNoneMatch != '"' . $etag . '"') {
        return null;
    } // etag is there but doesn't match
    if ($ifModifiedSince && $ifModifiedSince != $lastModified) {
        return null;
    } // if-modified-since is there but doesn't match
    // Nothing has changed since their last request - serve a 304 and exit
    header('HTTP/1.1 304 Not Modified');
    exit();
}

/**
 * ref: http://www.tricksofit.com/2014/08/round-corners-on-image-using-php-and-gd-library
 *
 * @param resource $sourceImage GD Image resource
 * @param int[]    $radii       array(top left, top right, bottom left, bottom right) of pixel radius
 *                               for each corner. A 0 disables rounding on a corner.
 *
 * @return resource|\GdImage
 */
function imageCreateCorners($sourceImage, $radii)
{
    $q = 2; // quality - improve alpha blending by using larger (*$q) image size

    // find a unique color
    $tryCounter = 0;
    do {
        if (++$tryCounter > 255) {
            $r = 2;
            $g = 254;
            $b = 0;
            break;
        }
        $r = random_int(0, 255);
        $g = random_int(0, 255);
        $b = random_int(0, 255);
    } while (imagecolorexact($sourceImage, $r, $g, $b) < 0);

    $imageWidth = imagesx($sourceImage);
    $imageHeight = imagesy($sourceImage);

    $workingWidth = $imageWidth * $q;
    $workingHeight = $imageHeight * $q;

    $workingImage = imagecreatetruecolor($workingWidth, $workingHeight);
    $alphaColor = imagecolorallocatealpha($workingImage, $r, $g, $b, 127);
    imagealphablending($workingImage, false);
    imagesavealpha($workingImage, true);
    imagefilledrectangle($workingImage, 0, 0, $workingWidth, $workingHeight, $alphaColor);

    imagefill($workingImage, 0, 0, $alphaColor);
    imagecopyresampled($workingImage, $sourceImage, 0, 0, 0, 0, $workingWidth, $workingHeight, $imageWidth, $imageHeight);
    if (0 < ($radius = $radii[0] * $q)) { // left top
        imagearc($workingImage, $radius - 1, $radius - 1, $radius * 2, $radius * 2, 180, 270, $alphaColor);
        imagefilltoborder($workingImage, 0, 0, $alphaColor, $alphaColor);
    }
    if (0 < ($radius = $radii[1] * $q)) { // right top
        imagearc($workingImage, $workingWidth - $radius, $radius - 1, $radius * 2, $radius * 2, 270, 0, $alphaColor);
        imagefilltoborder($workingImage, $workingWidth - 1, 0, $alphaColor, $alphaColor);
    }
    if (0 < ($radius = $radii[2] * $q)) { // left bottom
        imagearc($workingImage, $radius - 1, $workingHeight - $radius, $radius * 2, $radius * 2, 90, 180, $alphaColor);
        imagefilltoborder($workingImage, 0, $workingHeight - 1, $alphaColor, $alphaColor);
    }
    if (0 < ($radius = $radii[3] * $q)) { // right bottom
        imagearc($workingImage, $workingWidth - $radius, $workingHeight - $radius, $radius * 2, $radius * 2, 0, 90, $alphaColor);
        imagefilltoborder($workingImage, $workingWidth - 1, $workingHeight - 1, $alphaColor, $alphaColor);
    }
    imagealphablending($workingImage, true);
    imagecolortransparent($workingImage, $alphaColor);

    // scale back down to original size
    $destinationImage = imagecreatetruecolor($imageWidth, $imageHeight);
    imagealphablending($destinationImage, false);
    imagesavealpha($destinationImage, true);
    imagefilledrectangle($destinationImage, 0, 0, $imageWidth, $imageHeight, $alphaColor);
    imagecopyresampled($destinationImage, $workingImage, 0, 0, 0, 0, $imageWidth, $imageHeight, $workingWidth, $workingHeight);

    // GdImage frees itself when the last reference goes away (PHP 8.0+);
    // imagedestroy() is a no-op there and deprecated in PHP 8.5.
    unset($workingImage);

    return $destinationImage;
}

/**
 * @param $orig
 * @param $final
 *
 * @return mixed
 */
function findSharp($orig, $final)
{
    // Function from Ryan Rud (http://adryrun.com)
    $final *= (750.0 / $orig);
    $a = 52;
    $b = -0.27810650887573124;
    $c = .00047337278106508946;
    $result = $a + $b * $final + $c * $final * $final;

    return max(round($result), 0);
}

/**
 * Issue a generic 404 for invalid requests and terminate the request.
 *
 * Many different issues end up here, so message is generic 404. This keeps us from leaking info by probing
 */
function exitInvalidRequest()
{
    http_response_code(404);
    exit();
}

/**
 * Send the blank placeholder image and terminate the request.
 */
function exitBlankImage()
{
    header('Content-type: image/gif');
    header('X-Content-Type-Options: nosniff');
    readfile(XOOPS_UPLOAD_PATH . '/blank.gif');
    exit();
}

/**
 * Cache key of an edited image: the recognised request parameters only, in a
 * fixed order, so a query string with extra or reordered parameters shares the
 * entry instead of writing a new one.
 *
 * @param array<string, mixed> $query         GET parameters
 * @param string               $imageFilename name of the source image
 *
 * @return string cache key
 */
function imageCacheKey(array $query, string $imageFilename): string
{
    $known  = ['id', 'url', 'src', 'width', 'height', 'color', 'filter', 'radius', 'angle', 'cropratio', 'quality'];
    $params = \Xoops\Helpers\Utility\Arr::only($query, $known);
    // Only the source selector in use counts: id wins over url, url over src.
    // The id is read the way Request::getInt() reads it: the first integer run.
    preg_match('/-?\d+/', is_scalar($params['id'] ?? null) ? (string) $params['id'] : '', $idDigits);
    if (($idDigits[0] ?? 0) > 0) {
        $params['id'] = (int) $idDigits[0];
        unset($params['url'], $params['src']);
    } else {
        // An id that selects nothing ("0", non-numeric) does not vary the key.
        unset($params['id']);
        if (!empty($params['url'])) {
            unset($params['src']);
        }
    }
    if (isset($params['filter'])) {
        $params['filter'] = array_slice((array) $params['filter'], 0, MAX_IMAGE_FILTERS);
    }
    ksort($params);

    return 'editedimage_' . md5(serialize($params)) . '_' . $imageFilename;
}

/**
 * check local image url for possible issues
 *
 * @param string $imageUrl url to local image starting at site root with a '/'
 *
 * @return bool true if name is acceptable, exit if not
 */
function imageFilenameCheck($imageUrl)
{
    if ($imageUrl[0] !== '/') { // must start with slash
        exitInvalidRequest();
    }

    if ($imageUrl === '/') { // can't be empty
        exitInvalidRequest();
    }

    if (preg_match('/(\.\.|<|>|\:|[[:cntrl:]])/', $imageUrl)) { // no "..", "<", ">", ":" or controls
        exitInvalidRequest();
    }

    $fullPath = XOOPS_ROOT_PATH . $imageUrl;
    if (strpos($fullPath, XOOPS_VAR_PATH) === 0) { // no access to data (shouldn't be in root, but...)
        exitInvalidRequest();
    }
    if (strpos($fullPath, XOOPS_PATH) === 0) { // no access to lib (shouldn't be in root, but...)
        exitInvalidRequest();
    }

    return true;
}

/*
 * Get image
 */
// Get id (Xoops image) or url or src (standard image)
$imageId = $requestedImageId;
$imageUrl = Request::getUrl('url', Request::getString('src', '', 'GET'), 'GET');

// Source-image guards: reject oversized inputs BEFORE decoding so a crafted
// file or DB blob cannot drive a huge allocation in imagecreatefrom*()
// (a decode bomb is expensive even when the OUTPUT is later capped) — M-14.
$imgSrcMaxBytes  = 26214400; // 25 MiB cap on the raw source data
$imgSrcMaxPixels = 40000000; // ~40 MP cap on the decoded source dimensions

if (!empty($imageId)) {
    // If image is a Xoops image
    /** @var XoopsImageHandler $imageHandler */
    $imageHandler = xoops_getHandler('image');
    $criteria = new CriteriaCompo(new Criteria('i.image_display', true));
    $criteria->add(new Criteria('i.image_id', $imageId));
    $images = $imageHandler->getObjects($criteria, false, true);
    if (count($images) != 1) {
        // No Xoops images or to many Xoops images
        exitBlankImage();
    }
    $image = $images[0];
    // Get image category
    $imgcatId = $image->getVar('imgcat_id');
    $imgcatHandler = xoops_getHandler('imagecategory');
    if (!$imgcat = $imgcatHandler->get($imgcatId)) {
        // No Image category
        exitBlankImage();
    }
    // Serve the image only if the visitor's groups may read its category, or
    // manage images. Without a loaded session the visitor is anonymous.
    include_once __DIR__ . '/modules/system/constants.php';
    $visitorGroups = [XOOPS_GROUP_ANONYMOUS];
    if ($loadVisitor && isset($GLOBALS['xoopsUser']) && $GLOBALS['xoopsUser'] instanceof XoopsUser) {
        $visitorGroups = $GLOBALS['xoopsUser']->getGroups();
    }
    /** @var XoopsGroupPermHandler $gpermHandler */
    $gpermHandler = xoops_getHandler('groupperm');
    if (!$gpermHandler->checkRight('imgcat_read', (int) $imgcatId, $visitorGroups)
        && !$gpermHandler->checkRight('system_admin', XOOPS_SYSTEM_IMAGE, $visitorGroups)) {
        exitBlankImage();
    }
    // The session sent no-cache headers. Only the visitor's browser may keep
    // the image, since the response can carry the session cookie. An image
    // Anonymous may not read is checked again on each use (a 304 when it is
    // unchanged), so a sign-out or a removed right takes effect.
    $cacheControl = $gpermHandler->checkRight('imgcat_read', (int) $imgcatId, [XOOPS_GROUP_ANONYMOUS])
        ? 'private, max-age=31536000' : 'private, no-cache';
    if (!Request::hasVar('nocache', 'GET') && !Request::hasVar('nobrowsercache', 'GET')) {
        header('Cache-Control: ' . $cacheControl);
        header_remove('Pragma');
    } else {
        // Not whatever session.cache_limiter would send, which may be "public".
        header('Cache-Control: private, no-store');
    }
    // Get image data
    $imageFilename = $image->getVar('image_name'); // image filename
    $imageMimetype = $image->getVar('image_mimetype');
    $imageCreatedTime = $image->getVar('image_created'); // image creation date
    if ($imgcat->getVar('imgcat_storetype') === 'db') {
        $imagePath = null;
        $imageData = $image->getVar('image_body');
    } else {
        $imagePath = XOOPS_UPLOAD_PATH . '/' . $image->getVar('image_name');
        // Cap the file on disk BEFORE reading it into memory (M-14). Treat a
        // stat failure (filesize() === false) as a rejection, not a pass.
        $srcBytes = is_file($imagePath) ? filesize($imagePath) : false;
        if (false === $srcBytes || $srcBytes > $imgSrcMaxBytes) {
            exitInvalidRequest();
        }
        $imageData = file_get_contents($imagePath);
    }
    // Cap the raw blob and its decoded dimensions before allocating (M-14).
    if (!is_string($imageData) || strlen($imageData) > $imgSrcMaxBytes) {
        exitInvalidRequest();
    }
    $srcInfo = getimagesizefromstring($imageData);
    if (false === $srcInfo || ($srcInfo[0] * $srcInfo[1]) > $imgSrcMaxPixels) {
        exitInvalidRequest();
    }
    // Serve the type the bytes decode as, not the one the uploading client
    // declared and the image manager stored.
    $imageMimetype = $srcInfo['mime'];
    $sourceImage = imagecreatefromstring($imageData);
    // imagesx()/imagesy() require a GdImage; reject a decode failure rather than
    // passing false into them (a TypeError under PHP 8).
    if (!($sourceImage instanceof \GdImage)) {
        exitInvalidRequest();
    }
    $imageWidth = imagesx($sourceImage);
    $imageHeight = imagesy($sourceImage);
} elseif (!empty($imageUrl)) {
    // If image is a standard image
    if (ONLY_LOCAL_IMAGES) {
        // Images must be local files, so for convenience we strip the domain if it's there
        $imageUrl = str_replace(XOOPS_URL, '', $imageUrl);

        // will exit on any unacceptable urls
        imageFilenameCheck($imageUrl);

        $imagePath = XOOPS_ROOT_PATH . $imageUrl;
        if (!file_exists($imagePath)) {
            exitInvalidRequest();
        }
    } else {
        // The remote-image branch is gone (2.7.3): it handed the raw request URL
        // to getimagesize()/file_get_contents(), honoring http://, phar:// and
        // data:// (SSRF and phar-deserialization surface) — and it had never
        // worked anyway, since it truncated any rooted URL to a single character
        // (substr($imageUrl, 0, 1) where substr($imageUrl, 1) was meant). The
        // constant stays so a fork that flips it fails closed instead of fatal.
        exitInvalidRequest();
    }
    // Get the size and MIME type of the requested image
    $imageFilename = basename($imagePath);  // image filename
    $imagesize = getimagesize($imagePath);
    // Reject before decode if the source is unreadable or would decode to an
    // excessive pixel count (M-14). $imagePath is always a local file here (the
    // remote branch above is closed), so a stat failure is a rejection, not a pass.
    $isLocalSource = is_file($imagePath);
    $srcBytes      = $isLocalSource ? filesize($imagePath) : false;
    if (false === $imagesize
        || ($isLocalSource && (false === $srcBytes || $srcBytes > $imgSrcMaxBytes))
        || ($imagesize[0] * $imagesize[1]) > $imgSrcMaxPixels) {
        exitInvalidRequest();
    }
    $imageWidth = $imagesize[0];
    $imageHeight = $imagesize[1];
    $imageMimetype = $imagesize['mime'];
    $imageCreatedTime = filemtime($imagePath); // image creation date
    $imageData = file_get_contents($imagePath);
    switch ($imageMimetype) {
        case 'image/gif':
            $sourceImage = imagecreatefromgif($imagePath);
            break;
        case 'image/png':
            $sourceImage = imagecreatefrompng($imagePath);
            break;
        case 'image/jpeg':
            $sourceImage = imagecreatefromjpeg($imagePath);
            break;
        case 'image/webp':
            $sourceImage = imagecreatefromwebp($imagePath);
            break;
        default:
            exitInvalidRequest();
            break;
    }
    // Reject a decode failure before imagesx() further down (parity with the
    // DB-blob path; avoids a PHP 8 TypeError on a corrupt file).
    if (!($sourceImage instanceof \GdImage)) {
        exitInvalidRequest();
    }
} else {
    // No id, no url, no src parameters
    exitBlankImage();
}

/*
 * Use Xoops cache
 */
// Get image_data from the Xoops cache only if the edited image has been cached after the latest modification
// of the original image
xoops_load('XoopsCache');
// The key sees each parameter as this script reads it below, not the raw
// value, so "width=100abc" shares the entry of "width=100".
$cacheQuery = Request::get('GET');
$cacheReaders = [
    'url'       => 'getUrl',
    'src'       => 'getString',
    'width'     => 'getInt',
    'height'    => 'getInt',
    'quality'   => 'getInt',
    'angle'     => 'getFloat',
    'color'     => 'getString',
    'radius'    => 'getString',
    'cropratio' => 'getString',
    'filter'    => 'getArray',
];
foreach ($cacheReaders as $parameter => $reader) {
    if (array_key_exists($parameter, $cacheQuery)) {
        $cacheQuery[$parameter] = Request::$reader($parameter, null, 'GET');
    }
}
if (Request::hasVar('id', 'GET')) {
    $cacheQuery['id'] = $imageId;
}
$edited_image_filename = imageCacheKey($cacheQuery, (string) $imageFilename);
$cached_image = XoopsCache::read($edited_image_filename);
if (!Request::hasVar('nocache', 'GET') && !Request::hasVar('noservercache', 'GET') && !empty($cached_image)
    && ($cached_image['cached_time'] >= $imageCreatedTime)) {
    // The cached bytes carry the type they were encoded as (a GIF is cached as
    // PNG); an entry written before that was stored is decoded.
    $cachedMimetype = $cached_image['image_mimetype'] ?? null;
    if (!is_string($cachedMimetype) || '' === $cachedMimetype) {
        $cachedInfo     = getimagesizefromstring((string) ($cached_image['image_data'] ?? ''));
        $cachedMimetype = false !== $cachedInfo ? $cachedInfo['mime'] : $imageMimetype;
    }
    header("Content-type: {$cachedMimetype}");
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . strlen($cached_image['image_data']));
    echo $cached_image['image_data'];
    exit();
}

/*
 * Get/check editing parameters
 */
// width
$width = Request::getInt('width', 0, 'GET');
// height
$height = Request::getInt('height', 0, 'GET');

// Hard caps to prevent resource exhaustion via attacker-chosen sizes (SECURITY.md
// M-14). Reject negative/oversized dimensions before any allocation, and cap the
// total destination area below.
$imgMaxDim    = 5000;        // max pixels per side
$imgMaxPixels = 20000000;    // ~20 MP total destination area
if ($width < 0 || $width > $imgMaxDim) {
    $width = 0;
}
if ($height < 0 || $height > $imgMaxDim) {
    $height = 0;
}

// If either a max width or max height are not specified, we default to the per-side
// cap so the unspecified dimension isn't a constraint on our resized image.
// If neither are specified but the color is, we aren't going to be resizing at all, just coloring.
$max_width = $width;
$max_height = $height;
if (!$max_width && $max_height) {
    $max_width = $imgMaxDim;   // was PHP_INT_MAX
} elseif ($max_width && !$max_height) {
    $max_height = $imgMaxDim;  // was PHP_INT_MAX
} elseif (!$max_width && !$max_height) {
    $max_width = $imageWidth;
    $max_height = $imageHeight;
}

// color
$colorInput = Request::getString('color', '', 'GET');
$color = $colorInput !== '' ? preg_replace('/[^0-9a-fA-F]/', '', $colorInput) : false;

// filter, radius, angle
$filter = Request::getArray('filter', [], 'GET'); //isset($_GET['filter']) ? $_GET['filter'] : false;
$radius =  Request::getString('radius', '', 'GET'); //isset($_GET['radius']) ? (string)$_GET['radius'] : false;
$angle = Request::getFloat('angle', 0, 'GET');// isset($_GET['angle']) ? (float)$_GET['angle'] : false;

// If we don't have a width or height or color or filter or radius or rotate we simply output the original
// image and exit
if (empty($width)
    && empty($height)
    && empty($color)
    && empty($filter)
    && empty($radius)
    && empty($angle)) {
    $last_modified_string = gmdate('D, d M Y H:i:s', $imageCreatedTime) . ' GMT';
    $etag = md5($imageData);
    doConditionalGet($etag, $last_modified_string);
    header("Content-type: {$imageMimetype}");
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . strlen($imageData));
    echo $imageData;
    exit();
}

// cropratio
$offset_x = 0;
$offset_y = 0;
if (Request::hasVar('cropratio', 'GET')) {
    $crop_ratio = explode(':', Request::getString('cropratio', '', 'GET'));
    if (count($crop_ratio) == 2) {
        $ratio_computed = $imageWidth / $imageHeight;
        $crop_radio_computed = (float) $crop_ratio[0] / (float) $crop_ratio[1];
        if ($ratio_computed < $crop_radio_computed) {
            // Image is too tall, so we will crop the top and bottom
            $orig_height = $imageHeight;
            $imageHeight = $imageWidth / $crop_radio_computed;
            $offset_y = ($orig_height - $imageHeight) / 2;
        } elseif ($ratio_computed > $crop_radio_computed) {
            // Image is too wide, so we will crop off the left and right sides
            $orig_width = $imageWidth;
            $imageWidth = $imageHeight * $crop_radio_computed;
            $offset_x = ($orig_width - $imageWidth) / 2;
        }
    }
}
// Setting up the ratios needed for resizing. We will compare these below to determine how to resize the image
// (based on height or based on width)
$xRatio = $max_width / $imageWidth;
$yRatio = $max_height / $imageHeight;
if ($xRatio * $imageHeight < $max_height) {
    // Resize the image based on width
    $tn_height = ceil($xRatio * $imageHeight);
    $tn_width = $max_width;
} else {
    // Resize the image based on height
    $tn_width = ceil($yRatio * $imageWidth);
    $tn_height = $max_height;
}

// quality
$quality = Request::getInt('quality', DEFAULT_IMAGE_QUALITY, 'GET') ;

/*
 * Start image editing
 */
// We don't want to run out of memory
ini_set('memory_limit', MEMORY_TO_ALLOCATE);

// Set up a blank canvas for our resized image (destination)
// Final guard before allocation: reject non-positive or over-area destinations so a
// crafted request cannot drive a huge imagecreatetruecolor() allocation (SECURITY.md M-14).
if ($tn_width < 1 || $tn_height < 1 || ($tn_width * $tn_height) > $imgMaxPixels) {
    http_response_code(400);
    exit();
}
$destination_image = imagecreatetruecolor($tn_width, $tn_height);

imagealphablending($destination_image, false);
imagesavealpha($destination_image, true);
$transparent = imagecolorallocatealpha($destination_image, 255, 255, 255, 127);
imagefilledrectangle($destination_image, 0, 0, $tn_width, $tn_height, $transparent);

// Set up the appropriate image handling functions based on the original image's mime type
switch ($imageMimetype) {
    case 'image/gif':
        // We will be converting GIFs to PNGs to avoid transparency issues when resizing GIFs
        // This is maybe not the ideal solution, but IE6 can suck it
        $output_function = 'imagepng';
        $imageMimetype = 'image/png'; // We need to convert GIFs to PNGs
        $do_sharpen = false;
        $quality = round(10 - ($quality / 10)); // We are converting the GIF to a PNG and PNG needs a compression
        // level of 0 (no compression) through 9 (max)
        break;
    case 'image/png':
    case 'image/x-png':
        $output_function = 'imagepng';
        $do_sharpen = false;
        $quality = round(10 - ($quality / 10)); // PNG needs a compression level of 0 (no compression) through 9
        break;
    case 'image/jpeg':
    case 'image/pjpeg':
        $output_function = 'imagejpeg';
        $do_sharpen = true;
        break;
    case 'image/webp':
        $output_function = 'imagewebp';
        $do_sharpen = false;
        break;
    default:
        exitInvalidRequest();
        break;
}

// Resample the original image into the resized canvas we set up earlier
imagecopyresampled($destination_image, $sourceImage, 0, 0, $offset_x, $offset_y, $tn_width, $tn_height, $imageWidth, $imageHeight);

// Set background color
if (in_array($imageMimetype, ['image/gif', 'image/png', 'image/webp'])) {
    if (!$color) {
        // If this is a GIF or a PNG, we need to set up transparency
        imagealphablending($destination_image, false);
        imagesavealpha($destination_image, true);
        $png_transparency = imagecolorallocatealpha($destination_image, 0, 0, 0, 127);
        imagefill($destination_image, 0, 0, $png_transparency);
    } else {
        // Fill the background with the specified color for matting purposes
        if ($color[0] === '#') {
            $color = substr($color, 1);
        }
        $background = false;
        if (strlen($color) == 6) {
            $background = imagecolorallocate(
                $destination_image,
                intval($color[0] . $color[1], 16),
                intval($color[2] . $color[3], 16),
                intval($color[4] . $color[5], 16),
            );
        } elseif (strlen($color) == 3) {
            $background = imagecolorallocate(
                $destination_image,
                intval($color[0] . $color[0], 16),
                intval($color[1] . $color[1], 16),
                intval($color[2] . $color[2], 16),
            );
        }
        if ($background) {
            imagefill($destination_image, 0, 0, $background);
        }
    }
} else {
    if (!$color) {
        $color = DEFAULT_BACKGROUND_COLOR;
    }
    // Fill the background with the specified color for matting purposes
    if ($color[0] === '#') {
        $color = substr($color, 1);
    }
    $background = false;
    if (strlen($color) == 6) {
        $background = imagecolorallocate(
            $destination_image,
            intval($color[0] . $color[1], 16),
            intval($color[2] . $color[3], 16),
            intval($color[4] . $color[5], 16),
        );
    } elseif (strlen($color) == 3) {
        $background = imagecolorallocate(
            $destination_image,
            intval($color[0] . $color[0], 16),
            intval($color[1] . $color[1], 16),
            intval($color[2] . $color[2], 16),
        );
    }
    if ($background) {
        imagefill($destination_image, 0, 0, $background);
    }
}

// Imagefilter
if (ENABLE_IMAGEFILTER && !empty($filter)) {
    // Allowlist the supported imagefilter constants and their valid extra-argument
    // arities. NEVER resolve a request-controlled filter name with constant(): on PHP 8
    // an unknown constant throws a fatal Error (DoS) and constant() would also resolve
    // unrelated constants (SECURITY.md L-1). Validating the arg count additionally
    // prevents an ArgumentCountError from a valid filter with wrong arity.
    // [filterId, [allowed extra-arg counts]]
    $allowedFilters = [
        'IMG_FILTER_NEGATE'         => [IMG_FILTER_NEGATE, [0]],
        'IMG_FILTER_GRAYSCALE'      => [IMG_FILTER_GRAYSCALE, [0]],
        'IMG_FILTER_BRIGHTNESS'     => [IMG_FILTER_BRIGHTNESS, [1]],
        'IMG_FILTER_CONTRAST'       => [IMG_FILTER_CONTRAST, [1]],
        'IMG_FILTER_COLORIZE'       => [IMG_FILTER_COLORIZE, [3, 4]],
        'IMG_FILTER_EDGEDETECT'     => [IMG_FILTER_EDGEDETECT, [0]],
        'IMG_FILTER_EMBOSS'         => [IMG_FILTER_EMBOSS, [0]],
        'IMG_FILTER_GAUSSIAN_BLUR'  => [IMG_FILTER_GAUSSIAN_BLUR, [0]],
        'IMG_FILTER_SELECTIVE_BLUR' => [IMG_FILTER_SELECTIVE_BLUR, [0]],
        'IMG_FILTER_MEAN_REMOVAL'   => [IMG_FILTER_MEAN_REMOVAL, [0]],
        'IMG_FILTER_SMOOTH'         => [IMG_FILTER_SMOOTH, [1]],
        'IMG_FILTER_PIXELATE'       => [IMG_FILTER_PIXELATE, [1, 2]], // block size required, advanced-mode flag optional
    ];
    // Bound the work: each accepted filter traverses the full destination canvas.
    $filterSet = array_slice((array) $filter, 0, MAX_IMAGE_FILTERS);
    foreach ($filterSet as $currentFilter) {
        $rawFilterArgs = explode(',', (string) $currentFilter);
        $filterName    = trim((string) array_shift($rawFilterArgs));
        if (!isset($allowedFilters[$filterName])) {
            continue; // unknown/unsupported filter — skip cleanly, never fatal
        }
        [$filterId, $validArgCounts] = $allowedFilters[$filterName];
        $extraArgs = array_map(static fn($v): int => (int) trim((string) $v), $rawFilterArgs);
        if (!in_array(count($extraArgs), $validArgCounts, true)) {
            continue; // wrong arity → skip, avoid ArgumentCountError
        }
        call_user_func_array('imagefilter', array_merge([$destination_image, $filterId], $extraArgs));
    }
}

// Round corners
if (ENABLE_ROUNDCORNER && !empty($radius)) {
    $radii = explode(',', $radius);
    switch (count($radii)) {
        case 1:
            $radii[3] = $radii[2] = $radii[1] = $radii[0];
            break;
        case 2:
            $radii[3] = $radii[0];
            $radii[2] = $radii[1];
            break;
        case 3:
            $radii[3] = $radii[0];
            break;
        case 4:
            // NOP
            break;
    }

    $destination_image = imageCreateCorners($destination_image, $radii);
    // we need png to support the alpha corners correctly
    if ($imageMimetype === 'image/jpeg') {
        $output_function = 'imagepng';
        $imageMimetype = 'image/png';
        $do_sharpen = false;
        $quality = round(10 - ($quality / 10));
    }
}

// Imagerotate
if (ENABLE_IMAGEROTATE && !empty($angle)) {
    $destination_image = imagerotate($destination_image, $angle, $background);
}

if ($do_sharpen) {
    // Sharpen the image based on two things:
    // (1) the difference between the original size and the final size
    // (2) the final size
    $sharpness = findSharp($imageWidth, $tn_width);
    $sharpen_matrix = [
        [-1, -2, -1],
        [-2, $sharpness + 12, -2],
        [-1, -2, -1],
    ];
    $divisor = $sharpness;
    $offset = 0;
    imageconvolution($destination_image, $sharpen_matrix, $divisor, $offset);
}

// Put the data of the resized image into a variable
ob_start();
$output_function($destination_image, null, $quality);
$imageData = ob_get_contents();
ob_end_clean();
// Update $image_created_time
$imageCreatedTime = time();

// Clean up the memory — dropping the last reference frees the GdImage on
// PHP 8.0+; imagedestroy() is a no-op there and deprecated in PHP 8.5.
unset($sourceImage, $destination_image);

/*
 * Write the just edited image into the Xoops cache
 */
$cached_image['edited_image_filename'] = $edited_image_filename;
$cached_image['image_data'] = $imageData;
$cached_image['image_mimetype'] = $imageMimetype;
$cached_image['cached_time'] = $imageCreatedTime;
XoopsCache::write($edited_image_filename, $cached_image);

/*
 * Send the edited image to the browser
 */
if (!is_array($cached_image)) {
    $cached_image = [];
}
// See if the browser already has the image
$last_modified_string = gmdate('D, d M Y H:i:s', $imageCreatedTime) . ' GMT';
$etag = md5($imageData);
doConditionalGet($etag, $last_modified_string);

header('HTTP/1.1 200 OK');
// if image is cacheable
if (!Request::hasVar('nocache', 'GET') && !Request::hasVar('nobrowsercache', 'GET')) {
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $imageCreatedTime) . 'GMT');
    header('Cache-Control: ' . $cacheControl);
    header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 31536000) . 'GMT');
} else {
    // "Kill" the browser cache
    header('Expires: Mon, 26 Jul 1997 05:00:00 GMT'); // past date
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT'); // always modified
    header('Cache-Control: private, no-store'); // HTTP/1.1
    header('Pragma: no-cache'); // HTTP/1.0
}
header("Content-type: {$imageMimetype}");
header('X-Content-Type-Options: nosniff');
header("Content-disposition: filename={$imageFilename}");
header('Content-Length: ' . strlen($imageData));
echo $imageData;
