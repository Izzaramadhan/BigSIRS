<?php

declare(strict_types=1);

$backendRoot = dirname(__DIR__);
$pintBin = $backendRoot.'/vendor/bin/pint';

if (! is_file($pintBin)) {
    fwrite(STDERR, "Binary Laravel Pint tidak ditemukan: {$pintBin}\n");
    exit(1);
}

$extraArgs = array_slice($argv, 1);
$command = array_merge([PHP_BINARY, $pintBin, '--test', '--format=json'], $extraArgs);

$descriptors = [
    0 => STDIN,
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];

$process = proc_open($command, $descriptors, $pipes, $backendRoot);
if (! is_resource($process)) {
    fwrite(STDERR, "Gagal menjalankan proses Laravel Pint.\n");
    exit(1);
}

$stdout = stream_get_contents($pipes[1]) ?: '';
$stderr = stream_get_contents($pipes[2]) ?: '';
fclose($pipes[1]);
fclose($pipes[2]);

$exitCode = proc_close($process);

if ($stderr !== '') {
    fwrite(STDERR, $stderr);
}

$decoded = json_decode(trim($stdout), true);
if (! is_array($decoded)) {
    if ($stdout !== '') {
        fwrite(STDOUT, $stdout."\n");
    }
    exit($exitCode);
}

$files = is_array($decoded['files'] ?? null) ? $decoded['files'] : [];
$failCount = count($files);

$byDirectory = [];
foreach ($files as $entry) {
    $path = str_replace('\\', '/', (string) ($entry['path'] ?? ''));
    $segments = $path !== '' ? explode('/', $path) : ['(unknown)'];
    $bucket = count($segments) >= 3
        ? implode('/', array_slice($segments, 0, 3))
        : (count($segments) >= 2 ? implode('/', array_slice($segments, 0, 2)) : $segments[0]);
    $byDirectory[$bucket] = ($byDirectory[$bucket] ?? 0) + 1;
}
arsort($byDirectory);

if ($failCount === 0) {
    $summaryLines = [
        '### Pint Global (Backend)',
        '',
        'Status: **LULUS** (`0` file dengan ketidaksesuaian gaya).',
    ];
    fwrite(STDOUT, "Pint global: LULUS (0 temuan gaya).\n");
} else {
    $summaryLines = [
        '### Pint Global (Backend)',
        '',
        "Status: **{$failCount} file** memiliki temuan gaya (informasional).",
        '',
        '| Direktori / Grup | Jumlah File |',
        '| :--- | ---: |',
    ];

    fwrite(STDOUT, "Pint global: {$failCount} file memiliki ketidaksesuaian gaya.\n\n");
    fwrite(STDOUT, "Ringkasan per direktori:\n");
    foreach ($byDirectory as $dir => $count) {
        fwrite(STDOUT, sprintf("  %4d  %s\n", $count, $dir));
        $summaryLines[] = "| `{$dir}` | {$count} |";
    }
}

$summaryPath = getenv('GITHUB_STEP_SUMMARY');
if (is_string($summaryPath) && $summaryPath !== '') {
    file_put_contents($summaryPath, implode("\n", $summaryLines)."\n\n", FILE_APPEND);
}

if ($failCount > 0) {
    fwrite(STDOUT, "\nDaftar file dengan temuan Pint:\n");
    foreach ($files as $entry) {
        $path = str_replace('\\', '/', (string) ($entry['path'] ?? ''));
        $fixers = implode(', ', (array) ($entry['fixers'] ?? []));
        fwrite(STDOUT, "  - {$path}".($fixers !== '' ? " [{$fixers}]" : '')."\n");
    }
}

exit($exitCode);
