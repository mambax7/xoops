<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Admin;

use Xoops\Helpers\Utility\Str;
use Xoops\ModuleTools\Internal\Presentation\ObjectValuePresenter;

/** Streams a standards-compliant UTF-8 CSV export without temporary files. */
final class Export
{
    private array|false $outputMethods = false;
    private array $excluded = [];

    public function __construct(
        private readonly \XoopsPersistableObjectHandler $handler,
        private readonly ?\CriteriaElement $criteria = null,
        private readonly array|false $fields = false,
    ) {
    }

    /**
     * Object methods that render a column, by field name (a field without one prints its
     * stored value).
     *
     * @param array<array-key, mixed> $methods
     * @throws \InvalidArgumentException for an unknown field or a non-string method
     */
    public function setOutputMethods(array $methods): void
    {
        if ($methods !== []) {
            $known = $this->handler->create(false)->vars;
            if ($this->fields !== false) {
                $known = array_intersect_key($known, array_flip(array_map(strval(...), $this->fields)));
            }
            foreach ($methods as $field => $method) {
                if (!array_key_exists($field, $known) || !is_string($method)) {
                    throw new \InvalidArgumentException('Expected a string method name for a known export field.');
                }
            }
        }
        $this->outputMethods = $methods;
    }

    /**
     * Stores the map unchecked, as it always has: entries for fields that are not exported are
     * ignored by render(), and so is a method name that is not a string.
     *
     * @deprecated 1.8.0 Misspelled; use setOutputMethods(), which checks the map.
     * @legacy-global-accessor
     *
     * @param array<string, string> $methods
     */
    public function setOuptutMethods(array $methods): void
    {
        if (isset($GLOBALS['xoopsLogger']) && \is_object($GLOBALS['xoopsLogger']) && \method_exists($GLOBALS['xoopsLogger'], 'addDeprecated')) {
            $GLOBALS['xoopsLogger']->addDeprecated('Export::setOuptutMethods() is deprecated since ModuleTools 1.8.0, use setOutputMethods().');
        }
        $this->outputMethods = $methods;
    }
    public function setNotDisplayFields(array|string $fields): void
    {
        $this->excluded = array_values(array_unique([...$this->excluded, ...(array) $fields]));
    }

    public function render(string $filename): never
    {
        if (headers_sent()) {
            throw new \RuntimeException('CSV export headers have already been sent.');
        }
        $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '-', basename($filename)) ?: 'export.csv';
        if (!str_ends_with(strtolower($safeName), '.csv')) {
            $safeName .= '.csv';
        }
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Cache-Control: private, no-store');
        $stream = fopen('php://output', 'wb');
        if (false === $stream) {
            throw new \RuntimeException('Unable to open the CSV output stream.');
        }
        fwrite($stream, "\xEF\xBB\xBF");
        $headerWritten = false;
        foreach ($this->handler->getObjects($this->criteria) as $object) {
            $keys = $this->columnKeys($object->vars);
            if (!$headerWritten) {
                fputcsv($stream, array_map(fn (string $key): string => self::csvCell((string) ($object->vars[$key]['form_caption'] ?? $key)), $keys), escape: '');
                $headerWritten = true;
            }
            $row = [];
            foreach ($keys as $key) {
                $method = false !== $this->outputMethods ? ($this->outputMethods[$key] ?? null) : null;
                // A CSV has no HTML context: stored values, never entities or rendered markup.
                $value = is_string($method) && method_exists($object, $method) ? $object->{$method}() : ObjectValuePresenter::plain($object, $key);
                $row[] = self::csvCell(is_array($value) ? implode(', ', array_map(strval(...), $value)) : (string) $value);
            }
            fputcsv($stream, $row, escape: '');
        }
        fclose($stream);
        exit;
    }

    /**
     * The exported columns: the $fields list in its own order (unknown and repeated names
     * skipped), or every object field in object order; excluded fields left out.
     *
     * @param array<string, mixed> $vars the object's vars
     *
     * @return list<string>
     */
    private function columnKeys(array $vars): array
    {
        $keys = false === $this->fields
            ? array_map(strval(...), array_keys($vars))
            : array_values(array_unique(array_filter(array_map(strval(...), $this->fields), static fn (string $key): bool => array_key_exists($key, $vars))));

        return array_values(array_filter($keys, fn (string $key): bool => !in_array($key, $this->excluded, true)));
    }

    /** Neutralize formula prefixes, including tab/CR/LF, with a leading quote (helpers 1.2 owns the rule). */
    private static function csvCell(string $value): string
    {
        return Str::escapeCsvCell($value);
    }
}
