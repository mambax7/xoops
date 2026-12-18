<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Testdata;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

/**
 * Validates module schemas against a FieldMap and generates deterministic synthetic rows
 * in parent-before-child order via RowWriterInterface.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */
final readonly class Generator
{
    private const ENCODING = 'UTF-8';
    private const MAX_PLANNED_VALUES = 10000;

    /** @var null|\Closure(string): \Faker\Generator */
    private ?\Closure $fakerFactory;

    private FakerAvailability $availability;

    /**
     * @param null|\Closure(string): \Faker\Generator $fakerFactory
     */
    public function __construct(
        private RowWriterInterface $writer,
        ?\Closure $fakerFactory = null,
        ?FakerAvailability $availability = null,
    ) {
        $this->fakerFactory = $fakerFactory;
        $this->availability = $availability ?? new FakerAvailability();
    }

    /**
     * Load config/testdata-map.yml from $modulePath and generate rows for $request.
     *
     * @param null|list<string> $declaredTables
     */
    public function generateForModule(
        string $modulePath,
        GenerationRequest $request,
        ?array $declaredTables = null,
    ): GenerationResult {
        $map = FieldMap::load($modulePath, $request->module, $declaredTables);

        return $this->generate($map, $request);
    }

    /**
     * Names of tables that Replace mode will clear (dependents first), for confirmation prompts.
     *
     * @return list<string>
     */
    public function affectedTablesForReplace(FieldMap $map): array
    {
        return \array_map(static fn (TableSpec $t): string => $t->name(), $map->replaceableTables());
    }

    /**
     * Return any tables involved in this run whose storage engine is not InnoDB.
     *
     * @return array<string, ?string>
     */
    public function inspectNonTransactionalTables(FieldMap $map, GenerationMode $mode): array
    {
        $targets = GenerationMode::Replace === $mode ? $map->replaceableTables() : $map->generatedTables();
        $nonTransactional = [];
        foreach ($targets as $table) {
            $engine = $this->writer->getStorageEngine($table->name());
            if ('INNODB' !== $engine) {
                $nonTransactional[$table->name()] = $engine;
            }
        }

        return $nonTransactional;
    }

    /**
     * Validate everything up front, then clear (on Replace) and insert rows in parent-first order.
     *
     * @param null|array<string, ?string> $confirmedEngines Non-InnoDB tables shown at confirmation.
     */
    public function generate(FieldMap $map, GenerationRequest $request, ?array $confirmedEngines = null): GenerationResult
    {
        if ($map->module() !== $request->module) {
            throw new GeneratorException(
                \sprintf('Field map module "%s" does not match request module "%s".', $map->module(), $request->module)
            );
        }

        $locale = $map->localeFor($request->language);
        if (null === $locale) {
            throw new GeneratorException(\sprintf('Unsupported language "%s" for module "%s".', $request->language, $map->module()));
        }

        if (!$this->availability->hasTextProvider($locale)) {
            throw new GeneratorException(\sprintf('Faker Text provider is unavailable for locale "%s".', $locale));
        }

        $tableColumns  = $this->validateSchemas($map, $request);
        $untransacted  = $this->inspectNonTransactionalTables($map, $request->mode);
        if (GenerationMode::Replace === $request->mode && null !== $confirmedEngines && $confirmedEngines !== $untransacted) {
            throw new GeneratorException('A storage engine changed. Review the replacement again.');
        }
        $transactional = [] === $untransacted;
        $warnings      = [] === $untransacted ? [] : [$this->nonTransactionalWarning($untransacted)];

        $seed = $request->seed ?? \random_int(GenerationRequest::MIN_SEED, GenerationRequest::MAX_SEED);
        $faker = null !== $this->fakerFactory ? ($this->fakerFactory)($locale) : \Faker\Factory::create($locale);
        $faker->seed($seed);

        $clearedTables = [];
        $rowsInserted  = [];
        $insertedKeys  = [];
        foreach ($map->generatedTables() as $tableSpec) {
            $rowsInserted[$tableSpec->name()] = 0;
            $insertedKeys[$tableSpec->name()] = [];
        }

        if ($transactional) {
            $this->writer->beginTransaction();
        }

        try {
            if ($transactional) {
                // Recheck the schema and engines under transaction metadata locks before clearing rows.
                $tableColumns = $this->validateSchemas($map, $request);
            }
            $uniqueValues = $this->prepareUniquenessState($map, $request, $faker, $tableColumns);
            if ($untransacted !== $this->inspectNonTransactionalTables($map, $request->mode)) {
                throw new GeneratorException('A table changed storage engine before generation.');
            }
            if (GenerationMode::Replace === $request->mode) {
                $targets = $map->replaceableTables();
                foreach ($targets as $tableSpec) {
                    $table = $tableSpec->name();
                    if ('MYISAM' !== ($untransacted[$table] ?? null) && !$this->writer->assertNoDeleteCascade($table)) {
                        throw new GeneratorException("Cannot verify incoming foreign keys for $table. Replace requires access to the full InnoDB catalog (PROCESS). No data was changed.");
                    }
                }
                foreach ($targets as $tableSpec) {
                    $this->writer->clearTable($tableSpec->name());
                    $clearedTables[] = $tableSpec->name();
                }
            }

            foreach ($map->generatedTables() as $tableSpec) {
                $tableName = $tableSpec->name();
                $rowCount  = $tableSpec->resolveRowCount($request->count);
                $columns   = $tableColumns[$tableName];

                for ($rowIndex = 0; $rowIndex < $rowCount; ++$rowIndex) {
                    $values = [];
                    foreach ($tableSpec->fields() as $columnName => $fieldSpec) {
                        $values[$columnName] = $this->generateFieldValue(
                            $tableName,
                            $columnName,
                            $fieldSpec,
                            $columns[$columnName],
                            $rowIndex,
                            $insertedKeys,
                            $request,
                            $faker,
                            $uniqueValues,
                        );
                    }

                    $newId = $this->writer->insertRow($tableName, $values);
                    if ($newId < 1) {
                        throw new GeneratorException("No generated identifier was returned for $tableName.");
                    }
                    $insertedKeys[$tableName][] = $newId;
                    ++$rowsInserted[$tableName];
                }
            }

            if ($transactional) {
                $this->writer->commit();
            }
        } catch (\Throwable $failure) {
            if ($transactional) {
                $rolledBack = $this->writer->rollBack();
                if ($rolledBack) {
                    throw new GeneratorException(
                        'Testdata generation failed and its transaction was rolled back: ' . $failure->getMessage(),
                        0,
                        $failure,
                    );
                }

                throw new GeneratorException(
                    'Testdata generation failed and rollback could not be confirmed: ' . $failure->getMessage(),
                    0,
                    $failure,
                );
            }

            throw new GeneratorException(
                \sprintf(
                    'Non-transactional testdata generation failed and could not be rolled back (%s). Cleared tables: %s. Inserted rows: %d. Cause: %s',
                    $this->formatNonTransactionalEngines($untransacted),
                    implode(', ', $clearedTables) ?: 'none',
                    array_sum($rowsInserted),
                    $failure->getMessage(),
                ),
                0,
                $failure,
                $clearedTables,
                $rowsInserted,
            );
        }

        return new GenerationResult(
            $map->module(),
            $request->language,
            $locale,
            $request->mode,
            $seed,
            $rowsInserted,
            $insertedKeys,
            $clearedTables,
            $warnings,
            $transactional,
        );
    }

    /**
     * @return array<string, array<string, ColumnInfo>>
     */
    private function validateSchemas(FieldMap $map, GenerationRequest $request): array
    {
        $allColumns = [];
        $plannedValues = 0;
        $targets    = GenerationMode::Replace === $request->mode ? $map->replaceableTables() : $map->generatedTables();
        foreach ($targets as $tableSpec) {
            $allColumns[$tableSpec->name()] = $this->writer->getTableColumns($tableSpec->name());
        }

        foreach ($map->generatedTables() as $tableSpec) {
            $tableName = $tableSpec->name();
            $columns   = $allColumns[$tableName] ?? $this->writer->getTableColumns($tableName);
            $allColumns[$tableName] = $columns;

            $key = (string) $tableSpec->key();
            if (!isset($columns[$key])) {
                throw new GeneratorException(\sprintf('Generated key "%s.%s" does not exist in table schema.', $tableName, $key));
            }

            if (!$columns[$key]->autoIncrement) {
                throw new GeneratorException("The generated key $tableName.$key must be auto-incrementing.");
            }

            $planned = $tableSpec->resolveRowCount($request->count);
            if ($planned > GenerationRequest::MAX_COUNT) {
                throw new GeneratorException(\sprintf(
                    'Planned row count for "%s" must not exceed %d.',
                    $tableName,
                    GenerationRequest::MAX_COUNT
                ));
            }
            $fields = $tableSpec->fields();
            foreach ($fields as $columnName => $fieldSpec) {
                if (\in_array($fieldSpec->kind(), [FieldSpec::KIND_UNIQUE, FieldSpec::KIND_EMAIL], true)) {
                    $plannedValues += $planned;
                    if ($plannedValues > self::MAX_PLANNED_VALUES) {
                        throw new GeneratorException(\sprintf(
                            'A generation plan can reserve at most %d unique and email values across all tables.',
                            self::MAX_PLANNED_VALUES
                        ));
                    }
                }
                if (!isset($columns[$columnName])) {
                    throw new GeneratorException(\sprintf('Unknown column "%s.%s" in field map.', $tableName, $columnName));
                }
                $colInfo = $columns[$columnName];
                if ($colInfo->generated) {
                    throw new GeneratorException(\sprintf('Cannot write to generated column "%s.%s".', $tableName, $columnName));
                }

                $this->validateFieldAgainstColumn($tableName, $columnName, $fieldSpec, $colInfo, $request);
            }

            foreach ($columns as $colName => $colInfo) {
                if ($colInfo->required && \strtolower($colName) !== \strtolower($key) && !isset($fields[$colName])) {
                    throw new GeneratorException(\sprintf('Missing required column "%s.%s" in field map.', $tableName, $colName));
                }
            }
        }

        return $allColumns;
    }

    private function validateFieldAgainstColumn(
        string $tableName,
        string $columnName,
        FieldSpec $spec,
        ColumnInfo $colInfo,
        GenerationRequest $request,
    ): void {
        if (
            \in_array($spec->kind(), [FieldSpec::KIND_TEXT, FieldSpec::KIND_EMAIL, FieldSpec::KIND_UNIQUE], true)
            && !\preg_match('/^(?:(?:var)?char\(|(?:tiny|medium|long)?text$)/D', $colInfo->type)
        ) {
            throw new GeneratorException("String provider requires a character or text column for $tableName.$columnName.");
        }
        if (
            \in_array($spec->kind(), [FieldSpec::KIND_INT, FieldSpec::KIND_DATE, FieldSpec::KIND_REF, FieldSpec::KIND_USER], true)
            && (null === $colInfo->intMin || null === $colInfo->intMax)
        ) {
            throw new GeneratorException("Numeric provider requires an integer column for $tableName.$columnName.");
        }

        switch ($spec->kind()) {
            case FieldSpec::KIND_LITERAL:
                if (!$colInfo->fitsValue($spec->literalValue())) {
                    throw new GeneratorException(\sprintf('Literal value does not fit column "%s.%s".', $tableName, $columnName));
                }
                return;
            case FieldSpec::KIND_INT:
                if (!$colInfo->fitsIntRange($spec->intMin(), $spec->intMax())) {
                    throw new GeneratorException(\sprintf('Integer range [%d, %d] does not fit column "%s.%s".', $spec->intMin(), $spec->intMax(), $tableName, $columnName));
                }
                return;
            case FieldSpec::KIND_CHOICE:
                foreach ($spec->choices() as $choice) {
                    if (!$colInfo->fitsValue($choice)) {
                        throw new GeneratorException(\sprintf('Choice value does not fit column "%s.%s".', $tableName, $columnName));
                    }
                }
                return;
            case FieldSpec::KIND_DATE:
                $minTs = $this->resolveDateBound($spec->dateMinBound(), $request->referenceTime)->getTimestamp();
                $maxTs = $this->resolveDateBound($spec->dateMaxBound(), $request->referenceTime)->getTimestamp();
                if ($minTs > $maxTs || !$colInfo->fitsIntRange($minTs, $maxTs)) {
                    throw new GeneratorException(\sprintf('Date timestamp range does not fit column "%s.%s".', $tableName, $columnName));
                }
                return;
            case FieldSpec::KIND_TEXT:
                if (null !== $colInfo->maxLength && $spec->textLimit() > $colInfo->maxLength) {
                    throw new GeneratorException(\sprintf('Text limit %d exceeds column "%s.%s" length %d.', $spec->textLimit(), $tableName, $columnName, $colInfo->maxLength));
                }
                return;
            case FieldSpec::KIND_USER:
                if (!$colInfo->fitsValue($request->actorUid)) {
                    throw new GeneratorException(\sprintf('Actor UID %d does not fit column "%s.%s".', $request->actorUid, $tableName, $columnName));
                }
                return;
            case FieldSpec::KIND_EMAIL:
                if (null !== $colInfo->maxLength && $colInfo->maxLength < 1 + \strlen(EmailProvider::DOMAIN) + 1) {
                    throw new GeneratorException(\sprintf('Column "%s.%s" length %d is too short for @%s.', $tableName, $columnName, $colInfo->maxLength, EmailProvider::DOMAIN));
                }
                return;
            case FieldSpec::KIND_UNIQUE:
                return;
            case FieldSpec::KIND_REF:
                if (!$colInfo->fitsIntRange(1, 2147483647)) {
                    throw new GeneratorException(\sprintf('Reference column "%s.%s" must accept positive integer IDs.', $tableName, $columnName));
                }
                return;
        }
    }

    /**
     * @param array<string, array<string, ColumnInfo>> $columns
     * @return array<string, list<string>>
     */
    private function prepareUniquenessState(FieldMap $map, GenerationRequest $request, \Faker\Generator $faker, array $columns): array
    {
        $uniqueValues = [];
        foreach ($map->generatedTables() as $tableSpec) {
            $table = $tableSpec->name();
            $count = $tableSpec->resolveRowCount($request->count);
            foreach ($tableSpec->fields() as $column => $field) {
                if (!\in_array($field->kind(), [FieldSpec::KIND_UNIQUE, FieldSpec::KIND_EMAIL], true)) {
                    continue;
                }
                $info = $columns[$table][$column];
                $key = $table . '.' . $column;
                $emails = FieldSpec::KIND_EMAIL === $field->kind() ? new EmailProvider($faker) : null;
                $values = [];
                $attempts = 0;
                while (\count($values) < $count) {
                    $needed = $count - \count($values);
                    $batch = [];
                    // Probe ahead for dense sequences. Never exhaust a narrow email column speculatively.
                    $limit = \min(64, null === $emails ? \max($needed, $attempts) : $needed);
                    while (\count($batch) < $limit && $attempts < self::MAX_PLANNED_VALUES) {
                        ++$attempts;
                        if (null !== $emails) {
                            $batch[] = $emails->generate($info->maxLength ?? \PHP_INT_MAX);
                            continue;
                        }
                        $value = $field->uniquePrefix() . '-' . $attempts;
                        if (!$info->fitsValue($value)) {
                            if ([] === $batch) {
                                throw new GeneratorException("Unique sequence exceeds the length of $key.");
                            }
                            break;
                        }
                        $batch[] = $value;
                    }
                    if ([] === $batch) {
                        throw new GeneratorException("Candidate search limit reached for $key. No rows were written.");
                    }
                    if (GenerationMode::Add === $request->mode) {
                        $batch = $this->writer->availableValues($table, $column, $batch);
                    }
                    foreach (\array_slice($batch, 0, $needed) as $value) {
                        $values[] = $value;
                    }
                }
                $uniqueValues[$key] = $values;
            }
        }

        return $uniqueValues;
    }

    /**
     * @param array<string, list<int>>         $insertedKeys
     * @param array<string, list<string>>    $uniqueValues
     */
    private function generateFieldValue(
        string $tableName,
        string $columnName,
        FieldSpec $spec,
        ColumnInfo $colInfo,
        int $rowIndex,
        array $insertedKeys,
        GenerationRequest $request,
        \Faker\Generator $faker,
        array $uniqueValues,
    ): mixed {
        return match ($spec->kind()) {
            FieldSpec::KIND_LITERAL => $spec->literalValue(),
            FieldSpec::KIND_REF     => $this->nextRefKey($insertedKeys, $spec->refTable(), $rowIndex),
            FieldSpec::KIND_TEXT    => $this->generatePlainText($faker, $spec->textLimit(), $colInfo),
            FieldSpec::KIND_DATE    => $this->generateTimestamp($faker, $spec, $request->referenceTime),
            FieldSpec::KIND_INT     => $faker->numberBetween($spec->intMin(), $spec->intMax()),
            FieldSpec::KIND_CHOICE  => $faker->randomElement($spec->choices()),
            FieldSpec::KIND_USER    => $request->actorUid,
            FieldSpec::KIND_UNIQUE, FieldSpec::KIND_EMAIL => $uniqueValues[$tableName . '.' . $columnName][$rowIndex],
            default                 => throw new GeneratorException(\sprintf('Unsupported field spec kind "%s".', $spec->kind())),
        };
    }

    /**
     * @param array<string, list<int>> $insertedKeys
     */
    private function nextRefKey(array $insertedKeys, string $refTable, int $rowIndex): int
    {
        $keys = $insertedKeys[$refTable] ?? [];
        if ([] === $keys) {
            throw new GeneratorException(\sprintf('Referenced table "%s" has no generated keys.', $refTable));
        }

        return $keys[$rowIndex % \count($keys)];
    }

    private function generatePlainText(\Faker\Generator $faker, int $maxChars, ColumnInfo $column): string
    {
        $text = (string) $faker->realText(\max(10, $maxChars));
        $text = \trim((string) \preg_replace('/\s+/u', ' ', $text));
        if (\mb_strlen($text, self::ENCODING) > $maxChars) {
            $text = \rtrim(\mb_substr($text, 0, $maxChars, self::ENCODING));
        }

        if (null !== $column->maxLength && \str_ends_with($column->type, 'text')) {
            $text = \rtrim(\mb_strcut($text, 0, $column->maxLength, self::ENCODING));
        }

        return $text;
    }

    private function generateTimestamp(
        \Faker\Generator $faker,
        FieldSpec $spec,
        \DateTimeImmutable $referenceTime,
    ): int {
        $minDt = $this->resolveDateBound($spec->dateMinBound(), $referenceTime);
        $maxDt = $this->resolveDateBound($spec->dateMaxBound(), $referenceTime);
        $minTs = $minDt->getTimestamp();
        $maxTs = $maxDt->getTimestamp();

        if ($minTs === $maxTs) {
            return $minTs;
        }

        $dt = $faker->dateTimeBetween(
            \DateTime::createFromImmutable($minDt),
            \DateTime::createFromImmutable($maxDt),
            'UTC',
        );

        return $dt->getTimestamp();
    }

    private function resolveDateBound(string|int $bound, \DateTimeImmutable $referenceTime): \DateTimeImmutable
    {
        if (\is_int($bound)) {
            return $referenceTime->setTimestamp($bound);
        }
        if ('now' === \strtolower(\trim($bound))) {
            return $referenceTime;
        }
        $ts = \strtotime($bound, $referenceTime->getTimestamp());
        if (false === $ts) {
            throw new GeneratorException(\sprintf('Invalid date bound "%s".', $bound));
        }

        return $referenceTime->setTimestamp($ts);
    }

    /**
     * @param array<string, ?string> $engines
     */
    private function nonTransactionalWarning(array $engines): string
    {
        return \sprintf(
            'Non-transactional storage engine(s) in use (%s); writes cannot be rolled back automatically if a write fails.',
            $this->formatNonTransactionalEngines($engines),
        );
    }

    /**
     * @param array<string, ?string> $engines
     */
    private function formatNonTransactionalEngines(array $engines): string
    {
        return \implode(', ', \array_map(
            static fn (string $table, ?string $engine): string => null === $engine ? "$table uses unknown engine" : "$table uses $engine",
            \array_keys($engines),
            $engines,
        ));
    }
}
