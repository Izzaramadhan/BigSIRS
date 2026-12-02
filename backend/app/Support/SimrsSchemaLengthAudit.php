<?php

namespace App\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Normalizer;

/**
 * Runner bersama untuk mengaudit panjang data eksisting terhadap batas skema SIMRS `ref_*`.
 */
final class SimrsSchemaLengthAudit
{
    /**
     * Peta lipatan diakritik & ekspansi UCA saat ekstensi `intl` tidak tersedia pada runtime PHP.
     *
     * @var array<string, string>
     */
    private const array LATIN_ACCENT_FOLD_MAP = [
        'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A', 'Ā' => 'A', 'Ă' => 'A', 'Ą' => 'A',
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'ā' => 'a', 'ă' => 'a', 'ą' => 'a',
        'Æ' => 'AE', 'æ' => 'ae', 'Œ' => 'OE', 'œ' => 'oe', 'ß' => 'ss', 'ẞ' => 'ss', 'Þ' => 'TH', 'þ' => 'th',
        'Ç' => 'C', 'Ć' => 'C', 'Ĉ' => 'C', 'Ċ' => 'C', 'Č' => 'C',
        'ç' => 'c', 'ć' => 'c', 'ĉ' => 'c', 'ċ' => 'c', 'č' => 'c',
        'Ď' => 'D', 'Đ' => 'D', 'Ð' => 'D', 'ď' => 'd', 'đ' => 'd', 'ð' => 'd',
        'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'Ē' => 'E', 'Ĕ' => 'E', 'Ė' => 'E', 'Ę' => 'E', 'Ě' => 'E',
        'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ē' => 'e', 'ĕ' => 'e', 'ė' => 'e', 'ę' => 'e', 'ě' => 'e',
        'Ĝ' => 'G', 'Ğ' => 'G', 'Ġ' => 'G', 'Ģ' => 'G', 'ĝ' => 'g', 'ğ' => 'g', 'ġ' => 'g', 'ģ' => 'g',
        'Ĥ' => 'H', 'Ħ' => 'H', 'ĥ' => 'h', 'ħ' => 'h',
        'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I', 'Ĩ' => 'I', 'Ī' => 'I', 'Ĭ' => 'I', 'Į' => 'I', 'İ' => 'I',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ĩ' => 'i', 'ī' => 'i', 'ĭ' => 'i', 'į' => 'i', 'ı' => 'i',
        'Ĵ' => 'J', 'ĵ' => 'j', 'Ķ' => 'K', 'ķ' => 'k', 'ĸ' => 'k',
        'Ĺ' => 'L', 'Ļ' => 'L', 'Ľ' => 'L', 'Ŀ' => 'L', 'Ł' => 'L', 'ĺ' => 'l', 'ļ' => 'l', 'ľ' => 'l', 'ŀ' => 'l', 'ł' => 'l',
        'Ñ' => 'N', 'Ń' => 'N', 'Ņ' => 'N', 'Ň' => 'N', 'Ŋ' => 'N', 'ñ' => 'n', 'ń' => 'n', 'ņ' => 'n', 'ň' => 'n', 'ŋ' => 'n',
        'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O', 'Ø' => 'O', 'Ō' => 'O', 'Ŏ' => 'O', 'Ő' => 'O', 'Ơ' => 'O',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o', 'ō' => 'o', 'ŏ' => 'o', 'ő' => 'o', 'ơ' => 'o',
        'Ŕ' => 'R', 'Ŗ' => 'R', 'Ř' => 'R', 'ŕ' => 'r', 'ŗ' => 'r', 'ř' => 'r',
        'Ś' => 'S', 'Ŝ' => 'S', 'Ş' => 'S', 'Š' => 'S', 'Ș' => 'S', 'ś' => 's', 'ŝ' => 's', 'ş' => 's', 'š' => 's', 'ș' => 's',
        'Ţ' => 'T', 'Ť' => 'T', 'Ŧ' => 'T', 'Ț' => 'T', 'ţ' => 't', 'ť' => 't', 'ŧ' => 't', 'ț' => 't',
        'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ũ' => 'U', 'Ū' => 'U', 'Ŭ' => 'U', 'Ů' => 'U', 'Ű' => 'U', 'Ų' => 'U', 'Ư' => 'U',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ũ' => 'u', 'ū' => 'u', 'ŭ' => 'u', 'ů' => 'u', 'ű' => 'u', 'ų' => 'u', 'ư' => 'u',
        'Ŵ' => 'W', 'ŵ' => 'w', 'Ý' => 'Y', 'Ÿ' => 'Y', 'Ŷ' => 'Y', 'ý' => 'y', 'ÿ' => 'y', 'ŷ' => 'y',
        'Ź' => 'Z', 'Ż' => 'Z', 'Ž' => 'Z', 'ź' => 'z', 'ż' => 'z', 'ž' => 'z',
    ];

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
        $driver = (string) config("database.connections.{$resolvedConnection}.driver", '');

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

            /** @var array<string, list<array{id: int|string, truncated: string}>> $collisionCandidates */
            $collisionCandidates = [];
            /** @var array<string, array{source_table: string, source_column: string, target_table: string, target_column: string, max_length: int, check_collision?: bool}> $collisionRuleMap */
            $collisionRuleMap = [];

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

                    if (($rule['check_collision'] ?? false) === true && ! $isDeleted && trim($truncated) !== '') {
                        $collisionCandidates[$col][] = [
                            'id' => $rowId,
                            'truncated' => $truncated,
                        ];
                        $collisionRuleMap[$col] = $rule;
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

            foreach ($collisionCandidates as $col => $entries) {
                if (count($entries) < 2) {
                    continue;
                }

                $collationSpec = $this->resolveTargetCollation(
                    $db,
                    $schema,
                    $resolvedConnection,
                    $driver,
                    $collisionRuleMap[$col],
                );

                foreach ($this->detectCollationCollisions($db, $driver, $table, $col, $entries, $collationSpec) as $collision) {
                    $collisionRisks[] = $collision;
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

    /**
     * @param  array{target_table: string, target_column: string}  $rule
     * @return array{charset: string, collation: string}
     */
    private function resolveTargetCollation(
        ConnectionInterface $db,
        Builder $schema,
        string $connectionName,
        string $driver,
        array $rule,
    ): array {
        $fallbackCharset = (string) (config('database.connections.mysql.charset') ?: 'utf8mb4');
        $fallbackCollation = (string) (config('database.connections.mysql.collation') ?: 'utf8mb4_unicode_ci');

        $configuredCharset = config("database.connections.{$connectionName}.charset");
        $configuredCollation = config("database.connections.{$connectionName}.collation");

        $charset = is_string($configuredCharset) && $configuredCharset !== '' ? $configuredCharset : $fallbackCharset;
        $collation = is_string($configuredCollation) && $configuredCollation !== '' ? $configuredCollation : $fallbackCollation;

        if ($this->isMySqlFamily($driver)) {
            if ($schema->hasTable($rule['target_table']) && $schema->hasColumn($rule['target_table'], $rule['target_column'])) {
                $columnInfo = $db->selectOne(
                    'SELECT CHARACTER_SET_NAME AS charset_name, COLLATION_NAME AS collation_name FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1',
                    [$rule['target_table'], $rule['target_column']],
                );

                if (is_object($columnInfo)) {
                    $vars = get_object_vars($columnInfo);
                    $colCharset = $vars['charset_name'] ?? null;
                    $colCollation = $vars['collation_name'] ?? null;
                    if (is_string($colCharset) && $colCharset !== '') {
                        $charset = $colCharset;
                    }
                    if (is_string($colCollation) && $colCollation !== '') {
                        $collation = $colCollation;
                    }
                }
            } elseif (! is_string($configuredCollation) || $configuredCollation === '') {
                $connDefaults = $db->selectOne('SELECT @@collation_connection AS collation_name, @@character_set_connection AS charset_name');
                if (is_object($connDefaults)) {
                    $vars = get_object_vars($connDefaults);
                    if (is_string($vars['charset_name'] ?? null) && $vars['charset_name'] !== '') {
                        $charset = $vars['charset_name'];
                    }
                    if (is_string($vars['collation_name'] ?? null) && $vars['collation_name'] !== '') {
                        $collation = $vars['collation_name'];
                    }
                }
            }
        }

        return [
            'charset' => $this->sanitizeIdentifier($charset, 'utf8mb4'),
            'collation' => $this->sanitizeIdentifier($collation, 'utf8mb4_unicode_ci'),
        ];
    }

    /**
     * @param  list<array{id: int|string, truncated: string}>  $entries
     * @param  array{charset: string, collation: string}  $collationSpec
     * @return list<array{source_table: string, source_column: string, truncated_key: string, row_ids: list<int|string>}>
     */
    private function detectCollationCollisions(
        ConnectionInterface $db,
        string $driver,
        string $sourceTable,
        string $sourceColumn,
        array $entries,
        array $collationSpec,
    ): array {
        $uniqueTruncated = array_values(array_unique(array_column($entries, 'truncated')));

        /** @var array<string, string> $bucketKeyByValue */
        $bucketKeyByValue = $this->isMySqlFamily($driver)
            ? $this->resolveMySqlSortKeys($db, $uniqueTruncated, $collationSpec['charset'], $collationSpec['collation'])
            : [];

        /** @var array<string, array{sample: string, row_ids: list<int|string>}> $buckets */
        $buckets = [];
        foreach ($entries as $entry) {
            $truncated = $entry['truncated'];
            $bucketKey = $bucketKeyByValue[$truncated]
                ?? $this->normalizePhpCollationKey($truncated, $collationSpec['collation']);

            if ($bucketKey === '') {
                continue;
            }

            if (! isset($buckets[$bucketKey])) {
                $buckets[$bucketKey] = [
                    'sample' => $truncated,
                    'row_ids' => [],
                ];
            }
            $buckets[$bucketKey]['row_ids'][] = $entry['id'];
        }

        $collisions = [];
        foreach ($buckets as $bucket) {
            if (count($bucket['row_ids']) < 2) {
                continue;
            }

            $collisions[] = [
                'source_table' => $sourceTable,
                'source_column' => $sourceColumn,
                'truncated_key' => $this->normalizePhpCollationKey($bucket['sample'], $collationSpec['collation']),
                'row_ids' => $bucket['row_ids'],
            ];
        }

        return $collisions;
    }

    /**
     * @param  list<string>  $values
     * @return array<string, string>
     */
    private function resolveMySqlSortKeys(
        ConnectionInterface $db,
        array $values,
        string $charset,
        string $collation,
    ): array {
        if ($values === []) {
            return [];
        }

        // MySQL WEIGHT_STRING() menyertakan bobot spasi akhir (mis. 0x0209 pada utf8mb4_unicode_ci)
        // meskipun operator kesetaraan `=` mengabaikan spasi akhir pada kolasi PAD SPACE.
        $isPadSpace = $this->isMySqlPadSpaceCollation($db, $charset, $collation);

        /** @var array<string, array{lookup: string, originals: list<string>}> $groupedLookups */
        $groupedLookups = [];
        foreach ($values as $value) {
            $lookup = $isPadSpace ? rtrim($value, ' ') : $value;
            if ($lookup === '') {
                $lookup = $value;
            }

            $mapKey = "\0{$lookup}";
            if (! isset($groupedLookups[$mapKey])) {
                $groupedLookups[$mapKey] = [
                    'lookup' => $lookup,
                    'originals' => [],
                ];
            }
            $groupedLookups[$mapKey]['originals'][] = $value;
        }

        $resolved = [];
        foreach (array_chunk(array_values($groupedLookups), 200) as $chunk) {
            $selects = [];
            $bindings = [];

            foreach ($chunk as $index => $item) {
                $selects[] = "SELECT {$index} AS idx, LOWER(HEX(WEIGHT_STRING(CONVERT(? USING {$charset}) COLLATE {$collation}))) AS weight_key";
                $bindings[] = $item['lookup'];
            }

            $rows = $db->select(implode(' UNION ALL ', $selects), $bindings);
            foreach ($rows as $row) {
                $vars = is_object($row) ? get_object_vars($row) : [];
                $idx = (int) ($vars['idx'] ?? -1);
                $weightKey = $vars['weight_key'] ?? null;
                if (isset($chunk[$idx]) && is_string($weightKey) && $weightKey !== '') {
                    foreach ($chunk[$idx]['originals'] as $originalValue) {
                        $resolved[$originalValue] = $weightKey;
                    }
                }
            }
        }

        return $resolved;
    }

    private function isMySqlPadSpaceCollation(ConnectionInterface $db, string $charset, string $collation): bool
    {
        $lowerCollation = strtolower($collation);
        if ($lowerCollation === 'binary' || strtolower($charset) === 'binary') {
            return false;
        }

        $row = $db->selectOne(
            "SELECT CASE WHEN CONVERT('a' USING {$charset}) COLLATE {$collation} = CONVERT('a ' USING {$charset}) COLLATE {$collation} THEN 1 ELSE 0 END AS is_pad_space",
        );

        if (is_object($row)) {
            $vars = get_object_vars($row);
            if (array_key_exists('is_pad_space', $vars)) {
                return (int) $vars['is_pad_space'] === 1;
            }
        }

        return ! str_contains($lowerCollation, '_0900_');
    }

    private function normalizePhpCollationKey(string $value, string $collation): string
    {
        $lowerCollation = strtolower($collation);

        if ($lowerCollation === 'binary') {
            return $value;
        }

        if (str_ends_with($lowerCollation, '_bin')) {
            return str_contains($lowerCollation, '_0900_') ? $value : rtrim($value, ' ');
        }

        $trimmed = str_contains($lowerCollation, '_0900_')
            ? $value
            : rtrim($value, ' ');
        if (trim($trimmed) === '') {
            return '';
        }

        $isCaseSensitive = str_ends_with($lowerCollation, '_cs');
        $isAccentSensitive = str_contains($lowerCollation, '_as_');

        if ($isAccentSensitive) {
            $normalized = class_exists(Normalizer::class)
                ? (Normalizer::normalize($trimmed, Normalizer::FORM_C) ?: $trimmed)
                : $trimmed;

            return $isCaseSensitive ? $normalized : mb_strtolower($normalized, 'UTF-8');
        }

        $folded = strtr($trimmed, self::LATIN_ACCENT_FOLD_MAP);
        if (class_exists(Normalizer::class)) {
            $decomposed = Normalizer::normalize($folded, Normalizer::FORM_KD);
            if ($decomposed !== false) {
                $folded = $decomposed;
            }
        }

        $stripped = preg_replace('/\p{M}+/u', '', $folded);
        $base = $stripped !== null ? $stripped : $folded;
        $base = strtr($base, self::LATIN_ACCENT_FOLD_MAP);

        return $isCaseSensitive ? $base : mb_strtolower($base, 'UTF-8');
    }

    private function isMySqlFamily(string $driver): bool
    {
        return in_array(strtolower($driver), ['mysql', 'mariadb'], true);
    }

    private function sanitizeIdentifier(string $identifier, string $fallback): string
    {
        return preg_match('/^[a-zA-Z0-9_]+$/', $identifier) === 1 ? $identifier : $fallback;
    }
}
