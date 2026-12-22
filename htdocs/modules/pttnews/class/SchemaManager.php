<?php

declare(strict_types=1);

namespace XoopsModules\Pttnews;

use RuntimeException;
use Xmf\I18n\Locale\LegacyCodes;
use Xmf\Yaml;
use XoopsDatabaseFactory;
use XoopsModules\Pttnews\Repository\ContentLocaleRepository;
use XoopsMySQLDatabase;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

final class SchemaManager
{
    private const TABLES = [
        'pttnews_category',
        'pttnews_locale',
        'pttnews_category_tr',
        'pttnews_article',
        'pttnews_article_tr',
    ];

    /** Content tables shipped as testdata/{table}.yml.php, in load order. */
    private const FIXTURES = [
        'pttnews_category',
        'pttnews_category_tr',
        'pttnews_article',
        'pttnews_article_tr',
    ];

    private const TUTORIAL_CATEGORY_SLUG = 'tutorials';
    private const TUTORIAL_ARTICLE_SLUG  = 'pttnews-multilingual-tutorial';

    private readonly XoopsMySQLDatabase $db;
    private readonly string $modulePath;
    /** Group permissions live in the shared core table, so only the site connection may touch them. */
    private readonly bool $managePermissions;

    public function __construct(?XoopsMySQLDatabase $db = null, ?string $modulePath = null)
    {
        $connection = $db ?? XoopsDatabaseFactory::getDatabaseConnection();
        if (!($connection instanceof XoopsMySQLDatabase)) {
            throw new RuntimeException('PTT News requires the XOOPS MySQL database driver.');
        }

        $this->db         = $connection;
        $this->managePermissions = null === $db;
        $this->modulePath = $modulePath ?? dirname(__DIR__);
    }

    /**
     * Create only missing module-owned tables during an idempotent module update.
     *
     * @throws RuntimeException When the install SQL is missing, invalid, or cannot be executed.
     */
    public function ensure(): void
    {
        $sqlFile = $this->modulePath . '/sql/mysql.sql';
        if (!is_file($sqlFile) || !is_readable($sqlFile)) {
            throw new RuntimeException('PTT News database definition is unavailable.');
        }
        $sqlText = file_get_contents($sqlFile);
        if (false === $sqlText) {
            throw new RuntimeException('PTT News database definition is unavailable.');
        }

        require_once XOOPS_ROOT_PATH . '/class/database/sqlutility.php';

        $pieces = [];
        \SqlUtility::splitMySqlFile($pieces, trim($sqlText));
        $status = $this->status();
        $missing = self::missingTables($sqlText, $status);
        $seedStoredLocales = self::shouldSeedStoredLocales($missing);
        foreach ($pieces as $piece) {
            if (preg_match('/^SET\s+/i', trim($piece))) {
                continue;
            }

            if (1 !== preg_match('/^CREATE\s+TABLE\s+`?([A-Za-z][A-Za-z0-9_]*)`?/i', trim($piece), $matches)) {
                throw new RuntimeException('PTT News contains an invalid database definition.');
            }
            $table = (string) $matches[1];
            if (!in_array($table, $missing, true)) {
                continue;
            }

            $prefixed = \SqlUtility::prefixQuery($piece, $this->db->prefix());
            if (!is_array($prefixed) || !isset($prefixed[0], $prefixed[4])) {
                throw new RuntimeException('PTT News contains an invalid database definition.');
            }

            $sql = (string) $prefixed[0];
            if (!$this->db->exec($sql)) {
                throw new RuntimeException('PTT News could not create its database tables.');
            }
            $status[$table] = true;
        }

        $this->ensureLocaleWidth('pttnews_category_tr');
        $this->ensureLocaleWidth('pttnews_article_tr');
        $this->ensureArticleAuthor();
        if ($seedStoredLocales) {
            $locales = new ContentLocaleRepository($this->db);
            $locales->seedDefaultsIfEmpty();
            $locales->seedMissingStoredLocales($this->storedTranslationLocales());
        }
    }

    /**
     * Add the 1.4.0 article author column; articles that predate it are credited to uid 1.
     */
    private function ensureArticleAuthor(): void
    {
        if ($this->hasArticleAuthor()) {
            return;
        }

        $table = $this->db->prefix('pttnews_article');
        if (!$this->db->exec("ALTER TABLE `{$table}` ADD COLUMN uid INT UNSIGNED NOT NULL DEFAULT 0 AFTER slug")
            || !$this->db->exec("UPDATE `{$table}` SET uid = 1 WHERE uid = 0")) {
            throw new RuntimeException('PTT News could not add the article author column.');
        }
    }

    /**
     * Whether the module update still has to run: a table or the 1.4.0 author column is missing.
     */
    public function needsUpdate(): bool
    {
        $status = $this->status();

        return in_array(false, $status, true) || !$this->hasArticleAuthor();
    }

    private function hasArticleAuthor(): bool
    {
        $sql    = 'SELECT COUNT(*) AS total FROM information_schema.COLUMNS'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ' . $this->db->quote($this->db->prefix('pttnews_article'))
            . " AND COLUMN_NAME = 'uid'";
        $result = $this->db->query($sql);
        if (!$this->db->isResultSet($result) || !($result instanceof \mysqli_result)) {
            throw new RuntimeException('PTT News could not inspect its database schema.');
        }
        $row = $this->db->fetchArray($result);

        return false !== $row && (int) ($row['total'] ?? 0) > 0;
    }

    /**
     * Give every category without a permission row the default view grant.
     *
     * Only for categories that cannot have been configured yet: freshly imported ones, or
     * every category once when upgrading from a version before permissions existed. A
     * category an admin closed to all groups also has no rows, so never call this blindly.
     */
    public function grantViewPermissions(): void
    {
        if (!$this->managePermissions) {
            return;
        }
        $result = $this->db->query('SELECT category_id FROM `' . $this->db->prefix('pttnews_category') . '`');
        if (!$this->db->isResultSet($result) || !($result instanceof \mysqli_result)) {
            throw new RuntimeException('PTT News could not inspect its categories.');
        }
        $ids = [];
        while (false !== ($row = $this->db->fetchArray($result))) {
            $ids[] = (int) $row['category_id'];
        }
        Permission::grantMissing($ids);
    }

    /**
     * Report the table lifecycle state used by update checks and the admin dashboard.
     *
     * @return array<string, bool>
     */
    public function status(): array
    {
        $status = [];
        foreach (self::TABLES as $table) {
            $name   = $this->db->prefix($table);
            $sql    = 'SELECT COUNT(*) AS total FROM information_schema.TABLES'
                . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ' . $this->db->quote($name);
            $result = $this->db->query($sql);
            if (!$this->db->isResultSet($result) || !($result instanceof \mysqli_result)) {
                throw new RuntimeException('PTT News could not inspect its database schema.');
            }
            $row = $this->db->fetchArray($result);
            $status[$table] = false !== $row && (int) ($row['total'] ?? 0) > 0;
        }

        return $status;
    }

    /** @param array<string, bool> $status @return list<string> */
    public static function missingTables(string $sql, array $status): array
    {
        preg_match_all('/^CREATE\s+TABLE\s+`?([A-Za-z][A-Za-z0-9_]*)`?/im', $sql, $matches);

        return array_values(array_filter(
            $matches[1] ?? [],
            static fn (string $table): bool => !($status[$table] ?? false),
        ));
    }

    public static function requiresLocaleWiden(string $type): bool
    {
        if (1 !== preg_match('/^varchar\((\d+)\)$/i', trim($type), $matches)) {
            return false;
        }

        return (int) $matches[1] < 35;
    }

    /** @param list<string> $missingTables */
    public static function shouldSeedStoredLocales(array $missingTables): bool
    {
        return in_array('pttnews_locale', $missingTables, true);
    }

    /** Seed the registry only from the module's explicit fresh-install hook. */
    public function initializeContentLocales(): void
    {
        (new ContentLocaleRepository($this->db))->seedDefaultsIfEmpty();
    }

    /** @return list<string> */
    private function storedTranslationLocales(): array
    {
        $article  = $this->db->prefix('pttnews_article_tr');
        $category = $this->db->prefix('pttnews_category_tr');
        $sql = "SELECT locale FROM `{$article}` UNION SELECT locale FROM `{$category}`";
        $result = $this->db->query($sql);
        if (!$this->db->isResultSet($result) || !($result instanceof \mysqli_result)) {
            throw new RuntimeException('PTT News could not preserve its stored translation locales.');
        }
        $tags = [];
        while (false !== ($row = $this->db->fetchArray($result))) {
            $tags[] = (string) ($row['locale'] ?? '');
        }

        return $tags;
    }

    private function ensureLocaleWidth(string $table): void
    {
        $name = $this->db->prefix($table);
        $sql = "SHOW COLUMNS FROM `{$name}` LIKE 'locale'";
        $result = $this->db->query($sql);
        if (!$this->db->isResultSet($result) || !($result instanceof \mysqli_result)) {
            throw new RuntimeException('PTT News could not inspect its translation schema.');
        }
        $row = $this->db->fetchArray($result);
        if (false === $row || !self::requiresLocaleWiden((string) ($row['Type'] ?? ''))) {
            return;
        }
        $sql = "ALTER TABLE `{$name}` MODIFY `locale` VARCHAR(35) NOT NULL";
        if (!$this->db->exec($sql)) {
            throw new RuntimeException('PTT News could not widen its locale columns.');
        }
    }

    /**
     * Load the five-language demonstration only when every module table is empty.
     *
     * @return int Number of inserted rows, or zero when content already exists.
     * @throws RuntimeException When fixtures are invalid or an insert fails.
     */
    public function loadSamplesIfEmpty(): int
    {
        $this->ensure();

        foreach (self::FIXTURES as $table) {
            if ($this->countRows($table) > 0) {
                return 0;
            }
        }

        // Sample data = the fixtures plus the multilingual tutorial article.
        return $this->importSamples(false) + $this->loadTutorialIfMissing();
    }

    /**
     * Delete all content and load the shipped (or last exported) sample data.
     *
     * @return int Number of inserted rows.
     */
    public function replaceSamples(): int
    {
        $this->ensure();

        // Sample data = the fixtures plus the multilingual tutorial article.
        return $this->importSamples(true) + $this->loadTutorialIfMissing();
    }

    /** Delete every category, article and translation, with their view permissions. */
    public function clearContent(): void
    {
        $this->ensure();
        if (!$this->db->exec('START TRANSACTION')) {
            throw new RuntimeException('PTT News could not clear its content.');
        }
        try {
            $this->deleteContent();
            if (!$this->db->exec('COMMIT')) {
                throw new RuntimeException('PTT News could not clear its content.');
            }
        } catch (\Throwable $exception) {
            $this->db->exec('ROLLBACK');
            throw $exception;
        }
    }

    /**
     * Write the current content tables to a new testdata/Exports-{date}/ folder,
     * leaving the shipped fixtures untouched (same convention as ModuleTools).
     *
     * @return string The export folder.
     */
    public function exportSamples(): string
    {
        $folder = $this->modulePath . '/testdata/Exports-' . date('Y-m-d-H-i-s');
        if (!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)) {
            throw new RuntimeException('PTT News could not create the export folder.');
        }
        foreach (self::FIXTURES as $table) {
            $result = $this->db->query('SELECT * FROM `' . $this->db->prefix($table) . '`');
            if (!$this->db->isResultSet($result) || !($result instanceof \mysqli_result)) {
                throw new RuntimeException('PTT News could not read its content for export.');
            }
            $rows = [];
            while (false !== ($row = $this->db->fetchArray($result))) {
                $rows[] = $row;
            }
            if (false === Yaml::saveWrapped($rows, "{$folder}/{$table}.yml.php")) {
                throw new RuntimeException('PTT News could not write its sample data.');
            }
        }

        return $folder;
    }

    private function importSamples(bool $replace): int
    {
        // Read every fixture first so a broken file cannot leave the tables half-cleared.
        $fixtures = [];
        foreach (self::FIXTURES as $table) {
            $rows = Yaml::readWrapped($this->modulePath . "/testdata/{$table}.yml.php");
            if (!is_array($rows) || [] === $rows) {
                throw new RuntimeException('PTT News sample data is incomplete.');
            }
            $fixtures[$table] = $rows;
        }
        // The tutorial is loaded right after the fixtures; validate its files before anything is deleted.
        $this->readTutorialTranslations();

        if (!$this->db->exec('START TRANSACTION')) {
            throw new RuntimeException('PTT News could not start the sample-data import.');
        }

        $inserted = 0;
        try {
            if ($replace) {
                $this->deleteContent();
            }
            foreach ($fixtures as $table => $rows) {
                foreach ($rows as $row) {
                    if (!is_array($row) || !$this->insertRow($table, $row)) {
                        throw new RuntimeException('PTT News could not load its sample data.');
                    }
                    ++$inserted;
                }
            }

            if (!$this->db->exec('COMMIT')) {
                throw new RuntimeException('PTT News could not commit its sample data.');
            }
        } catch (\Throwable $exception) {
            $this->db->exec('ROLLBACK');
            throw $exception;
        }
        $this->grantViewPermissions();

        return $inserted;
    }

    private function deleteContent(): void
    {
        $result = $this->managePermissions
            ? $this->db->query('SELECT category_id FROM `' . $this->db->prefix('pttnews_category') . '`')
            : false;
        if ($result instanceof \mysqli_result) {
            while (false !== ($row = $this->db->fetchArray($result))) {
                Permission::delete((int) $row['category_id']);
            }
        }
        foreach (array_reverse(self::FIXTURES) as $table) {
            if (!$this->db->exec('DELETE FROM `' . $this->db->prefix($table) . '`')) {
                throw new RuntimeException('PTT News could not clear its content.');
            }
        }
    }

    /**
     * Whether the multilingual tutorial article has already been loaded.
     */
    public function tutorialExists(): bool
    {
        return null !== $this->findArticleId(self::TUTORIAL_ARTICLE_SLUG);
    }

    /**
     * Load the multilingual architecture tutorial as a real article, translated
     * into every language shipped under testdata/tutorial, only when it is not
     * already present. Safe to run on a fresh install or an upgraded one.
     *
     * @return int Number of inserted rows, or zero when the tutorial already exists.
     * @throws RuntimeException When the tutorial content is invalid or an insert fails.
     */
    public function loadTutorialIfMissing(): int
    {
        $this->ensure();

        if ($this->tutorialExists()) {
            return 0;
        }

        $translations = $this->readTutorialTranslations();

        if (!$this->db->exec('START TRANSACTION')) {
            throw new RuntimeException('PTT News could not start the tutorial import.');
        }

        $inserted = 0;
        try {
            $now        = time();
            $categoryId = $this->findCategoryId(self::TUTORIAL_CATEGORY_SLUG);
            $createdCategory = null === $categoryId;
            if ($createdCategory) {
                $categoryId = $this->createTutorialCategory($now);
            }

            if (!$this->insertRow('pttnews_article', [
                'category_id'  => $categoryId,
                'slug'         => self::TUTORIAL_ARTICLE_SLUG,
                'uid'          => ($GLOBALS['xoopsUser'] ?? null) instanceof \XoopsUser ? (int) $GLOBALS['xoopsUser']->getVar('uid') : 1,
                'is_published' => 1,
                'publish_at'   => $now,
                'created_at'   => $now,
                'updated_at'   => $now,
            ])) {
                throw new RuntimeException('PTT News could not create the tutorial article.');
            }
            ++$inserted;

            $articleId = $this->findArticleId(self::TUTORIAL_ARTICLE_SLUG);
            if (null === $articleId) {
                throw new RuntimeException('PTT News could not create the tutorial article.');
            }

            foreach ($translations as $translation) {
                if (!$this->insertRow('pttnews_article_tr', [
                    'article_id'       => $articleId,
                    'locale'           => $translation['locale'],
                    'title'            => $translation['title'],
                    'summary'          => $translation['summary'],
                    'body'             => $translation['body'],
                    'meta_title'       => $translation['meta_title'],
                    'meta_description' => $translation['meta_description'],
                ])) {
                    throw new RuntimeException('PTT News could not load the tutorial content.');
                }
                ++$inserted;
            }

            $locales = new ContentLocaleRepository($this->db);
            $locales->seedDefaultsIfEmpty();
            $locales->seedMissingStoredLocales($this->storedTranslationLocales());

            if (!$this->db->exec('COMMIT')) {
                throw new RuntimeException('PTT News could not commit the tutorial import.');
            }
        } catch (\Throwable $exception) {
            $this->db->exec('ROLLBACK');
            throw $exception;
        }
        // A created category uses the default permissions (Permission::grantMissing() seeds them).

        return $inserted;
    }

    private function findCategoryId(string $slug): ?int
    {
        $sql    = 'SELECT category_id FROM `' . $this->db->prefix('pttnews_category')
            . '` WHERE slug = ' . $this->db->quote($slug);
        $result = $this->db->query($sql);
        if (!$this->db->isResultSet($result) || !($result instanceof \mysqli_result)) {
            throw new RuntimeException('PTT News could not inspect its categories.');
        }
        $row = $this->db->fetchArray($result);

        return false === $row ? null : (int) $row['category_id'];
    }

    private function findArticleId(string $slug): ?int
    {
        $sql    = 'SELECT article_id FROM `' . $this->db->prefix('pttnews_article')
            . '` WHERE slug = ' . $this->db->quote($slug);
        $result = $this->db->query($sql);
        if (!$this->db->isResultSet($result) || !($result instanceof \mysqli_result)) {
            throw new RuntimeException('PTT News could not inspect its articles.');
        }
        $row = $this->db->fetchArray($result);

        return false === $row ? null : (int) $row['article_id'];
    }

    /**
     * Create the shared "tutorials" category, reusing the labels already used
     * for the sample-data category of the same slug so the two stay consistent
     * whichever loads first.
     */
    private function createTutorialCategory(int $now): int
    {
        if (!$this->insertRow('pttnews_category', [
            'slug'       => self::TUTORIAL_CATEGORY_SLUG,
            'created_at' => $now,
            'updated_at' => $now,
        ])) {
            throw new RuntimeException('PTT News could not create the tutorial category.');
        }

        $categoryId = $this->findCategoryId(self::TUTORIAL_CATEGORY_SLUG);
        if (null === $categoryId) {
            throw new RuntimeException('PTT News could not create the tutorial category.');
        }

        $labels = [
            'en_US' => ['title' => 'Tutorials', 'description' => 'Practical guides and how-tos.'],
            'de'    => ['title' => 'Anleitungen', 'description' => 'Praktische Anleitungen und Schritt-für-Schritt-Hilfen.'],
            'ar'    => ['title' => 'الأدلة التعليمية', 'description' => 'أدلة عملية وشروحات خطوة بخطوة.'],
            'fr'    => ['title' => 'Tutoriels', 'description' => 'Guides pratiques et procédures détaillées.'],
            'es'    => ['title' => 'Tutoriales', 'description' => 'Guías prácticas e instrucciones paso a paso.'],
        ];

        foreach ($labels as $locale => $label) {
            if (!$this->insertRow('pttnews_category_tr', [
                'category_id' => $categoryId,
                'locale'      => $locale,
                'title'       => $label['title'],
                'description' => $label['description'],
            ])) {
                throw new RuntimeException('PTT News could not create the tutorial category.');
            }
        }

        return $categoryId;
    }

    /**
     * Read every translated tutorial file under testdata/tutorial and map each
     * language folder name to a canonical locale tag.
     *
     * @return list<array{locale: string, title: string, summary: string, body: string, meta_title: string, meta_description: string}>
     */
    private function readTutorialTranslations(): array
    {
        $dir   = $this->modulePath . '/testdata/tutorial';
        $files = glob($dir . '/*.md');
        if (!is_array($files) || [] === $files) {
            throw new RuntimeException('PTT News tutorial content is unavailable.');
        }

        $translations = [];
        foreach ($files as $file) {
            $folder = pathinfo($file, PATHINFO_FILENAME);
            $tag    = LegacyCodes::toTag($folder);
            if (null === $tag) {
                continue;
            }

            $content = file_get_contents($file);
            if (false === $content || '' === trim($content)) {
                throw new RuntimeException('PTT News tutorial content is unavailable.');
            }

            $parsed             = self::parseTutorial($content);
            $parsed['locale']   = $tag;
            $translations[]     = $parsed;
        }

        if ([] === $translations) {
            throw new RuntimeException('PTT News tutorial content is unavailable.');
        }

        return $translations;
    }

    /**
     * Derive title/summary/meta/body fields from a tutorial markdown file. The
     * files are consistently structured: the first line is a level-1 heading
     * (the title) and the first prose paragraph after it makes a natural
     * summary. `title`/`summary`/`meta_*` are rendered through Smarty's
     * `|escape`, so they must be plain text with markdown syntax stripped;
     * `body` is rendered through ContentPresenter's `body_html` (raw HTML,
     * unescaped), so it is converted from markdown into real HTML here —
     * storing the literal markdown source there would show `#`/`**`/`` ` ``
     * characters verbatim to visitors instead of formatted content.
     *
     * @return array{title: string, summary: string, body: string, meta_title: string, meta_description: string}
     */
    private static function parseTutorial(string $content): array
    {
        $normalized = str_replace("\r\n", "\n", $content);
        $lines      = explode("\n", $normalized);

        $title = 'PTT News Multilingual Tutorial';
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ('' === $trimmed) {
                continue;
            }
            if (1 === preg_match('/^#\s+(.+)$/', $trimmed, $matches)) {
                $title = self::stripInlineMarkdown(trim($matches[1]));
            }
            break;
        }

        $summaryLines = [];
        $capturing    = false;
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ('' === $trimmed || 1 === preg_match('/^#/', $trimmed)) {
                if ($capturing) {
                    break;
                }
                continue;
            }
            $capturing      = true;
            $summaryLines[] = $trimmed;
        }
        $summary = self::stripInlineMarkdown(trim(implode(' ', $summaryLines)));
        if ('' === $summary) {
            $summary = $title;
        }

        $metaTitle = $title;
        if (mb_strlen($metaTitle) > 255) {
            $metaTitle = mb_substr($metaTitle, 0, 255);
        }

        $metaDescription = $summary;
        if (mb_strlen($metaDescription) > 255) {
            $metaDescription = mb_substr($metaDescription, 0, 252) . '...';
        }

        return [
            'title'            => $metaTitle,
            'summary'          => $summary,
            'body'             => self::markdownToHtml($normalized),
            'meta_title'       => $metaTitle,
            'meta_description' => $metaDescription,
        ];
    }

    /**
     * Strip markdown emphasis/code markers, leaving plain text suitable for
     * fields that are rendered escaped (title, summary, meta fields).
     */
    private static function stripInlineMarkdown(string $text): string
    {
        $stripped = preg_replace('/`([^`]+)`/', '$1', $text) ?? $text;
        $stripped = preg_replace('/\*\*([^*]+)\*\*/', '$1', $stripped) ?? $stripped;
        $stripped = preg_replace('/\*([^*]+)\*/', '$1', $stripped) ?? $stripped;

        return trim($stripped);
    }

    /**
     * Minimal, self-contained markdown-to-HTML conversion covering exactly
     * the constructs used by the shipped tutorials: headings, paragraphs,
     * fenced code blocks, ordered/unordered lists, pipe tables, and inline
     * bold/italic/code spans. Not a general-purpose markdown engine.
     */
    private static function markdownToHtml(string $markdown): string
    {
        $lines = explode("\n", $markdown);
        $count = count($lines);
        $html  = [];

        $paragraphBuffer = [];
        $flush = static function () use (&$paragraphBuffer, &$html): void {
            if ([] === $paragraphBuffer) {
                return;
            }
            $text = trim(implode(' ', $paragraphBuffer));
            if ('' !== $text) {
                $html[] = '<p>' . self::inlineMarkdownToHtml($text) . '</p>';
            }
            $paragraphBuffer = [];
        };

        $isListItem = static fn (string $line): bool => 1 === preg_match('/^\s*(?:[-*]|\d+\.)\s+/', $line);

        $i = 0;
        while ($i < $count) {
            $trimmed = trim($lines[$i]);

            if (1 === preg_match('/^```/', $trimmed)) {
                $flush();
                $codeLines = [];
                ++$i;
                while ($i < $count && 0 !== strpos(trim($lines[$i]), '```')) {
                    $codeLines[] = $lines[$i];
                    ++$i;
                }
                ++$i;
                $html[] = '<pre><code>' . htmlspecialchars(implode("\n", $codeLines), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</code></pre>';
                continue;
            }

            if ('' === $trimmed) {
                $flush();
                ++$i;
                continue;
            }

            if (1 === preg_match('/^(#{1,6})\s+(.+)$/', $trimmed, $matches)) {
                $flush();
                $level  = strlen($matches[1]);
                $html[] = '<h' . $level . '>' . self::inlineMarkdownToHtml(trim($matches[2])) . '</h' . $level . '>';
                ++$i;
                continue;
            }

            if (str_contains($trimmed, '|') && $i + 1 < $count && 1 === preg_match('/^\|?[\s:|-]+\|?$/', trim($lines[$i + 1])) && str_contains(trim($lines[$i + 1]), '-')) {
                $flush();
                $headerCells = self::splitTableRow($trimmed);
                $i += 2;
                $bodyRows = [];
                while ($i < $count && '' !== trim($lines[$i]) && str_contains(trim($lines[$i]), '|')) {
                    $bodyRows[] = self::splitTableRow(trim($lines[$i]));
                    ++$i;
                }
                $table = '<table><thead><tr>';
                foreach ($headerCells as $cell) {
                    $table .= '<th>' . self::inlineMarkdownToHtml($cell) . '</th>';
                }
                $table .= '</tr></thead><tbody>';
                foreach ($bodyRows as $row) {
                    $table .= '<tr>';
                    foreach ($row as $cell) {
                        $table .= '<td>' . self::inlineMarkdownToHtml($cell) . '</td>';
                    }
                    $table .= '</tr>';
                }
                $table .= '</tbody></table>';
                $html[] = $table;
                continue;
            }

            if (1 === preg_match('/^([-*]|\d+\.)\s+(.+)$/', $trimmed, $matches)) {
                $flush();
                $ordered = (bool) preg_match('/^\d+\./', $matches[1]);
                $items   = [];
                while ($i < $count && 1 === preg_match('/^\s*(?:[-*]|\d+\.)\s+(.+)$/', $lines[$i], $itemMatch)) {
                    $itemText = trim($itemMatch[1]);
                    ++$i;
                    while ($i < $count && '' !== trim($lines[$i]) && !$isListItem($lines[$i]) && 1 === preg_match('/^\s{2,}\S/', $lines[$i])) {
                        $itemText .= ' ' . trim($lines[$i]);
                        ++$i;
                    }
                    $items[] = $itemText;

                    // Allow a single blank line between "loose" list items
                    // (the tutorials format lists this way); stop the list
                    // once what follows isn't another item of it.
                    $peek = $i;
                    while ($peek < $count && '' === trim($lines[$peek])) {
                        ++$peek;
                    }
                    if ($peek < $count && $isListItem($lines[$peek])) {
                        $i = $peek;
                    }
                }
                $tag    = $ordered ? 'ol' : 'ul';
                $html[] = '<' . $tag . '>' . implode('', array_map(
                    static fn (string $item): string => '<li>' . self::inlineMarkdownToHtml($item) . '</li>',
                    $items,
                )) . '</' . $tag . '>';
                continue;
            }

            $paragraphBuffer[] = $trimmed;
            ++$i;
        }
        $flush();

        return implode("\n", $html);
    }

    /** @return list<string> */
    private static function splitTableRow(string $row): array
    {
        $trimmed = trim(trim($row), '|');

        return array_map('trim', explode('|', $trimmed));
    }

    /**
     * Escape HTML, then apply the small set of inline markdown constructs
     * used by the tutorials (inline code, bold, italic). Code spans are
     * protected first so emphasis markers inside them are left untouched.
     */
    private static function inlineMarkdownToHtml(string $text): string
    {
        $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $codeSpans = [];
        $withCode  = preg_replace_callback('/`([^`]+)`/', static function (array $matches) use (&$codeSpans): string {
            $token             = "\x02CODE" . count($codeSpans) . "\x03";
            $codeSpans[$token] = '<code>' . $matches[1] . '</code>';

            return $token;
        }, $escaped) ?? $escaped;

        $withBold   = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $withCode) ?? $withCode;
        $withItalic = preg_replace('/\*([^*]+)\*/', '<em>$1</em>', $withBold) ?? $withBold;

        return strtr($withItalic, $codeSpans);
    }

    private function countRows(string $table): int
    {
        $sql    = 'SELECT COUNT(*) AS total FROM `' . $this->db->prefix($table) . '`';
        $result = $this->db->query($sql);
        if (!$this->db->isResultSet($result) || !($result instanceof \mysqli_result)) {
            throw new RuntimeException('PTT News could not inspect its database tables.');
        }

        $row = $this->db->fetchArray($result);
        if (false === $row) {
            throw new RuntimeException('PTT News could not inspect its database rows.');
        }

        return (int) $row['total'];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function insertRow(string $table, array $row): bool
    {
        $columns = [];
        $values  = [];
        foreach ($row as $column => $value) {
            if (1 !== preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D', (string) $column)) {
                throw new RuntimeException('PTT News sample data contains an invalid column.');
            }
            $columns[] = '`' . $column . '`';
            $values[]  = $this->db->quote($value);
        }

        $sql = 'INSERT INTO `' . $this->db->prefix($table) . '` ('
            . implode(', ', $columns) . ') VALUES (' . implode(', ', $values) . ')';

        return $this->db->exec($sql);
    }
}
