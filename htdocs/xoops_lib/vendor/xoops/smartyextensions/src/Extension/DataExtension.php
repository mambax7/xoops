<?php

declare(strict_types=1);

namespace Xoops\SmartyExtensions\Extension;

use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\SmartyExtensions\AbstractExtension;

/**
 * Data processing Smarty functions and modifiers.
 *
 * Pure PHP — no XOOPS dependencies.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 */
final class DataExtension extends AbstractExtension
{
    private const BASE64_FILE_MAX_BYTES = 2097152;

    /** @param list<string> $publicSessionKeys Session keys explicitly approved for template output. */
    public function __construct(private readonly array $publicSessionKeys = [])
    {
    }

    public function getFunctions(): array
    {
        return [
            'array_to_csv'         => $this->arrayToCsv(...),
            'base64_encode_file'   => $this->base64EncodeFile(...),
            'embed_pdf'            => $this->embedPdf(...),
            'generate_xml_sitemap' => $this->generateXmlSitemap(...),
            'generate_meta_tags'   => $this->generateMetaTags(...),
            'get_referrer'         => $this->getReferrer(...),
            'get_session_data'     => $this->getSessionData(...),
        ];
    }

    public function getModifiers(): array
    {
        return [
            'array_filter'       => $this->arrayFilter(...),
            'array_sort'         => $this->arraySort(...),
            'pretty_print_json'  => $this->prettyPrintJson(...),
            'get_file_size'      => $this->getFileSize(...),
            'get_mime_type'      => $this->getMimeType(...),
            'is_image'           => $this->isImage(...),
            'strip_html_comments' => $this->stripHtmlComments(...),
        ];
    }

    // ---------------------------------------------------------------
    //  Functions
    // ---------------------------------------------------------------

    public function arrayToCsv(array $params, object $template): string
    {
        $array = $params['array'] ?? [];
        $separator = $params['separator'] ?? ',';

        if (!\is_iterable($array) || $array === [] || !\is_string($separator) || \strlen($separator) !== 1) {
            return '';
        }

        $output = \fopen('php://temp', 'w+b');
        if ($output === false) {
            return '';
        }

        $spreadsheetSafe = self::booleanParam($params['spreadsheet_safe'] ?? null);
        try {
            foreach ($array as $row) {
                $fields = [];
                foreach ((array) $row as $field) {
                    if ($field !== null && !\is_scalar($field)) {
                        // Match fputcsv's native string conversion, including Stringable objects.
                        \settype($field, 'string');
                    }
                    $fields[] = $spreadsheetSafe && \is_string($field) ? self::spreadsheetCell($field) : $field;
                }
                if (\fputcsv($output, $fields, $separator, '"', '') === false) {
                    return '';
                }
            }
            \rewind($output);
            $result = \stream_get_contents($output);
        } finally {
            \fclose($output);
        }
        if ($result === false) {
            return '';
        }

        if (!empty($params['assign'])) {
            // assign stores raw CSV; callers escape when embedding in HTML
            $template->assign($params['assign'], $result);
            return '';
        }

        return HtmlBuilder::escape($result);
    }

    private static function spreadsheetCell(string $value): string
    {
        if (
            \preg_match('/^[\t\r\n]|^\s*[=+@-]/', $value) === 1
            && \preg_match('/^-[0-9]+(?:\.[0-9]+)?\z/', $value) !== 1
        ) {
            return "'" . $value;
        }

        return $value;
    }

    public function base64EncodeFile(array $params, object $template): string
    {
        $filePath = $params['path'] ?? $params['filePath'] ?? '';

        $realPath = \is_string($filePath) ? self::readableFile($filePath) : null;
        $limit = $params['maxBytes'] ?? null;
        if (\is_string($limit) && \ctype_digit($limit)) {
            $limit = \filter_var(\ltrim($limit, '0'), FILTER_VALIDATE_INT);
        }
        if (!\is_int($limit) || $limit <= 0) {
            $limit = self::BASE64_FILE_MAX_BYTES;
        }
        $safeAsset = $realPath !== null && \preg_match('/\.(?:gif|jpe?g|png|webp|avif|svg|ico|bmp|pdf|css|js|woff2?)\z/i', $realPath);
        $data = $safeAsset ? self::readForBase64($realPath, $limit) : false;
        if ($data !== false && \strlen($data) > $limit) {
            $data = false;
            try {
                \trigger_error('base64_encode_file exceeded maxBytes.', E_USER_WARNING);
            } catch (\Throwable) {
                // An error handler must not prevent the empty result from reaching the template.
            }
        }
        $result = $data === false ? '' : \base64_encode($data);

        if (!empty($params['assign'])) {
            $template->assign($params['assign'], $result);
            return '';
        }

        return $result;
    }

    private static function readForBase64(string $path, int $remaining): string|false
    {
        $stream = self::openCheckedFile($path);
        if ($stream === false) {
            return false;
        }

        try {
            $data = '';
            while ($remaining >= 0 && !\feof($stream)) {
                // Cap before adding the overflow probe byte, even for PHP_INT_MAX.
                $length = \min(8191, $remaining) + 1;
                $chunk = @\fread($stream, $length);
                if ($chunk === false || ($chunk === '' && !\feof($stream))) {
                    return false;
                }
                $data .= $chunk;
                $remaining -= \strlen($chunk);
            }
            return $data;
        } finally {
            \fclose($stream);
        }
    }

    public function embedPdf(array $params, object $template): string
    {
        $url = $params['url'] ?? '';
        $width = $params['width'] ?? '100%';
        $height = $params['height'] ?? '600';

        if (!\is_string($url) || $url === '' || !self::isSafeUrl($url)) {
            return '';
        }

        $safeUrl = HtmlBuilder::escape($url);
        $safeWidth = HtmlBuilder::escape(\is_string($width) || \is_int($width) ? (string) $width : '100%');
        $safeHeight = HtmlBuilder::escape(\is_string($height) || \is_int($height) ? (string) $height : '600');

        $html = '<iframe src="' . $safeUrl . '" width="' . $safeWidth . '" height="' . $safeHeight . '" style="border:none;" loading="lazy" title="PDF Document"></iframe>';

        if (!empty($params['assign'])) {
            $template->assign($params['assign'], $html);
            return '';
        }

        return $html;
    }

    public function generateXmlSitemap(array $params, object $template): string
    {
        $pages = $params['pages'] ?? [];

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

        foreach ($pages as $page) {
            $loc = \htmlspecialchars($page['url'] ?? '', ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
            $xml .= "  <url>\n    <loc>{$loc}</loc>\n";

            if (!empty($page['lastmod'])) {
                $xml .= '    <lastmod>' . \htmlspecialchars($page['lastmod'], ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8') . "</lastmod>\n";
            }
            if (!empty($page['changefreq'])) {
                $xml .= '    <changefreq>' . \htmlspecialchars($page['changefreq'], ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8') . "</changefreq>\n";
            }
            if (isset($page['priority'])) {
                $xml .= '    <priority>' . \htmlspecialchars((string) $page['priority'], ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8') . "</priority>\n";
            }

            $xml .= "  </url>\n";
        }

        $xml .= '</urlset>';

        if (!empty($params['assign'])) {
            $template->assign($params['assign'], $xml);
            return '';
        }

        return $xml;
    }

    public function generateMetaTags(array $params, object $template): string
    {
        $config = $params['config'] ?? [];

        if (empty($config)) {
            return '';
        }

        $html = '';
        foreach ($config as $name => $content) {
            $safeName = HtmlBuilder::escape((string) $name);
            $safeContent = HtmlBuilder::escape((string) $content);
            $html .= '<meta name="' . $safeName . '" content="' . $safeContent . '">' . "\n";
        }

        if (!empty($params['assign'])) {
            $template->assign($params['assign'], $html);
            return '';
        }

        return $html;
    }

    public function getReferrer(array $params, object $template): string
    {
        $referrer = \is_string($_SERVER['HTTP_REFERER'] ?? null) ? $_SERVER['HTTP_REFERER'] : '';

        if (!empty($params['assign'])) {
            // assign stores raw value; callers escape when interpolating into HTML
            $template->assign($params['assign'], $referrer);
            return '';
        }

        return HtmlBuilder::escape($referrer);
    }

    public function getSessionData(array $params, object $template): string
    {
        $key = $params['key'] ?? '';
        $result = \in_array($key, $this->publicSessionKeys, true) ? ($_SESSION[$key] ?? null) : null;

        if (!empty($params['assign'])) {
            $template->assign($params['assign'], $result);
            return '';
        }

        if (!\is_scalar($result) && !$result instanceof \Stringable) {
            return '';
        }

        return HtmlBuilder::escape((string) $result);
    }

    // ---------------------------------------------------------------
    //  Modifiers
    // ---------------------------------------------------------------

    /**
     * @param array<array-key, mixed> $array
     * @return list<mixed>
     */
    public function arrayFilter(array $array, string $key, mixed $value): array
    {
        return \array_values(\array_filter($array, static function ($item) use ($key, $value): bool {
            return (\is_array($item) || $item instanceof \ArrayAccess) && isset($item[$key]) && $item[$key] == $value;
        }));
    }

    public function arraySort(array $array, string $key = '', string $order = 'asc'): array
    {
        $sorted = $array;

        if ($key === '') {
            // Simple value sort
            $order === 'desc' ? \arsort($sorted) : \asort($sorted);
        } else {
            // Sort array of arrays by key
            $direction = \strtolower($order) === 'desc' ? SORT_DESC : SORT_ASC;
            $column = \array_column($sorted, $key);
            if (!empty($column)) {
                \array_multisort($column, $direction, $sorted);
            }
        }

        return $sorted;
    }

    public function prettyPrintJson(mixed $data): string
    {
        if (\is_string($data)) {
            $decoded = \json_decode($data);
            if (\json_last_error() === JSON_ERROR_NONE) {
                $data = $decoded;
            }
        }

        $result = \json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return HtmlBuilder::escape($result !== false ? $result : '{}');
    }

    public function getFileSize(string $file): string
    {
        $path = self::readableFile($file);
        $stream = $path === null ? false : self::openCheckedFile($path);
        if ($stream === false) {
            return '';
        }
        try {
            $size = \fstat($stream)['size'] ?? false;
        } finally {
            \fclose($stream);
        }
        if ($size === false) {
            return '';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($size >= 1024 && $i < \count($units) - 1) {
            $size /= 1024;
            $i++;
        }

        return \round($size, 2) . ' ' . $units[$i];
    }

    public function getMimeType(string $file): string
    {
        $path = self::readableFile($file);
        $stream = $path === null ? false : self::openCheckedFile($path);
        if ($stream === false) {
            return '';
        }
        try {
            // PHP accepts streams. Reopening the path would discard the descriptor checks.
            $mimeType = \mime_content_type(/** @scrutinizer ignore-type */ $stream);
        } finally {
            \fclose($stream);
        }

        return $mimeType !== false ? $mimeType : '';
    }

    public function isImage(string $file): bool
    {
        $ext = \strtolower(\pathinfo($file, PATHINFO_EXTENSION));

        return \in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'avif', 'bmp', 'ico'], true);
    }

    public function stripHtmlComments(string $html): string
    {
        return \preg_replace('/<!--.*?-->/s', '', $html);
    }

    /** @return resource|false */
    private static function openCheckedFile(string $path)
    {
        $before = @\stat($path);
        if ($before === false || ($before['mode'] & 0170000) !== 0100000) {
            return false;
        }
        // On POSIX, 'n' requests a nonblocking open before we can inspect the descriptor.
        $stream = @\fopen($path, DIRECTORY_SEPARATOR === '/' ? 'rbn' : 'rb');
        if ($stream === false) {
            return false;
        }

        // Validate the opened file and refresh the path before using its contents.
        $opened = \fstat($stream);
        $after = self::readableFile($path) === $path ? @\stat($path) : false;
        if (
            $opened === false || $after === false || ($opened['mode'] & 0170000) !== 0100000
            || $opened['dev'] !== $before['dev'] || $opened['ino'] !== $before['ino']
            || $opened['dev'] !== $after['dev'] || $opened['ino'] !== $after['ino']
        ) {
            \fclose($stream);
            $stream = false;
        }

        return $stream;
    }

    private static function readableFile(string $path): ?string
    {
        $root = \defined('XOOPS_ROOT_PATH') ? XOOPS_ROOT_PATH : ($_SERVER['DOCUMENT_ROOT'] ?? '');
        if (!self::isLocalPath($path) || !\is_string($root) || !self::isLocalPath($root)) {
            return null;
        }
        \clearstatcache(true);
        $root = \realpath($root);
        $file = \realpath($path);
        if ($root === false || $file === false || !\is_dir($root)) {
            return null;
        }
        $prefix = \rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!\str_starts_with($file, $prefix) || !\is_file($file) || !\is_readable($file)) {
            return null;
        }
        $relative = \str_replace(DIRECTORY_SEPARATOR, '/', \substr($file, \strlen($prefix)));
        if (\preg_match('#(?:^|/)\.|^(?:xoops_data|xoops_lib|vendor)/#i', $relative)) {
            return null;
        }

        return $file;
    }

    /**
     * Reject paths that a filesystem probe would resolve over the network:
     * stream wrappers (ftp://, phar://, php://), UNC shares (\\host) and //host.
     * Must run before any is_file()/file_exists()/realpath() call.
     */
    private static function isLocalPath(string $path): bool
    {
        return $path !== ''
            && !\str_contains($path, "\0")
            && !\preg_match('#^[a-z][a-z0-9+.-]*://#i', $path)
            && !\preg_match('#^[\\\\/]{2}#', $path);
    }
}
