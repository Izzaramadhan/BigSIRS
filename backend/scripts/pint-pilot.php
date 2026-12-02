<?php

declare(strict_types=1);

$backendRoot = dirname(__DIR__);
$pathsFile = $backendRoot.'/ci-pilot-paths.php';

if (! is_file($pathsFile)) {
    fwrite(STDERR, "File cakupan pilot Pint tidak ditemukan: {$pathsFile}\n");
    exit(1);
}

$paths = require $pathsFile;
if (! is_array($paths) || $paths === []) {
    fwrite(STDERR, "Daftar cakupan pilot Pint kosong.\n");
    exit(1);
}

foreach ($paths as $relativePath) {
    $fullPath = $backendRoot.'/'.$relativePath;
    if (! file_exists($fullPath)) {
        fwrite(STDERR, "Path pilot tidak ditemukan: {$relativePath}\n");
        exit(1);
    }
}

$extraArgs = array_slice($argv, 1);
if ($extraArgs === []) {
    $extraArgs = ['--test'];
}

$pintBin = $backendRoot.'/vendor/bin/pint';
if (! is_file($pintBin)) {
    fwrite(STDERR, "Binary Laravel Pint tidak ditemukan: {$pintBin}\n");
    exit(1);
}

$command = array_merge([PHP_BINARY, $pintBin], $extraArgs, $paths);
$descriptors = [
    0 => STDIN,
    1 => STDOUT,
    2 => STDERR,
];

$process = proc_open($command, $descriptors, $pipes, $backendRoot);
if (! is_resource($process)) {
    fwrite(STDERR, "Gagal menjalankan proses Laravel Pint.\n");
    exit(1);
}

exit(proc_close($process));
