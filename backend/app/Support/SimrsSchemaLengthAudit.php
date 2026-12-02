<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Runner bersama untuk mengaudit panjang data eksisting terhadap batas skema SIMRS `ref_*`.
 */
final class SimrsSchemaLengthAudit
{
    /**
     * @template TScope of 'pre_migration'|'simrs'
     *
     * @param  array<int, array{source_table: string, source_column: string, target_table: string, target_column: string, max_length: int, check_collision?: bool}>  $rules
     * @param  TScope  $scope
     * @return array{
     *     connection: string,
     *     scope: TScope,
     *     checked_tables: array<int, string>,
     *     total_rows_checked: int,
     *     overflow_count: int,
     *     overflows: array<int, array{source_table: string, source_column: string, target_table: string, target_column: string, id: int|string, max_length: int, actual_length: int, excess_chars: int, is_soft_deleted: bool, value: string, truncated_value: string}>,
     *     collision_risks: array<int, array{source_table: string, source_column: string, truncated_key: string, row_ids: array<int, int|string>}>
     * }
     */
    public function run(array $rules, ?string $connection, string $scope): array
    {
        $resolvedConnection = $connection ?? (string) config('database.default');
        $schema = Schema::connection($resolvedConnection);
        $db = DB::connection($resolvedConnection);

        $rulesByTable = [];
        foreach ($rules as $rule) {
            $rulesByTable[$rule['source_table']][] = $rule;
        }

        $checkedTables = [];
        $totalRows = 0;
        $overflows = [];
        $collisionRisks = [];

        foreach ($rulesByTable as $table => $tableRules) {
            if (! $schema->hasTable($table)) {
                continue;
            }

            $activeRules = array_values(array_filter(
                $tableRules,
                static fn (array $rule): bool => $schema->hasColumn($table, $rule['source_column']),
            ));
            if ($activeRules === []) {
                continue;
            }

            $checkedTables[] = $table;
            $hasDeletedAt = $schema->hasColumn($table, 'deleted_at');

            $selectColumns = ['id'];
            foreach ($activeRules as $rule) {
                $selectColumns[] = $rule['source_column'];
            }
            if ($hasDeletedAt) {
                $selectColumns[] = 'deleted_at';
            }
            $selectColumns = array_values(array_unique($selectColumns));

            $rows = $db->table($table)->select($selectColumns)->orderBy('id')->get();
            $totalRows += $rows->count();

            $collisionBuckets = [];

            foreach ($rows as $row) {
                $isDeleted = $hasDeletedAt && DeletedMarker::isMarkedDeleted($row->deleted_at ?? null);
                /** @var int|string $rowId */
                $rowId = $row->id;

                foreach ($activeRules as $rule) {
                    $col = $rule['source_column'];
                    $raw = $row->{$col} ?? null;
                    if ($raw === null) {
                        continue;
                    }

                    $value = (string) $raw;
                    $length = mb_strlen($value, 'UTF-8');
                    $maxLength = $rule['max_length'];
                    $truncated = mb_substr($value, 0, $maxLength, 'UTF-8');

                    if (($rule['check_collision'] ?? false) === true && ! $isDeleted) {
                        $normKey = mb_strtolower(trim($truncated), 'UTF-8');
                        if ($normKey !== '') {
                            $collisionBuckets[$col][$normKey][] = [
                                'id' => $rowId,
                                'exceeds' => $length > $maxLength,
                            ];
                        }
                    }

                    if ($length > $maxLength) {
                        $overflows[] = [
                            'source_table' => $table,
                            'source_column' => $col,
                            'target_table' => $rule['target_table'],
                            'target_column' => $rule['target_column'],
                            'id' => $rowId,
                            'max_length' => $maxLength,
                            'actual_length' => $length,
                            'excess_chars' => $length - $maxLength,
                            'is_soft_deleted' => $isDeleted,
                            'value' => $value,
                            'truncated_value' => $truncated,
                        ];
                    }
                }
            }

            foreach ($collisionBuckets as $col => $buckets) {
                foreach ($buckets as $truncatedKey => $entries) {
                    if (count($entries) < 2) {
                        continue;
                    }

                    $hasOverflow = array_filter(
                        $entries,
                        static fn (array $entry): bool => $entry['exceeds'],
                    ) !== [];
                    if (! $hasOverflow) {
                        continue;
                    }

                    $collisionRisks[] = [
                        'source_table' => $table,
                        'source_column' => $col,
                        'truncated_key' => $truncatedKey,
                        'row_ids' => array_map(
                            static fn (array $entry): int|string => $entry['id'],
                            $entries,
                        ),
                    ];
                }
            }
        }

        return [
            'connection' => $resolvedConnection,
            'scope' => $scope,
            'checked_tables' => $checkedTables,
            'total_rows_checked' => $totalRows,
            'overflow_count' => count($overflows),
            'overflows' => $overflows,
            'collision_risks' => $collisionRisks,
        ];
    }

    /**
     * Format laporan audit menjadi dokumen Markdown yang siap ditinjau operator sebelum migrasi.
     *
     * @param  array{
     *     connection: string,
     *     scope: string,
     *     checked_tables: array<int, string>,
     *     total_rows_checked: int,
     *     overflow_count: int,
     *     overflows: array<int, array{source_table: string, source_column: string, target_table: string, target_column: string, id: int|string, max_length: int, actual_length: int, excess_chars: int, is_soft_deleted: bool, value: string, truncated_value: string}>,
     *     collision_risks: array<int, array{source_table: string, source_column: string, truncated_key: string, row_ids: array<int, int|string>}>
     * }  $report
     */
    public function toMarkdown(array $report, string $title): string
    {
        $lines = [
            "# {$title}",
            '',
            "- Koneksi: `{$report['connection']}`",
            "- Cakupan: `{$report['scope']}`",
            '- Tabel diperiksa: '.($report['checked_tables'] !== [] ? implode(', ', $report['checked_tables']) : 'tidak ada'),
            "- Total baris diperiksa: {$report['total_rows_checked']}",
            "- Baris melebihi batas: {$report['overflow_count']}",
            '- Risiko tabrakan kode setelah pemotongan: '.count($report['collision_risks']),
            '',
        ];

        if ($report['overflows'] === []) {
            $lines[] = 'Tidak ada baris yang melebihi batas panjang kolom SIMRS.';
        } else {
            $lines[] = '| Tabel Asal | Kolom Asal | Target SIMRS | ID | Panjang / Batas | Terhapus | Nilai Asli | Hasil Potong |';
            $lines[] = '|---|---|---|---:|---|---|---|';

            foreach ($report['overflows'] as $row) {
                $deleted = $row['is_soft_deleted'] ? 'Ya' : 'Tidak';
                $escapedVal = str_replace(['|', "\r", "\n"], ['\|', ' ', ' '], $row['value']);
                $escapedTrunc = str_replace(['|', "\r", "\n"], ['\|', ' ', ' '], $row['truncated_value']);
                $lines[] = "| `{$row['source_table']}` | `{$row['source_column']}` | `{$row['target_table']}.{$row['target_column']}` | {$row['id']} | {$row['actual_length']} / {$row['max_length']} (+{$row['excess_chars']}) | {$deleted} | {$escapedVal} | {$escapedTrunc} |";
            }
        }

        if ($report['collision_risks'] !== []) {
            $lines[] = '';
            $lines[] = '## Risiko Tabrakan Kode Setelah Pemotongan';
            foreach ($report['collision_risks'] as $collision) {
                $ids = implode(', ', $collision['row_ids']);
                $lines[] = "- `{$collision['source_table']}.{$collision['source_column']}` -> potongan `{$collision['truncated_key']}` dipakai oleh ID: [{$ids}]";
            }
        }

        return implode("\n", $lines)."\n";
    }
}
