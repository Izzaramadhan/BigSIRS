<?php

namespace App\Support;

use Generator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Parser dan pengimpor dump SQL / koneksi antar-DB bersama untuk tabel referensi SIMRS `ref_*`.
 */
final class SimrsSqlBackupImporter
{
    private const int UPSERT_CHUNK_SIZE = 50;

    private const int CONNECTION_CHUNK_SIZE = 200;

    private const int STREAM_READ_BYTES = 65536;

    private const int MAX_HEADER_BYTES = 1048576;

    /**
     * @param  array<string, list<string>>  $tableColumns
     */
    public function __construct(
        private readonly array $tableColumns,
        private readonly ?string $defaultTargetConnection = null,
    ) {}

    /**
     * Impor data tabel dari file SQL dump secara bertahap (streaming) agar pemakaian memori tetap rendah.
     *
     * @param  list<string>|null  $onlyTables
     * @return array<string, int>
     */
    public function importFromSqlFile(string $sqlPath, ?string $targetConnection = null, ?array $onlyTables = null): array
    {
        $this->assertReadableSqlFile($sqlPath);

        $isFullImport = $onlyTables === null || $onlyTables === [];
        $targets = $this->targetTables($onlyTables);
        $counts = array_fill_keys($targets, 0);
        $tableRegex = $this->buildTableRegex($targets);

        if ($tableRegex === null) {
            return $counts;
        }

        ['spans' => $spansByTable, 'present' => $presentTables] = $this->indexSqlStatements($sqlPath, $targets, $tableRegex);

        if ($isFullImport) {
            $missingTables = array_values(array_filter(
                $targets,
                static fn (string $table): bool => ! ($presentTables[$table] ?? false),
            ));

            if ($missingTables !== []) {
                throw new RuntimeException(
                    'Dump SQL tidak lengkap untuk impor penuh; tabel target tidak ditemukan dalam dump: '
                    .implode(', ', $missingTables)
                );
            }
        }

        if ($spansByTable === []) {
            return $counts;
        }

        $connection = $targetConnection ?? $this->defaultTargetConnection;
        $handle = $this->openReadHandle($sqlPath);

        try {
            /** @var array<string, int> $importedCounts */
            $importedCounts = DB::connection($connection)->transaction(function () use ($handle, $targets, $spansByTable, $counts, $connection): array {
                foreach ($targets as $table) {
                    $spans = $spansByTable[$table] ?? [];
                    if ($spans === []) {
                        continue;
                    }

                    $counts[$table] = $this->importTableFromSqlSpans($handle, $table, $spans, $connection);
                }

                return $counts;
            });
        } finally {
            fclose($handle);
        }

        return $importedCounts;
    }

    /**
     * Salin data antar-koneksi secara bertahap per chunk tanpa memuat seluruh tabel ke memori.
     *
     * @param  list<string>|null  $onlyTables
     * @return array<string, int>
     */
    public function importFromConnection(string $sourceConnection, ?string $targetConnection = null, ?array $onlyTables = null): array
    {
        $counts = [];
        $target = $targetConnection ?? $this->defaultTargetConnection;

        foreach ($this->targetTables($onlyTables) as $table) {
            $columns = $this->tableColumns[$table];
            $updateColumns = array_values(array_diff($columns, ['id']));
            $isSelfReferential = in_array('parent_id', $columns, true);

            if ($isSelfReferential) {
                $counts[$table] = $this->importSelfReferentialFromConnection(
                    $sourceConnection,
                    $table,
                    $columns,
                    $updateColumns,
                    $target,
                );

                continue;
            }

            $total = 0;
            DB::connection($sourceConnection)
                ->table($table)
                ->orderBy('id')
                ->chunk(self::CONNECTION_CHUNK_SIZE, function (Collection $chunkRows) use ($table, $columns, $updateColumns, $target, &$total): void {
                    $batch = [];
                    foreach ($chunkRows as $row) {
                        $batch[] = $this->extractRecordColumns($row, $columns);
                        if (count($batch) >= self::UPSERT_CHUNK_SIZE) {
                            DB::connection($target)->table($table)->upsert($batch, ['id'], $updateColumns);
                            $total += count($batch);
                            $batch = [];
                        }
                    }

                    if ($batch !== []) {
                        DB::connection($target)->table($table)->upsert($batch, ['id'], $updateColumns);
                        $total += count($batch);
                    }
                });

            $counts[$table] = $total;
        }

        return $counts;
    }

    /**
     * Stream baris tabel dari file SQL satu per satu menggunakan Generator.
     *
     * @param  list<string>|null  $onlyTables
     * @return Generator<string, array<string, mixed>, mixed, void>
     */
    public function streamRowsFromSql(string $sqlPath, ?array $onlyTables = null): Generator
    {
        $this->assertReadableSqlFile($sqlPath);

        $targets = $this->targetTables($onlyTables);

        return $this->iterateSqlRows($sqlPath, $targets);
    }

    /**
     * @param  list<string>|null  $onlyTables
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function extractRowsFromSql(string $sqlPath, ?array $onlyTables = null): array
    {
        $this->assertReadableSqlFile($sqlPath);

        $targets = $this->targetTables($onlyTables);
        $collected = array_fill_keys($targets, []);

        foreach ($this->iterateSqlRows($sqlPath, $targets) as $table => $row) {
            $collected[$table][] = $row;
        }

        return $collected;
    }

    /**
     * @param  list<string>  $targets
     * @return Generator<string, array<string, mixed>, mixed, void>
     */
    private function iterateSqlRows(string $sqlPath, array $targets): Generator
    {
        $tableRegex = $this->buildTableRegex($targets);
        if ($tableRegex === null) {
            return;
        }

        ['spans' => $spansByTable] = $this->indexSqlStatements($sqlPath, $targets, $tableRegex);
        if ($spansByTable === []) {
            return;
        }

        $handle = $this->openReadHandle($sqlPath);

        try {
            foreach ($targets as $table) {
                $spans = $spansByTable[$table] ?? [];
                foreach ($spans as [$start, $end]) {
                    foreach ($this->streamStatementTuples($handle, $table, $start, $end) as $row) {
                        yield $table => $row;
                    }
                }
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  resource  $handle
     * @param  list<array{0: int, 1: int}>  $spans
     */
    private function importTableFromSqlSpans($handle, string $table, array $spans, ?string $connection): int
    {
        $columns = $this->tableColumns[$table];
        $updateColumns = array_values(array_diff($columns, ['id']));
        $isSelfReferential = in_array('parent_id', $columns, true);

        if (! $isSelfReferential) {
            return $this->upsertStreamingSqlTable($handle, $table, $spans, $updateColumns, $connection);
        }

        /** @var int $count */
        $count = DB::connection($connection)->transaction(function () use ($handle, $table, $spans, $updateColumns, $connection): int {
            /** @var list<array{0: int|string, 1: int|string}> $parentUpdates */
            $parentUpdates = [];
            $batch = [];
            $total = 0;

            foreach ($spans as [$start, $end]) {
                foreach ($this->streamStatementTuples($handle, $table, $start, $end) as $row) {
                    $rowId = $row['id'] ?? null;
                    $parentId = $row['parent_id'] ?? null;
                    if ((is_int($rowId) || is_string($rowId)) && (is_int($parentId) || is_string($parentId))) {
                        $parentUpdates[] = [$rowId, $parentId];
                        $row['parent_id'] = null;
                    }

                    $batch[] = $row;
                    if (count($batch) >= self::UPSERT_CHUNK_SIZE) {
                        DB::connection($connection)->table($table)->upsert($batch, ['id'], $updateColumns);
                        $total += count($batch);
                        $batch = [];
                    }
                }
            }

            if ($batch !== []) {
                DB::connection($connection)->table($table)->upsert($batch, ['id'], $updateColumns);
                $total += count($batch);
            }

            $this->applyParentUpdates($table, $parentUpdates, $connection);

            return $total;
        });

        return $count;
    }

    /**
     * @param  resource  $handle
     * @param  list<array{0: int, 1: int}>  $spans
     * @param  list<string>  $updateColumns
     */
    private function upsertStreamingSqlTable($handle, string $table, array $spans, array $updateColumns, ?string $connection): int
    {
        $batch = [];
        $total = 0;

        foreach ($spans as [$start, $end]) {
            foreach ($this->streamStatementTuples($handle, $table, $start, $end) as $row) {
                $batch[] = $row;
                if (count($batch) >= self::UPSERT_CHUNK_SIZE) {
                    DB::connection($connection)->table($table)->upsert($batch, ['id'], $updateColumns);
                    $total += count($batch);
                    $batch = [];
                }
            }
        }

        if ($batch !== []) {
            DB::connection($connection)->table($table)->upsert($batch, ['id'], $updateColumns);
            $total += count($batch);
        }

        return $total;
    }

    /**
     * @param  list<string>  $columns
     * @param  list<string>  $updateColumns
     */
    private function importSelfReferentialFromConnection(
        string $sourceConnection,
        string $table,
        array $columns,
        array $updateColumns,
        ?string $target,
    ): int {
        /** @var int $count */
        $count = DB::connection($target)->transaction(function () use ($sourceConnection, $table, $columns, $updateColumns, $target): int {
            /** @var list<array{0: int|string, 1: int|string}> $parentUpdates */
            $parentUpdates = [];
            $total = 0;

            DB::connection($sourceConnection)
                ->table($table)
                ->orderBy('id')
                ->chunk(self::CONNECTION_CHUNK_SIZE, function (Collection $chunkRows) use ($table, $columns, $updateColumns, $target, &$parentUpdates, &$total): void {
                    $batch = [];
                    foreach ($chunkRows as $row) {
                        $record = $this->extractRecordColumns($row, $columns);
                        $rowId = $record['id'] ?? null;
                        $parentId = $record['parent_id'] ?? null;
                        if ((is_int($rowId) || is_string($rowId)) && (is_int($parentId) || is_string($parentId))) {
                            $parentUpdates[] = [$rowId, $parentId];
                            $record['parent_id'] = null;
                        }

                        $batch[] = $record;
                        if (count($batch) >= self::UPSERT_CHUNK_SIZE) {
                            DB::connection($target)->table($table)->upsert($batch, ['id'], $updateColumns);
                            $total += count($batch);
                            $batch = [];
                        }
                    }

                    if ($batch !== []) {
                        DB::connection($target)->table($table)->upsert($batch, ['id'], $updateColumns);
                        $total += count($batch);
                    }
                });

            $this->applyParentUpdates($table, $parentUpdates, $target);

            return $total;
        });

        return $count;
    }

    /**
     * @param  list<array{0: int|string, 1: int|string}>  $parentUpdates
     */
    private function applyParentUpdates(string $table, array $parentUpdates, ?string $connection): void
    {
        foreach ($parentUpdates as [$rowId, $parentId]) {
            DB::connection($connection)
                ->table($table)
                ->where('id', $rowId)
                ->update(['parent_id' => $parentId]);
        }
    }

    /**
     * @param  list<string>  $columns
     * @return array<string, mixed>
     */
    private function extractRecordColumns(object $row, array $columns): array
    {
        $record = [];
        foreach ($columns as $column) {
            $record[$column] = $row->{$column} ?? null;
        }

        return $record;
    }

    private function assertReadableSqlFile(string $sqlPath): void
    {
        if (! is_file($sqlPath) || ! is_readable($sqlPath)) {
            throw new InvalidArgumentException("File backup SQL tidak ditemukan atau tidak dapat dibaca: {$sqlPath}");
        }
    }

    /**
     * @return resource
     */
    private function openReadHandle(string $sqlPath)
    {
        $handle = fopen($sqlPath, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Gagal membuka file backup SQL untuk dibaca: {$sqlPath}");
        }

        return $handle;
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

    /**
     * Indeks posisi byte awal dan akhir setiap statement `INSERT INTO` serta catat tabel target
     * yang deklarasi (`CREATE TABLE` / `TRUNCATE` / pasangan lengkap `LOCK TABLES` ... `UNLOCK TABLES`)
     * atau datanya tuntas di dump, tanpa menampung isi statement maupun baris hasil parse di memori.
     *
     * @param  list<string>  $targets
     * @return array{
     *     spans: array<string, list<array{0: int, 1: int}>>,
     *     present: array<string, bool>
     * }
     */
    private function indexSqlStatements(string $sqlPath, array $targets, string $tableRegex): array
    {
        $handle = $this->openReadHandle($sqlPath);
        /** @var array<string, true> $targetLookup */
        $targetLookup = [];
        foreach ($targets as $target) {
            $targetLookup[strtolower($target)] = true;
        }

        /** @var array<string, list<array{0: int, 1: int}>> $spans */
        $spans = [];
        /** @var array<string, bool> $present */
        $present = [];
        /** @var 'insert'|'declaration'|'lock'|'unlock'|null $activeKind */
        $activeKind = null;
        $activeTable = null;
        $activeStart = 0;
        $lockBuffer = '';
        $inString = false;
        $inBlockComment = false;
        /** @var array{label: string, targets: list<string>}|null $openLockContext */
        $openLockContext = null;

        try {
            while (! feof($handle)) {
                $lineStart = ftell($handle);
                if ($lineStart === false) {
                    throw new RuntimeException("Gagal membaca offset file backup SQL: {$sqlPath}");
                }

                $line = fgets($handle);
                if ($line === false) {
                    break;
                }

                $lineLen = strlen($line);
                $cursor = 0;

                while ($cursor < $lineLen) {
                    if ($activeKind === null) {
                        if ($inBlockComment) {
                            $closePos = strpos($line, '*/', $cursor);
                            if ($closePos === false) {
                                break;
                            }

                            $inBlockComment = false;
                            $cursor = $closePos + 2;

                            continue;
                        }

                        $cursor += strspn($line, " \t\r\n\0\x0B", $cursor);
                        if ($cursor >= $lineLen) {
                            break;
                        }

                        if ($line[$cursor] === ';') {
                            $cursor++;

                            continue;
                        }

                        if ($line[$cursor] === '#' || substr($line, $cursor, 2) === '--') {
                            break;
                        }

                        if (substr($line, $cursor, 2) === '/*') {
                            $closePos = strpos($line, '*/', $cursor + 2);
                            if ($closePos === false) {
                                $inBlockComment = true;
                                break;
                            }

                            $cursor = $closePos + 2;

                            continue;
                        }

                        $slice = substr($line, $cursor);
                        $insertTable = $this->matchInsertStart($slice, $tableRegex);
                        if ($insertTable !== null) {
                            $activeKind = 'insert';
                            $activeTable = $insertTable;
                            $activeStart = $lineStart + $cursor;
                            $inString = false;
                        } elseif ($this->matchLockTablesStart($slice)) {
                            $activeKind = 'lock';
                            $activeTable = null;
                            $lockBuffer = '';
                            $inString = false;
                        } elseif ($this->matchUnlockTablesStart($slice)) {
                            $activeKind = 'unlock';
                            $activeTable = null;
                            $inString = false;
                        } else {
                            $declaredTable = $this->matchTableDeclarationStart($slice, $tableRegex);
                            if ($declaredTable === null) {
                                break;
                            }

                            $activeKind = 'declaration';
                            $activeTable = $declaredTable;
                            $inString = false;
                        }
                    }

                    $semiPos = $this->findSqlStatementEndPos($line, $cursor, $inString, $inBlockComment);
                    $sliceEnd = $semiPos !== null ? $semiPos + 1 : $lineLen;

                    if ($activeKind === 'lock') {
                        $lockBuffer .= substr($line, $cursor, $sliceEnd - $cursor);
                        if (strlen($lockBuffer) > self::MAX_HEADER_BYTES) {
                            throw new RuntimeException(
                                "Statement LOCK TABLES melebihi batas ukuran yang wajar pada file backup SQL: {$sqlPath}"
                            );
                        }
                    }

                    if ($semiPos === null) {
                        break;
                    }

                    $statementEnd = $lineStart + $semiPos + 1;
                    if ($activeKind === 'insert' && $activeTable !== null) {
                        $spans[$activeTable][] = [$activeStart, $statementEnd];
                        $present[$activeTable] = true;
                    } elseif ($activeKind === 'declaration' && $activeTable !== null) {
                        $present[$activeTable] = true;
                    } elseif ($activeKind === 'lock') {
                        $openLockContext = $this->openLockBlock($lockBuffer, $targetLookup, $openLockContext, $sqlPath);
                    } else {
                        if ($openLockContext !== null) {
                            foreach ($openLockContext['targets'] as $lockedTarget) {
                                $present[$lockedTarget] = true;
                            }
                            $openLockContext = null;
                        }
                    }

                    $activeKind = null;
                    $activeTable = null;
                    $lockBuffer = '';
                    $inString = false;
                    $cursor = $semiPos + 1;
                }
            }

            if ($activeKind !== null) {
                $statementDescription = match ($activeKind) {
                    'insert' => "INSERT INTO `{$activeTable}`",
                    'declaration' => "deklarasi tabel `{$activeTable}`",
                    'lock' => 'LOCK TABLES',
                    'unlock' => 'UNLOCK TABLES',
                };
                throw new RuntimeException(
                    "Statement {$statementDescription} tidak lengkap (berakhir sebelum tanda `;`) pada file backup SQL: {$sqlPath}"
                );
            }

            if ($openLockContext !== null) {
                throw new RuntimeException(
                    "Blok LOCK TABLES untuk `{$openLockContext['label']}` tidak ditutup dengan `UNLOCK TABLES;` hingga akhir file backup SQL: {$sqlPath}"
                );
            }
        } finally {
            fclose($handle);
        }

        return [
            'spans' => $spans,
            'present' => $present,
        ];
    }

    private function matchInsertStart(string $slice, string $tableRegex): ?string
    {
        if (stripos($slice, 'INSERT') !== 0) {
            return null;
        }

        if (preg_match("/^INSERT\\s+INTO\\s+`?({$tableRegex})`?\\b/i", $slice, $matches) !== 1) {
            return null;
        }

        return strtolower($matches[1]);
    }

    private function matchLockTablesStart(string $slice): bool
    {
        return stripos($slice, 'LOCK') === 0
            && preg_match('/^LOCK\s+TABLES?(?=[\s`;]|$)/i', $slice) === 1;
    }

    private function matchUnlockTablesStart(string $slice): bool
    {
        return stripos($slice, 'UNLOCK') === 0
            && preg_match('/^UNLOCK\s+TABLES?(?=[\s;]|$)/i', $slice) === 1;
    }

    private function matchTableDeclarationStart(string $slice, string $tableRegex): ?string
    {
        if (stripos($slice, 'CREATE') === 0) {
            if (preg_match("/^CREATE\\s+TABLE\\s+(?:IF\\s+NOT\\s+EXISTS\\s+)?`?({$tableRegex})`?(?=[\\s(]|$)/i", $slice, $matches) === 1) {
                return strtolower($matches[1]);
            }

            return null;
        }

        if (stripos($slice, 'TRUNCATE') === 0) {
            if (preg_match("/^TRUNCATE\\s+(?:TABLE\\s+)?`?({$tableRegex})`?(?=[\\s;]|$)/i", $slice, $matches) === 1) {
                return strtolower($matches[1]);
            }
        }

        return null;
    }

    /**
     * @param  array<string, true>  $targetLookup
     * @param  array{label: string, targets: list<string>}|null  $previousLockContext
     * @return array{label: string, targets: list<string>}
     */
    private function openLockBlock(
        string $lockStatement,
        array $targetLookup,
        ?array $previousLockContext,
        string $sqlPath,
    ): array {
        if ($previousLockContext !== null) {
            throw new RuntimeException(
                "Blok LOCK TABLES untuk `{$previousLockContext['label']}` tidak ditutup dengan `UNLOCK TABLES;` sebelum `LOCK TABLES` berikutnya pada file backup SQL: {$sqlPath}"
            );
        }

        $cleaned = preg_replace('!/\*.*?\*/!s', ' ', $lockStatement) ?? $lockStatement;
        $body = preg_replace('/^\s*LOCK\s+TABLES?\s+/i', '', $cleaned) ?? '';
        $body = rtrim(trim($body), ';');

        if ($body === '') {
            throw new RuntimeException(
                "Statement LOCK TABLES tidak menyebut nama tabel yang valid pada file backup SQL: {$sqlPath}"
            );
        }

        /** @var list<string> $lockedTables */
        $lockedTables = [];
        /** @var list<string> $matchedTargets */
        $matchedTargets = [];

        foreach (explode(',', $body) as $clause) {
            $trimmedClause = trim($clause);
            if ($trimmedClause === '') {
                throw new RuntimeException(
                    "Statement LOCK TABLES tidak lengkap atau memiliki klausa kosong pada file backup SQL: {$sqlPath}"
                );
            }

            if (preg_match('/^(?:(?:`[^`]+`|[a-zA-Z0-9_$]+)\s*\.\s*)?(?:`([^`]+)`|([a-zA-Z0-9_$]+))(?:\s+(?:AS\s+)?(?:`[^`]+`|[a-zA-Z0-9_$]+))?\s+(?:READ(?:\s+LOCAL)?|(?:LOW_PRIORITY\s+)?WRITE)\s*$/i', $trimmedClause, $matches) !== 1) {
                throw new RuntimeException(
                    "Statement LOCK TABLES tidak valid atau tidak lengkap pada file backup SQL: {$sqlPath}"
                );
            }

            $rawName = $matches[1] !== '' ? $matches[1] : $matches[2];
            $tableName = strtolower($rawName);
            $lockedTables[] = $tableName;
            if (isset($targetLookup[$tableName])) {
                $matchedTargets[] = $tableName;
            }
        }

        return [
            'label' => implode(', ', array_values(array_unique($lockedTables))),
            'targets' => array_values(array_unique($matchedTargets)),
        ];
    }

    private function findSqlStatementEndPos(string $line, int $cursor, bool &$inString, bool &$inBlockComment): ?int
    {
        $length = strlen($line);

        while ($cursor < $length) {
            if ($inString) {
                $cursor += strcspn($line, "\\'", $cursor);
                if ($cursor >= $length) {
                    return null;
                }

                if ($line[$cursor] === '\\') {
                    $cursor += 2;

                    continue;
                }

                if ($cursor + 1 < $length && $line[$cursor + 1] === '\'') {
                    $cursor += 2;

                    continue;
                }

                $inString = false;
                $cursor++;

                continue;
            }

            if ($inBlockComment) {
                $closePos = strpos($line, '*/', $cursor);
                if ($closePos === false) {
                    return null;
                }

                $inBlockComment = false;
                $cursor = $closePos + 2;

                continue;
            }

            $cursor += strcspn($line, "';/#-", $cursor);
            if ($cursor >= $length) {
                return null;
            }

            $ch = $line[$cursor];
            if ($ch === '\'') {
                $inString = true;
                $cursor++;

                continue;
            }

            if ($ch === ';') {
                return $cursor;
            }

            if (
                $ch === '#'
                || ($ch === '-' && $cursor + 1 < $length && $line[$cursor + 1] === '-' && ($cursor + 2 >= $length || ctype_space($line[$cursor + 2])))
            ) {
                return null;
            }

            if ($ch === '/' && $cursor + 1 < $length && $line[$cursor + 1] === '*') {
                $closePos = strpos($line, '*/', $cursor + 2);
                if ($closePos === false) {
                    $inBlockComment = true;

                    return null;
                }

                $cursor = $closePos + 2;

                continue;
            }

            $cursor++;
        }

        return null;
    }

    /**
     * Stream parsing tuple `VALUES (...)` langsung dari potongan buffer 64 KiB di file SQL.
     *
     * @param  resource  $handle
     * @return Generator<int, array<string, mixed>, mixed, void>
     */
    private function streamStatementTuples($handle, string $expectedTable, int $startOffset, int $endOffset): Generator
    {
        if (fseek($handle, $startOffset) !== 0) {
            throw new RuntimeException(
                "Gagal memposisikan offset statement INSERT INTO `{$expectedTable}` pada file backup SQL."
            );
        }

        $remaining = max(0, $endOffset - $startOffset);
        $buf = '';
        $pos = 0;
        $len = 0;
        $columns = $this->matchStreamStatementHeader($handle, $buf, $pos, $len, $remaining, $expectedTable);

        while (true) {
            $this->consumeStreamWhitespace($handle, $buf, $pos, $len, $remaining);
            if (! $this->refillStreamBuffer($handle, $buf, $pos, $len, $remaining, 1)) {
                throw new RuntimeException(
                    "Statement INSERT INTO `{$expectedTable}` terpotong sebelum awal tuple."
                );
            }

            if ($buf[$pos] !== '(') {
                throw new RuntimeException(
                    "Syntax tidak valid pada INSERT INTO `{$expectedTable}`: mengharapkan `(`, ditemukan '{$buf[$pos]}'."
                );
            }
            $pos++;

            yield $this->readStreamTupleRow($handle, $buf, $pos, $len, $remaining, $expectedTable, $columns);

            $this->consumeStreamWhitespace($handle, $buf, $pos, $len, $remaining);
            if (! $this->refillStreamBuffer($handle, $buf, $pos, $len, $remaining, 1)) {
                throw new RuntimeException(
                    "Statement INSERT INTO `{$expectedTable}` terpotong sebelum tanda akhir `;`."
                );
            }

            $delimiter = $buf[$pos];
            if ($delimiter === ';') {
                return;
            }
            if ($delimiter === ',') {
                $pos++;

                continue;
            }

            throw new RuntimeException(
                "Karakter tidak valid setelah tuple pada INSERT INTO `{$expectedTable}`: mengharapkan `,` atau `;`, ditemukan '{$delimiter}'."
            );
        }
    }

    /**
     * @param  resource  $handle
     * @return list<string>
     */
    private function matchStreamStatementHeader(
        $handle,
        string &$buf,
        int &$pos,
        int &$len,
        int &$remaining,
        string $expectedTable,
    ): array {
        $quotedTable = preg_quote($expectedTable, '/');
        $headerPattern = "/^\\s*INSERT\\s+INTO\\s+`?({$quotedTable})`?\\s*(?:\\(([^)]+)\\))?\\s+VALUES(?=[\\s(])/is";
        $columns = $this->tableColumns[$expectedTable];

        while (true) {
            if ($buf !== '' && preg_match($headerPattern, $buf, $matches, PREG_OFFSET_CAPTURE) === 1) {
                $columnList = $matches[2][0] ?? '';
                if ($columnList !== '') {
                    $columns = array_map(
                        static fn (string $col): string => trim($col, " \t\n\r`"),
                        explode(',', $columnList),
                    );
                }
                $pos = $matches[0][1] + strlen($matches[0][0]);

                if ($columns === []) {
                    throw new RuntimeException("Daftar kolom INSERT INTO `{$expectedTable}` kosong.");
                }

                return $columns;
            }

            if ($len >= self::MAX_HEADER_BYTES || $remaining === 0) {
                break;
            }

            $prevLen = $len;
            $this->refillStreamBuffer($handle, $buf, $pos, $len, $remaining, $len + 1);
            if ($len === $prevLen) {
                break;
            }
        }

        throw new RuntimeException(
            "Header statement INSERT INTO `{$expectedTable}` tidak lengkap atau tidak valid."
        );
    }

    /**
     * @param  resource  $handle
     * @param  list<string>  $columns
     * @return array<string, mixed>
     */
    private function readStreamTupleRow(
        $handle,
        string &$buf,
        int &$pos,
        int &$len,
        int &$remaining,
        string $expectedTable,
        array $columns,
    ): array {
        $values = [];
        $columnCount = count($columns);

        while (true) {
            $this->consumeStreamWhitespace($handle, $buf, $pos, $len, $remaining);
            if (! $this->refillStreamBuffer($handle, $buf, $pos, $len, $remaining, 1)) {
                throw new RuntimeException(
                    "Tuple INSERT INTO `{$expectedTable}` terpotong sebelum nilai selesai."
                );
            }

            if ($buf[$pos] === ')') {
                throw new RuntimeException(
                    "Tuple INSERT INTO `{$expectedTable}` tidak lengkap atau kosong sebelum `)`."
                );
            }

            if ($buf[$pos] === '\'') {
                $values[] = $this->readStreamQuotedString($handle, $buf, $pos, $len, $remaining, $expectedTable);
            } else {
                $values[] = $this->readStreamScalarToken($handle, $buf, $pos, $len, $remaining, $expectedTable);
            }

            $this->consumeStreamWhitespace($handle, $buf, $pos, $len, $remaining);
            if (! $this->refillStreamBuffer($handle, $buf, $pos, $len, $remaining, 1)) {
                throw new RuntimeException(
                    "Tuple INSERT INTO `{$expectedTable}` terpotong sebelum tanda tutup `)`."
                );
            }

            if ($buf[$pos] === ',') {
                $pos++;

                continue;
            }

            if ($buf[$pos] === ')') {
                $pos++;
                break;
            }

            throw new RuntimeException(
                "Karakter pemisah tidak valid dalam tuple INSERT INTO `{$expectedTable}`: '{$buf[$pos]}'."
            );
        }

        if (count($values) !== $columnCount) {
            throw new RuntimeException(
                sprintf(
                    'Jumlah kolom tuple INSERT INTO `%s` tidak sesuai (%d dari %d kolom).',
                    $expectedTable,
                    count($values),
                    $columnCount,
                )
            );
        }

        /** @var array<string, mixed> $row */
        $row = array_combine($columns, $values);

        return $row;
    }

    /**
     * @param  resource  $handle
     */
    private function consumeStreamWhitespace($handle, string &$buf, int &$pos, int &$len, int &$remaining): void
    {
        while ($this->refillStreamBuffer($handle, $buf, $pos, $len, $remaining, 1) && ctype_space($buf[$pos])) {
            $pos++;
        }
    }

    /**
     * @param  resource  $handle
     */
    private function refillStreamBuffer($handle, string &$buf, int &$pos, int &$len, int &$remaining, int $minBytes): bool
    {
        if ($len - $pos >= $minBytes) {
            return true;
        }

        if ($pos > 0) {
            $buf = $pos < $len ? substr($buf, $pos) : '';
            $len = strlen($buf);
            $pos = 0;
        }

        while ($len < $minBytes && $remaining > 0) {
            $readSize = min(self::STREAM_READ_BYTES, $remaining);
            $chunk = fread($handle, $readSize);
            if ($chunk === false || $chunk === '') {
                $remaining = 0;
                break;
            }

            $buf .= $chunk;
            $chunkLen = strlen($chunk);
            $len += $chunkLen;
            $remaining -= $chunkLen;
        }

        return $len - $pos >= $minBytes;
    }

    /**
     * @param  resource  $handle
     */
    private function readStreamQuotedString(
        $handle,
        string &$buf,
        int &$pos,
        int &$len,
        int &$remaining,
        string $expectedTable,
    ): string {
        $pos++;
        $result = '';
        $closed = false;

        while ($this->refillStreamBuffer($handle, $buf, $pos, $len, $remaining, 1)) {
            $span = strcspn($buf, "\\'", $pos);
            if ($span > 0) {
                $result .= substr($buf, $pos, $span);
                $pos += $span;
            }

            if ($pos >= $len) {
                continue;
            }

            $ch = $buf[$pos];
            if ($ch === '\\') {
                if (! $this->refillStreamBuffer($handle, $buf, $pos, $len, $remaining, 2)) {
                    throw new RuntimeException(
                        "String escape pada INSERT INTO `{$expectedTable}` terpotong sebelum kutip penutup."
                    );
                }

                $next = $buf[$pos + 1];
                $result .= match ($next) {
                    '0' => "\0",
                    'b' => "\x08",
                    'n' => "\n",
                    'r' => "\r",
                    't' => "\t",
                    'Z' => "\x1A",
                    default => $next,
                };
                $pos += 2;

                continue;
            }

            if ($this->refillStreamBuffer($handle, $buf, $pos, $len, $remaining, 2) && $buf[$pos + 1] === '\'') {
                $result .= '\'';
                $pos += 2;

                continue;
            }

            $pos++;
            $closed = true;
            break;
        }

        if (! $closed) {
            throw new RuntimeException(
                "Literal string pada INSERT INTO `{$expectedTable}` tidak ditutup sebelum akhir statement."
            );
        }

        return $result;
    }

    /**
     * @param  resource  $handle
     */
    private function readStreamScalarToken(
        $handle,
        string &$buf,
        int &$pos,
        int &$len,
        int &$remaining,
        string $expectedTable,
    ): mixed {
        $raw = '';
        $terminated = false;

        while ($this->refillStreamBuffer($handle, $buf, $pos, $len, $remaining, 1)) {
            $span = strcspn($buf, ',);', $pos);
            if ($span > 0) {
                $raw .= substr($buf, $pos, $span);
                $pos += $span;
            }

            if ($pos < $len) {
                $ch = $buf[$pos];
                if ($ch === ',' || $ch === ')') {
                    $terminated = true;
                    break;
                }

                if ($ch === ';') {
                    throw new RuntimeException(
                        "Statement INSERT INTO `{$expectedTable}` berhenti sebelum nilai dan tuple ditutup."
                    );
                }
            }
        }

        if (! $terminated) {
            throw new RuntimeException(
                "Nilai terakhir pada INSERT INTO `{$expectedTable}` terpotong sebelum pemisah `,` atau `)`."
            );
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            throw new RuntimeException(
                "Nilai kosong tidak valid dalam tuple INSERT INTO `{$expectedTable}`."
            );
        }

        return $this->castScalarToken($trimmed);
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
}
