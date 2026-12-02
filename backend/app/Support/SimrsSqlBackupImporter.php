<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SplFileObject;

/**
 * Parser dan pengimpor dump SQL / koneksi antar-DB bersama untuk tabel referensi SIMRS `ref_*`.
 */
final class SimrsSqlBackupImporter
{
    /**
     * @param  array<string, list<string>>  $tableColumns
     */
    public function __construct(
        private readonly array $tableColumns,
        private readonly ?string $defaultTargetConnection = null,
    ) {}

    /**
     * @param  list<string>|null  $onlyTables
     * @return array<string, int>
     */
    public function importFromSqlFile(string $sqlPath, ?string $targetConnection = null, ?array $onlyTables = null): array
    {
        if (! is_file($sqlPath) || ! is_readable($sqlPath)) {
            throw new InvalidArgumentException("File backup SQL tidak ditemukan atau tidak dapat dibaca: {$sqlPath}");
        }

        $parsedRows = $this->extractRowsFromSql($sqlPath, $onlyTables);
        $counts = [];
        $connection = $targetConnection ?? $this->defaultTargetConnection;

        foreach ($this->targetTables($onlyTables) as $table) {
            $rows = $parsedRows[$table] ?? [];
            $counts[$table] = $this->upsertRows($table, $rows, $connection);
        }

        return $counts;
    }

    /**
     * @param  list<string>|null  $onlyTables
     * @return array<string, int>
     */
    public function importFromConnection(string $sourceConnection, ?string $targetConnection = null, ?array $onlyTables = null): array
    {
        $counts = [];
        $target = $targetConnection ?? $this->defaultTargetConnection;

        foreach ($this->targetTables($onlyTables) as $table) {
            $columns = $this->tableColumns[$table];
            $rows = DB::connection($sourceConnection)
                ->table($table)
                ->orderBy('id')
                ->get()
                ->map(static function (object $row) use ($columns): array {
                    $record = [];
                    foreach ($columns as $column) {
                        $record[$column] = $row->{$column} ?? null;
                    }

                    return $record;
                })
                ->all();

            $counts[$table] = $this->upsertRows($table, $rows, $target);
        }

        return $counts;
    }

    /**
     * @param  list<string>|null  $onlyTables
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function extractRowsFromSql(string $sqlPath, ?array $onlyTables = null): array
    {
        $targets = $this->targetTables($onlyTables);
        $collected = array_fill_keys($targets, []);
        $tableRegex = $this->buildTableRegex($targets);

        if ($tableRegex === null) {
            return $collected;
        }

        $file = new SplFileObject($sqlPath, 'r');
        $statementBuffer = null;

        while (! $file->eof()) {
            $line = $file->fgets();
            if ($statementBuffer === null) {
                $table = $this->matchInsertStart($line, $tableRegex);
                if ($table === null) {
                    continue;
                }
                $statementBuffer = $line;
            } else {
                $statementBuffer .= $line;
            }

            if ($this->endsSqlStatement($line)) {
                $this->consumeInsertStatement($statementBuffer, $tableRegex, $collected);
                $statementBuffer = null;
            }
        }

        if ($statementBuffer !== null) {
            $this->consumeInsertStatement($statementBuffer, $tableRegex, $collected);
        }

        return $collected;
    }

    /**
     * @param  list<string>|null  $onlyTables
     * @return list<string>
     */
    private function targetTables(?array $onlyTables): array
    {
        $all = array_keys($this->tableColumns);
        if ($onlyTables === null || $onlyTables === []) {
            return $all;
        }

        return array_values(array_intersect($all, $onlyTables));
    }

    /**
     * @param  list<string>  $tables
     */
    private function buildTableRegex(array $tables): ?string
    {
        if ($tables === []) {
            return null;
        }

        return implode('|', array_map(
            static fn (string $table): string => preg_quote($table, '/'),
            $tables,
        ));
    }

    private function matchInsertStart(string $line, string $tableRegex): ?string
    {
        $trimmed = ltrim($line);
        if (! str_starts_with(strtoupper($trimmed), 'INSERT INTO')) {
            return null;
        }

        if (preg_match("/^INSERT\\s+INTO\\s+`?({$tableRegex})`?\\b/i", $trimmed, $matches) !== 1) {
            return null;
        }

        return strtolower($matches[1]);
    }

    private function endsSqlStatement(string $line): bool
    {
        return str_ends_with(rtrim($line), ';');
    }

    /**
     * @param  array<string, array<int, array<string, mixed>>>  $collected
     */
    private function consumeInsertStatement(string $statement, string $tableRegex, array &$collected): void
    {
        $pattern = "/^INSERT\\s+INTO\\s+`?({$tableRegex})`?\\s*(?:\\(([^)]+)\\))?\\s+VALUES\\s*(.+);\\s*\$/is";
        if (preg_match($pattern, trim($statement), $matches) !== 1) {
            return;
        }

        $table = strtolower($matches[1]);
        $columns = $matches[2] !== ''
            ? array_map(
                static fn (string $col): string => trim($col, " \t\n\r`"),
                explode(',', $matches[2]),
            )
            : $this->tableColumns[$table];

        $tuples = $this->parseValuesTuples($matches[3]);
        $columnCount = count($columns);

        foreach ($tuples as $values) {
            if (count($values) !== $columnCount) {
                continue;
            }

            /** @var array<string, mixed> $row */
            $row = array_combine($columns, $values);
            $collected[$table][] = $row;
        }
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private function parseValuesTuples(string $valuesSql): array
    {
        $tuples = [];
        $length = strlen($valuesSql);
        $i = 0;

        while ($i < $length) {
            while ($i < $length && $valuesSql[$i] !== '(') {
                $i++;
            }
            if ($i >= $length) {
                break;
            }
            $i++;

            $row = [];
            while ($i < $length) {
                while ($i < $length && ctype_space($valuesSql[$i])) {
                    $i++;
                }
                if ($i >= $length) {
                    break;
                }

                if ($valuesSql[$i] === '\'') {
                    $row[] = $this->readQuotedString($valuesSql, $i, $length);
                } else {
                    $raw = '';
                    while ($i < $length && $valuesSql[$i] !== ',' && $valuesSql[$i] !== ')') {
                        $raw .= $valuesSql[$i];
                        $i++;
                    }
                    $row[] = $this->castScalarToken(trim($raw));
                }

                while ($i < $length && ctype_space($valuesSql[$i])) {
                    $i++;
                }
                if ($i < $length && $valuesSql[$i] === ',') {
                    $i++;

                    continue;
                }
                if ($i < $length && $valuesSql[$i] === ')') {
                    $i++;
                    break;
                }
            }

            if ($row !== []) {
                $tuples[] = $row;
            }
        }

        return $tuples;
    }

    private function readQuotedString(string $sql, int &$index, int $length): string
    {
        $index++;
        $buffer = '';

        while ($index < $length) {
            $ch = $sql[$index];

            if ($ch === '\\' && $index + 1 < $length) {
                $next = $sql[$index + 1];
                $buffer .= match ($next) {
                    '0' => "\0",
                    'b' => "\x08",
                    'n' => "\n",
                    'r' => "\r",
                    't' => "\t",
                    'Z' => "\x1A",
                    default => $next,
                };
                $index += 2;

                continue;
            }

            if ($ch === '\'') {
                if ($index + 1 < $length && $sql[$index + 1] === '\'') {
                    $buffer .= '\'';
                    $index += 2;

                    continue;
                }

                $index++;
                break;
            }

            $buffer .= $ch;
            $index++;
        }

        return $buffer;
    }

    private function castScalarToken(string $token): mixed
    {
        if (strcasecmp($token, 'NULL') === 0) {
            return null;
        }

        if (preg_match('/^-?\d+$/', $token) === 1) {
            return (int) $token;
        }

        if (preg_match('/^-?\d+\.\d+$/', $token) === 1) {
            return (float) $token;
        }

        return $token;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function upsertRows(string $table, array $rows, ?string $connection): int
    {
        if ($rows === []) {
            return 0;
        }

        $orderedRows = $this->orderSelfReferentialRows($rows);
        $columns = $this->tableColumns[$table];
        $updateColumns = array_values(array_diff($columns, ['id']));

        foreach (array_chunk($orderedRows, 50) as $chunk) {
            DB::connection($connection)->table($table)->upsert($chunk, ['id'], $updateColumns);
        }

        return count($rows);
    }

    /**
     * Urutkan baris tabel berhierarki mandiri (`parent_id` -> `id`) secara topologis agar aman bagi FK MySQL.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function orderSelfReferentialRows(array $rows): array
    {
        $first = $rows[0] ?? [];
        if (! array_key_exists('parent_id', $first)) {
            return $rows;
        }

        $byId = [];
        foreach ($rows as $row) {
            $id = $row['id'] ?? null;
            if ($id !== null) {
                $byId[(string) $id] = $row;
            }
        }

        $sorted = [];
        $visited = [];

        $visit = static function (string $id) use (&$visit, &$sorted, &$visited, $byId): void {
            if (isset($visited[$id]) || ! isset($byId[$id])) {
                return;
            }

            $visited[$id] = true;
            $parentId = $byId[$id]['parent_id'] ?? null;
            if ($parentId !== null && isset($byId[(string) $parentId])) {
                $visit((string) $parentId);
            }

            $sorted[] = $byId[$id];
        };

        foreach ($rows as $row) {
            $id = $row['id'] ?? null;
            if ($id === null) {
                $sorted[] = $row;

                continue;
            }

            $visit((string) $id);
        }

        return $sorted;
    }
}
