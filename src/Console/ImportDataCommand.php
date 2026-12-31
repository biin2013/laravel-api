<?php

namespace Biin2013\LaravelApi\Console;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Builder as SchemaBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Imports structured PHP data into a database table.
 *
 * The PHP file returns ['config' => [...], 'data' => [...]]; all behaviour is
 * configured in the file itself. Rows are matched by one or more unique fields:
 * a match is updated, a miss is inserted. Optionally, existing rows that were
 * neither inserted nor updated can be deleted in the same transaction.
 */
class ImportDataCommand extends Command
{
    protected $signature = 'api:data:import
                            {file : PHP file returning ["config" => ..., "data" => ...]}
                            {--delete-missing : Delete existing rows not matched by this import}
                            {--no-delete-missing : Keep existing rows not matched by this import}
                            {--dry-run : Report actions without writing to the database}';

    protected $description = 'Import data from a structured PHP file (config + data) into a database table';

    private const META_KEYS = ['_depth', '_order', '_path', '_parent_path', '_parent_key'];

    public function handle(): int
    {
        try {
            $payload = $this->readPayload((string) $this->argument('file'));
            $config = $this->applySchema($this->normalizeConfig($payload['config']));
            $deleteMissing = $this->resolveDeleteMissing($config);
            $dryRun = (bool) $this->option('dry-run');

            $result = $this->runImport($config, $payload['data'], $deleteMissing, $dryRun);
        } catch (Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        $label = $dryRun ? 'Dry run' : 'Import';
        $this->info(sprintf(
            '%s complete: %d inserted, %d updated, %d deleted.',
            $label,
            $result['inserted'],
            $result['updated'],
            $result['deleted']
        ));

        if ($this->output->isVerbose() && $result['entries'] !== []) {
            $this->table(
                ['Path', 'Action', 'ID'],
                array_map(
                    static fn (array $entry): array => [$entry['path'], $entry['action'], $entry['id']],
                    $result['entries']
                )
            );
        }

        return self::SUCCESS;
    }

    /**
     * @return array{config: array<string, mixed>, data: array<int|string, mixed>}
     */
    private function readPayload(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException("Import file [{$path}] does not exist or is not readable.");
        }

        $payload = require $path;

        if (!is_array($payload)) {
            throw new InvalidArgumentException("Import file [{$path}] must return an array.");
        }
        if (!isset($payload['config']) || !is_array($payload['config'])) {
            throw new InvalidArgumentException("Import file [{$path}] must return a \"config\" array.");
        }
        if (!array_key_exists('data', $payload) || !is_array($payload['data'])) {
            throw new InvalidArgumentException("Import file [{$path}] must return a \"data\" array.");
        }

        return ['config' => $payload['config'], 'data' => $payload['data']];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function normalizeConfig(array $input): array
    {
        $table = trim((string) ($input['table'] ?? ''));
        if ($table === '') {
            throw new InvalidArgumentException('Import config requires "table".');
        }

        $primaryKey = isset($input['primary_key']) ? trim((string) $input['primary_key']) : '';
        if ($primaryKey === '' && array_key_exists('primary_key', $input) && $input['primary_key'] !== null) {
            throw new InvalidArgumentException('Import config "primary_key" must not be empty.');
        }

        $unique = $this->stringList($input['unique'] ?? null, 'unique');
        if ($unique === []) {
            throw new InvalidArgumentException('Import config requires at least one "unique" field.');
        }

        // Immutable fields default to the (detected) primary key; resolved in applySchema().
        $immutable = array_key_exists('immutable', $input) && $input['immutable'] !== null
            ? $this->stringList($input['immutable'], 'immutable')
            : null;

        $update = array_key_exists('update', $input) && $input['update'] !== null
            ? $this->stringList($input['update'], 'update')
            : null;

        $childrenKey = array_key_exists('children_key', $input)
            ? ($input['children_key'] === null || $input['children_key'] === false
                ? ''
                : trim((string) $input['children_key']))
            : 'children';

        $parentKey = $this->stringList($input['parent_key'] ?? [], 'parent_key');
        if ($parentKey === []) {
            $parentKey = [$unique[0]];
        }

        $maxDepth = (int) ($input['max_depth'] ?? 50);
        if ($maxDepth < 1) {
            throw new InvalidArgumentException('Import config "max_depth" must be a positive integer.');
        }

        return [
            'table' => $table,
            'connection' => isset($input['connection']) && $input['connection'] !== ''
                ? (string) $input['connection']
                : null,
            'unique' => $unique,
            'primary_key' => $primaryKey === '' ? null : $primaryKey,
            'immutable' => $immutable,
            'update' => $update,
            'children_key' => $childrenKey,
            'parent_column' => isset($input['parent_column']) && $input['parent_column'] !== ''
                ? (string) $input['parent_column']
                : null,
            'parent_key' => $parentKey,
            'parent_lookup' => array_diff($parentKey, $unique) === []
                ? $parentKey
                : array_slice($unique, 0, count($parentKey)),
            'level_column' => isset($input['level_column']) && $input['level_column'] !== ''
                ? (string) $input['level_column']
                : null,
            'path_column' => isset($input['path_column']) && $input['path_column'] !== ''
                ? (string) $input['path_column']
                : null,
            'sort_column' => isset($input['sort_column']) && $input['sort_column'] !== ''
                ? (string) $input['sort_column']
                : null,
            'path_separator' => (string) ($input['path_separator'] ?? '/'),
            'computed' => is_array($input['computed'] ?? null) ? $input['computed'] : [],
            'timestamps' => (bool) ($input['timestamps'] ?? true),
            'delete_missing' => (bool) ($input['delete_missing'] ?? true),
            'soft_delete' => array_key_exists('soft_delete', $input) && $input['soft_delete'] !== null
                ? (bool) $input['soft_delete']
                : null,
            'max_depth' => $maxDepth,
        ];
    }

    /**
     * Resolves primary key, timestamp columns and soft-delete behaviour from the table schema.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private function applySchema(array $config): array
    {
        $schema = Schema::connection($config['connection']);
        $table = (string) $config['table'];
        $columnMap = [];
        $autoIncrementColumn = null;
        foreach ($schema->getColumns($table) as $column) {
            $name = (string) $column['name'];
            $columnMap[strtolower($name)] = $name;
            if ($column['auto_increment'] === true) {
                $autoIncrementColumn = $name;
            }
        }
        $config['auto_increment_column'] = $autoIncrementColumn;

        $config['primary_key'] = $config['primary_key']
            ?? $this->detectPrimaryKey($schema, $table, $columnMap, $autoIncrementColumn);
        $config['immutable'] = $config['immutable'] ?? [$config['primary_key']];

        $config['created_at_column'] = $config['timestamps'] ? ($columnMap['created_at'] ?? null) : null;
        $config['updated_at_column'] = $config['timestamps'] ? ($columnMap['updated_at'] ?? null) : null;

        $hasDeletedAt = isset($columnMap['deleted_at']);
        if ($config['soft_delete'] === true && !$hasDeletedAt) {
            throw new InvalidArgumentException(
                "Import config \"soft_delete\" requires a [deleted_at] column in table [{$table}]."
            );
        }
        $config['deleted_at_column'] = ($config['soft_delete'] ?? $hasDeletedAt) && $hasDeletedAt
            ? $columnMap['deleted_at']
            : null;

        return $config;
    }

    /**
     * @param array<string, string> $columnMap
     */
    private function detectPrimaryKey(
        SchemaBuilder $schema,
        string $table,
        array $columnMap,
        ?string $autoIncrementColumn
    ): string {
        try {
            $indexes = $schema->getIndexes($table);
        } catch (Throwable) {
            $indexes = [];
        }

        foreach ($indexes as $index) {
            if ($index['primary'] !== true) {
                continue;
            }
            $columns = $index['columns'];
            if (count($columns) > 1) {
                throw new InvalidArgumentException(
                    "Table [{$table}] has a composite primary key [" . implode(', ', $columns)
                    . ']; specify "primary_key" in import config.'
                );
            }
            if ($columns !== []) {
                return $columns[0];
            }
        }

        if ($autoIncrementColumn !== null) {
            return $autoIncrementColumn;
        }

        if (isset($columnMap['id'])) {
            return $columnMap['id'];
        }

        throw new InvalidArgumentException(
            "Cannot detect primary key for table [{$table}]; specify \"primary_key\" in import config."
        );
    }

    /**
     * @param array<string, mixed> $config
     */
    private function resolveDeleteMissing(array $config): bool
    {
        if ($this->option('delete-missing') && $this->option('no-delete-missing')) {
            throw new InvalidArgumentException('Use either --delete-missing or --no-delete-missing, not both.');
        }
        if ($this->option('delete-missing')) {
            return true;
        }
        if ($this->option('no-delete-missing')) {
            return false;
        }

        return $config['delete_missing'];
    }

    /**
     * @param array<string, mixed> $config
     * @param array<int|string, mixed> $data
     * @return array{inserted: int, updated: int, deleted: int, entries: list<array{path: string, action: string, id: mixed}>}
     */
    private function runImport(array $config, array $data, bool $deleteMissing, bool $dryRun): array
    {
        $execute = function () use ($config, $data, $deleteMissing, $dryRun): array {
            $flattened = $this->flatten($data, $config);
            $entries = [];
            $inserted = 0;
            $updated = 0;
            $deleted = 0;
            $matchedIds = [];
            $idByParentKey = [];
            $seenSignatures = [];

            foreach ($flattened as $item) {
                $meta = $item['meta'];
                $row = $this->resolveComputed($item['data'], $meta, $config);
                $row = $this->applyHierarchy($row, $meta, $config, $idByParentKey, $dryRun);

                $uniqueValues = $this->extractUnique($row, $config, (string) $meta['path']);
                $signature = self::signature($uniqueValues);
                $insert = $this->buildInsertValues($row, $config);
                $updateValues = $this->buildUpdateValues($insert, $uniqueValues, $config);

                $query = $this->query($config);
                $repeatedInDryRun = $dryRun && isset($seenSignatures[$signature]);
                $existing = $repeatedInDryRun ? null : (clone $query)->where($uniqueValues)->first();
                $trashed = false;

                if ($existing === null && !$repeatedInDryRun && $config['deleted_at_column'] !== null) {
                    $trashedRow = $this->query($config, true)
                        ->whereNotNull($config['deleted_at_column'])
                        ->where($uniqueValues)
                        ->first();
                    if ($trashedRow !== null) {
                        $existing = $trashedRow;
                        $trashed = true;
                    }
                }

                if ($existing !== null) {
                    $id = $existing->{$config['primary_key']} ?? null;
                    $this->assertImmutableUnchanged($existing, $insert, $config, (string) $meta['path']);

                    if ($trashed) {
                        $updateValues[$config['deleted_at_column']] = null;
                    }
                    if (!$dryRun && $updateValues !== []) {
                        $this->query($config, true)->where($uniqueValues)->update($updateValues);
                    }

                    $action = 'updated';
                    $updated++;
                    if ($id !== null) {
                        $matchedIds[(string) $id] = true;
                    }
                } else {
                    $id = $dryRun ? null : $query->insertGetId($insert);
                    if (!$dryRun && array_key_exists($config['primary_key'], $insert)) {
                        $id = $insert[$config['primary_key']];
                    } elseif (!$dryRun && $config['primary_key'] !== $config['auto_increment_column']) {
                        $id = $this->query($config, true)->where($uniqueValues)->value($config['primary_key']);
                    }
                    $action = $repeatedInDryRun ? 'updated' : 'inserted';
                    $repeatedInDryRun ? $updated++ : $inserted++;
                    if ($id !== null) {
                        $matchedIds[(string) $id] = true;
                    }
                }
                $seenSignatures[$signature] = true;

                $ownKey = $this->extractKey($row, $config['parent_lookup']);
                if ($ownKey !== null) {
                    $idByParentKey[self::signature($ownKey)] = $id;
                }

                $entries[] = ['path' => (string) $meta['path'], 'action' => $action, 'id' => $id];
            }

            if ($deleteMissing) {
                $missingIds = $this->findMissingIds($matchedIds, $config);
                $deleted = count($missingIds);
                if (!$dryRun) {
                    $this->deleteRows($missingIds, $config);
                }
                foreach ($missingIds as $id) {
                    $entries[] = ['path' => '(deleted)', 'action' => 'deleted', 'id' => $id];
                }
            }

            return ['inserted' => $inserted, 'updated' => $updated, 'deleted' => $deleted, 'entries' => $entries];
        };

        return $dryRun ? $execute() : DB::connection($config['connection'])->transaction($execute);
    }

    /**
     * @param array<mixed> $rows
     * @param array<string, mixed> $config
     * @return list<array{data: array<string, mixed>, meta: array<string, mixed>}>
     */
    private function flatten(array $rows, array $config): array
    {
        return $this->walkTree($rows, $config, null, 0, '', '(root)');
    }

    /**
     * @param array<mixed> $rows
     * @param array<string, mixed> $config
     * @param array<mixed>|null $parentKey
     * @return list<array{data: array<string, mixed>, meta: array<string, mixed>}>
     */
    private function walkTree(
        array $rows,
        array $config,
        ?array $parentKey,
        int $depth,
        string $parentPath,
        string $location
    ): array {
        if ($depth > $config['max_depth']) {
            throw new InvalidArgumentException(
                "Import data at [{$location}] exceeds max_depth={$config['max_depth']} (possible cyclic reference)."
            );
        }

        $flattened = [];
        $order = 0;
        $virtualParentKey = array_diff($config['parent_key'], $config['unique']) !== [];

        foreach ($rows as $index => $row) {
            $path = $location . '[' . $index . ']';
            if (!is_array($row) || $row === [] || array_is_list($row)) {
                throw new InvalidArgumentException("Import row at [{$path}] must be a non-empty associative array.");
            }

            $children = [];
            if ($config['children_key'] !== '' && array_key_exists($config['children_key'], $row)) {
                $children = $row[$config['children_key']];
                if (!is_array($children)) {
                    throw new InvalidArgumentException("Import \"children_key\" at [{$path}] must be an array.");
                }
                unset($row[$config['children_key']]);
            }

            $ownKey = $this->extractKey($row, $config['parent_lookup']);
            $label = $ownKey !== null
                ? implode($config['path_separator'], array_map(static fn (mixed $v): string => (string) $v, $ownKey))
                : (string) $index;
            $currentPath = $parentPath === '' ? $label : $parentPath . $config['path_separator'] . $label;

            $flattened[] = [
                'data' => $row,
                'meta' => [
                    'depth' => $depth,
                    'order' => $order++,
                    'path' => $currentPath,
                    'parent_path' => $parentPath,
                    'parent_key' => $parentKey ?? ($virtualParentKey
                        ? $this->extractKey($row, $config['parent_key'])
                        : null),
                ],
            ];

            if ($children !== []) {
                foreach ($this->walkTree(
                    $children,
                    $config,
                    $ownKey,
                    $depth + 1,
                    $currentPath,
                    $path . '.' . $config['children_key']
                ) as $nested) {
                    $flattened[] = $nested;
                }
            }
        }

        return $flattened;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $meta
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private function resolveComputed(array $data, array $meta, array $config): array
    {
        $context = $data;
        foreach ($meta as $key => $value) {
            $context['_' . $key] = $value;
        }

        $resolved = [];
        foreach (array_keys($config['computed']) as $field) {
            $this->resolveField((string) $field, $context, $meta, $config, $resolved, []);
        }

        return array_merge($context, $resolved);
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, mixed> $meta
     * @param array<string, mixed> $config
     * @param array<string, mixed> $resolved
     * @param list<string> $stack
     */
    private function resolveField(
        string $field,
        array $context,
        array $meta,
        array $config,
        array &$resolved,
        array $stack
    ): mixed {
        if (array_key_exists($field, $resolved)) {
            return $resolved[$field];
        }
        if (in_array($field, $stack, true)) {
            throw new InvalidArgumentException(
                'Cyclic computed field dependency: ' . implode(' -> ', [...$stack, $field])
            );
        }

        $stack[] = $field;
        $resolved[$field] = $this->evaluate($config['computed'][$field], $context, $meta, $config, $resolved, $stack);

        return $resolved[$field];
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, mixed> $meta
     * @param array<string, mixed> $config
     * @param array<string, mixed> $resolved
     * @param list<string> $stack
     */
    private function evaluate(
        mixed $rule,
        array $context,
        array $meta,
        array $config,
        array &$resolved,
        array $stack
    ): mixed {
        if (is_callable($rule) && !is_array($rule)) {
            return $rule($context, $meta);
        }

        if (is_array($rule) && $rule !== [] && is_string($rule[0]) && $this->isBuiltin($rule[0])) {
            $builtin = strtolower((string) array_shift($rule));
            $args = array_map(
                fn (mixed $arg): mixed => $this->substitute($arg, $context, $meta, $config, $resolved, $stack),
                $rule
            );

            return $this->callBuiltin($builtin, $args);
        }

        return $this->substitute($rule, $context, $meta, $config, $resolved, $stack);
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, mixed> $meta
     * @param array<string, mixed> $config
     * @param array<string, mixed> $resolved
     * @param list<string> $stack
     */
    private function substitute(
        mixed $value,
        array $context,
        array $meta,
        array $config,
        array &$resolved,
        array $stack
    ): mixed {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = $this->substitute($item, $context, $meta, $config, $resolved, $stack);
            }
            return $value;
        }

        if (!is_string($value) || !str_contains($value, '{')) {
            return $value;
        }

        return preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)}/',
            function (array $matches) use ($context, $meta, $config, &$resolved, $stack): string {
                $field = $matches[1];
                $computedValue = array_key_exists($field, $config['computed'])
                    ? $this->resolveField($field, $context, $meta, $config, $resolved, $stack)
                    : ($context[$field] ?? null);

                if ($computedValue === null) {
                    return '';
                }
                if (!is_scalar($computedValue)) {
                    throw new InvalidArgumentException("Computed placeholder {{$field}} must resolve to a scalar value.");
                }

                return (string) $computedValue;
            },
            $value
        );
    }

    private function isBuiltin(string $name): bool
    {
        return in_array(strtolower($name), [
            'concat', 'upper', 'lower', 'slug', 'trim', 'default', 'coalesce',
            'int', 'float', 'bool', 'string', 'date', 'explode', 'first',
            'replace', 'substr', 'hash', 'json', 'map',
        ], true);
    }

    /**
     * @param list<mixed> $args
     */
    private function callBuiltin(string $builtin, array $args): mixed
    {
        return match ($builtin) {
            'concat' => implode('', array_map(
                static fn (mixed $v): string => is_scalar($v) ? (string) $v : '',
                $args
            )),
            'upper' => mb_strtoupper($this->asString($args[0] ?? null)),
            'lower' => mb_strtolower($this->asString($args[0] ?? null)),
            'slug' => (string) Str::slug($this->asString($args[0] ?? null)),
            'trim' => trim($this->asString($args[0] ?? null), (string) ($args[1] ?? " \t\n\r\0\x0B")),
            'default', 'coalesce' => $this->firstPresent($args),
            'int' => (int) ($args[0] ?? 0),
            'float' => (float) ($args[0] ?? 0),
            'bool' => (bool) ($args[0] ?? false),
            'string' => $this->asString($args[0] ?? null),
            'date' => $this->formatDate($args[0] ?? null, (string) ($args[1] ?? 'Y-m-d H:i:s')),
            'explode' => explode((string) ($args[1] ?? ','), $this->asString($args[0] ?? null)),
            'first' => $this->firstElement($args[0] ?? null),
            'replace' => str_replace(
                (string) ($args[1] ?? ''),
                (string) ($args[2] ?? ''),
                $this->asString($args[0] ?? null)
            ),
            'substr' => mb_substr(
                $this->asString($args[0] ?? null),
                (int) ($args[1] ?? 0),
                isset($args[2]) ? (int) $args[2] : null
            ),
            'hash' => hash((string) ($args[1] ?? 'sha256'), $this->asString($args[0] ?? null)),
            'json' => json_encode($args, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'map' => $this->mapValue($args),
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $meta
     * @param array<string, mixed> $config
     * @param array<string, mixed> $idByParentKey
     * @return array<string, mixed>
     */
    private function applyHierarchy(
        array $row,
        array $meta,
        array $config,
        array $idByParentKey,
        bool $dryRun
    ): array {
        if ($config['parent_column'] !== null && !array_key_exists($config['parent_column'], $row)) {
            $parentId = null;
            if ($meta['parent_key'] !== null) {
                $parentSignature = self::signature($meta['parent_key']);
                $parentId = array_key_exists($parentSignature, $idByParentKey)
                    ? $idByParentKey[$parentSignature]
                    : $this->query($config)
                        ->where(array_combine($config['parent_lookup'], $meta['parent_key']))
                        ->value($config['primary_key']);

                if ($parentId === null && !$dryRun) {
                    throw new InvalidArgumentException(
                        "Cannot resolve parent row at [{$meta['path']}] with parent_key fields ["
                        . implode(', ', $config['parent_lookup']) . '].'
                    );
                }
            }
            $row[$config['parent_column']] = $parentId;
        }

        $defaults = [
            [$config['level_column'], $meta['depth']],
            [$config['path_column'], $meta['path']],
            [$config['sort_column'], $meta['order']],
        ];
        foreach ($defaults as [$column, $value]) {
            if ($column !== null && !array_key_exists($column, $row)) {
                $row[$column] = $value;
            }
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private function extractUnique(array $row, array $config, string $location): array
    {
        $values = [];
        foreach ($config['unique'] as $field) {
            $value = $row[$field] ?? null;
            if (!is_scalar($value) || $value === '') {
                throw new InvalidArgumentException("Missing or invalid unique field [{$field}] at [{$location}].");
            }
            $values[$field] = $value;
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private function buildInsertValues(array $row, array $config): array
    {
        $virtualKeys = array_diff($config['parent_key'], $config['unique']);
        $insert = [];
        foreach ($row as $key => $value) {
            if (
                in_array($key, self::META_KEYS, true)
                || $key === $config['children_key']
                || in_array($key, $virtualKeys, true)
            ) {
                continue;
            }
            if (is_array($value) || is_object($value)) {
                $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            $insert[(string) $key] = $value;
        }

        if ($config['timestamps']) {
            $now = date('Y-m-d H:i:s');
            if ($config['created_at_column'] !== null) {
                $insert[$config['created_at_column']] ??= $now;
            }
            if ($config['updated_at_column'] !== null) {
                $insert[$config['updated_at_column']] ??= $now;
            }
        }

        return $insert;
    }

    /**
     * @param array<string, mixed> $insert
     * @param array<string, mixed> $uniqueValues
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private function buildUpdateValues(array $insert, array $uniqueValues, array $config): array
    {
        if ($config['update'] === []) {
            $update = [];
        } elseif ($config['update'] === null) {
            $update = array_diff_key($insert, $uniqueValues);
        } else {
            $update = array_intersect_key($insert, array_flip($config['update']));
        }

        foreach ($config['immutable'] as $field) {
            unset($update[$field]);
        }
        foreach (array_keys($uniqueValues) as $field) {
            unset($update[$field]);
        }

        if ($config['timestamps']) {
            if ($config['created_at_column'] !== null) {
                unset($update[$config['created_at_column']]);
            }
            if ($config['updated_at_column'] !== null) {
                $update[$config['updated_at_column']] = date('Y-m-d H:i:s');
            }
        }

        return $update;
    }

    /**
     * @param object $existing
     * @param array<string, mixed> $insert
     * @param array<string, mixed> $config
     */
    private function assertImmutableUnchanged(
        object $existing,
        array $insert,
        array $config,
        string $location
    ): void {
        foreach ($config['immutable'] as $field) {
            if (!array_key_exists($field, $insert)) {
                continue;
            }
            $current = $existing->{$field} ?? null;
            if (!$this->valuesEqual($current, $insert[$field])) {
                throw new InvalidArgumentException(
                    "Cannot change immutable field [{$field}] at [{$location}] "
                    . '(existing: ' . $this->describeValue($current) . ', imported: '
                    . $this->describeValue($insert[$field]) . ').'
                );
            }
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    private function query(array $config, bool $withTrashed = false): Builder
    {
        $query = DB::connection($config['connection'])->table($config['table']);
        if (!$withTrashed && $config['deleted_at_column'] !== null) {
            $query->whereNull($config['deleted_at_column']);
        }

        return $query;
    }

    /**
     * @param array<string, true> $matchedIds
     * @param array<string, mixed> $config
     * @return list<mixed>
     */
    private function findMissingIds(array $matchedIds, array $config): array
    {
        $missing = [];
        foreach ($this->query($config)->pluck($config['primary_key'])->all() as $id) {
            if (!isset($matchedIds[(string) $id])) {
                $missing[] = $id;
            }
        }

        return $missing;
    }

    /**
     * Deletes children before parents so self-referencing foreign keys stay valid.
     *
     * @param list<mixed> $ids
     * @param array<string, mixed> $config
     */
    private function deleteRows(array $ids, array $config): void
    {
        if ($ids === []) {
            return;
        }

        $primaryKey = $config['primary_key'];
        $parentColumn = $config['parent_column'];
        $delete = function (array $ids) use ($config, $primaryKey): void {
            $query = $this->query($config)->whereIn($primaryKey, $ids);
            if ($config['deleted_at_column'] !== null) {
                $now = date('Y-m-d H:i:s');
                $values = [$config['deleted_at_column'] => $now];
                if ($config['updated_at_column'] !== null) {
                    $values[$config['updated_at_column']] = $now;
                }
                $query->update($values);
                return;
            }
            $query->delete();
        };

        if ($parentColumn === null) {
            $delete($ids);
            return;
        }

        $remaining = $this->query($config)
            ->whereIn($primaryKey, $ids)
            ->pluck($parentColumn, $primaryKey)
            ->all();

        while ($remaining !== []) {
            $referenced = array_fill_keys(
                array_values(array_filter($remaining, static fn (mixed $parentId): bool => $parentId !== null)),
                true
            );
            $deletable = [];
            foreach ($remaining as $id => $parentId) {
                if (!isset($referenced[$id])) {
                    $deletable[] = $id;
                }
            }
            if ($deletable === []) {
                $deletable = array_keys($remaining);
            }

            $delete($deletable);
            foreach ($deletable as $id) {
                unset($remaining[$id]);
            }
        }
    }

    /**
     * @param mixed $value
     * @return list<string>
     */
    private function stringList(mixed $value, string $name): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        if (is_string($value)) {
            $value = explode(',', $value);
        }
        if (!is_array($value)) {
            throw new InvalidArgumentException("Import config \"{$name}\" must be an array or comma-separated string.");
        }

        $result = [];
        foreach ($value as $item) {
            if (!is_string($item) || trim($item) === '') {
                throw new InvalidArgumentException("Import config \"{$name}\" must contain non-empty field names.");
            }
            $field = trim($item);
            if (!in_array($field, $result, true)) {
                $result[] = $field;
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string> $fields
     * @return list<string|int|float>|null
     */
    private function extractKey(array $row, array $fields): ?array
    {
        $values = [];
        foreach ($fields as $field) {
            $value = $row[$field] ?? null;
            if (!is_scalar($value) || $value === '') {
                return null;
            }
            $values[] = $value;
        }

        return $values;
    }

    /**
     * @param array<int|string, mixed> $values
     */
    private static function signature(array $values): string
    {
        return (string) json_encode(array_values($values), JSON_UNESCAPED_UNICODE);
    }

    private function asString(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private function describeValue(mixed $value): string
    {
        return $value === null ? 'null' : (is_scalar($value) ? (string) $value : gettype($value));
    }

    private function valuesEqual(mixed $a, mixed $b): bool
    {
        if ($a === null || $b === null) {
            return $a === $b;
        }

        return is_scalar($a) && is_scalar($b) && (string) $a === (string) $b;
    }

    /**
     * @param list<mixed> $values
     */
    private function firstPresent(array $values): mixed
    {
        foreach ($values as $value) {
            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return $values[array_key_last($values)] ?? null;
    }

    private function firstElement(mixed $value): mixed
    {
        return is_array($value) ? ($value === [] ? null : reset($value)) : $value;
    }

    private function formatDate(mixed $value, string $format): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $date = is_numeric($value)
            ? Carbon::createFromTimestamp((int) $value)
            : Carbon::parse((string) $value);

        return $date->format($format);
    }

    /**
     * @param list<mixed> $args
     */
    private function mapValue(array $args): mixed
    {
        $map = $args[1] ?? [];
        if (!is_array($map)) {
            throw new InvalidArgumentException('Computed built-in "map" requires an array as its second argument.');
        }

        return $map[$this->asString($args[0] ?? null)] ?? ($args[2] ?? null);
    }
}
