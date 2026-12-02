<?php

namespace Tests\Unit\Scripts;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class RestoreLocalBackupScriptTest extends TestCase
{
    public function test_shell_script_enforces_local_loopback_hosts_and_valid_ports(): void
    {
        $shBinary = $this->findPosixShellBinary();
        if ($shBinary === null) {
            $this->markTestSkipped('POSIX sh binary is not available on this host.');
        }

        $tempDir = $this->makeTempDirectory('bigsirs-restore-sh-');

        try {
            $backupFile = $tempDir.DIRECTORY_SEPARATOR.'backup.sql';
            file_put_contents($backupFile, "-- test sql\n");

            $spyBinDir = $tempDir.DIRECTORY_SEPARATOR.'bin';
            mkdir($spyBinDir, 0777, true);
            $spyMarker = $tempDir.DIRECTORY_SEPARATOR.'mysql_invoked.log';
            $spyMysql = $spyBinDir.DIRECTORY_SEPARATOR.'mysql';
            $spyMarkerShell = $this->toPosixPath($spyMarker);
            file_put_contents(
                $spyMysql,
                "#!/usr/bin/env sh\nprintf '%s\\n' \"\$*\" >> \"{$spyMarkerShell}\"\ncat >/dev/null\nexit 0\n"
            );
            @chmod($spyMysql, 0755);

            $scriptPosix = $this->toPosixPath($this->repoRoot().DIRECTORY_SEPARATOR.'scripts'.DIRECTORY_SEPARATOR.'restore-local-backup.sh');
            $backupPosix = $this->toPosixPath($backupFile);
            $spyBinPosix = $this->toPosixPath($spyBinDir);

            // Default unset LEGACY_DB_HOST resolves to 127.0.0.1 and validates cleanly.
            $defaultResult = $this->runProcess(
                [$shBinary, $scriptPosix, '--validate-only', $backupPosix],
                ['LEGACY_DB_HOST' => null, 'LEGACY_DB_PORT' => null]
            );
            $this->assertSame(0, $defaultResult['exitCode'], $defaultResult['stderr']);
            $this->assertStringContainsString('127.0.0.1:3307', $defaultResult['stdout']);

            foreach ($this->allowedLoopbackHosts() as $host) {
                $result = $this->runProcess(
                    [$shBinary, $scriptPosix, '--validate-only', $backupPosix],
                    ['LEGACY_DB_HOST' => $host, 'LEGACY_DB_PORT' => '3307']
                );
                $this->assertSame(0, $result['exitCode'], "Expected allowed host '{$host}' to succeed: {$result['stderr']}");
            }

            foreach ($this->rejectedHosts() as $host) {
                $result = $this->runProcess(
                    [$shBinary, $scriptPosix, '--validate-only', $backupPosix],
                    ['LEGACY_DB_HOST' => $host, 'LEGACY_DB_PORT' => '3307']
                );
                $this->assertNotSame(0, $result['exitCode'], "Expected non-local host '{$host}' to be rejected.");
                $this->assertStringContainsString('Refusing non-local MySQL host', $result['stderr']);
            }

            foreach (['0', '65536', 'abc', ''] as $badPort) {
                $result = $this->runProcess(
                    [$shBinary, $scriptPosix, '--validate-only', $backupPosix],
                    ['LEGACY_DB_HOST' => '127.0.0.1', 'LEGACY_DB_PORT' => $badPort]
                );
                $this->assertNotSame(0, $result['exitCode'], "Expected invalid port '{$badPort}' to fail.");
                $this->assertStringContainsString('Invalid MySQL port', $result['stderr']);
            }

            // Non-validate mode must fail BEFORE invoking mysql on non-local hosts.
            @unlink($spyMarker);
            $rejectSpyResult = $this->runProcess(
                [$shBinary, '-c', 'PATH="'.$spyBinPosix.':$PATH" exec sh "'.$scriptPosix.'" "'.$backupPosix.'"'],
                ['LEGACY_DB_HOST' => 'remote-db.example.com', 'MYSQL_ROOT_PASSWORD' => 'dummy']
            );
            $this->assertNotSame(0, $rejectSpyResult['exitCode']);
            $this->assertFileDoesNotExist($spyMarker);

            // Normalized [::1] must reach mysql without brackets as --host=::1.
            $allowSpyResult = $this->runProcess(
                [$shBinary, '-c', 'PATH="'.$spyBinPosix.':$PATH" exec sh "'.$scriptPosix.'" "'.$backupPosix.'"'],
                ['LEGACY_DB_HOST' => ' [::1] ', 'MYSQL_ROOT_PASSWORD' => 'dummy']
            );
            $this->assertSame(0, $allowSpyResult['exitCode'], $allowSpyResult['stderr']);
            $this->assertFileExists($spyMarker);
            $this->assertStringContainsString('--host=::1', (string) file_get_contents($spyMarker));
        } finally {
            $this->removeDirectory($tempDir);
        }
    }

    public function test_powershell_script_enforces_local_loopback_hosts_and_valid_ports(): void
    {
        $psBinary = $this->findPowerShellBinary();
        if ($psBinary === null) {
            $this->markTestSkipped('PowerShell binary is not available on this host.');
        }

        $tempDir = $this->makeTempDirectory('bigsirs-restore-ps-');

        try {
            $backupFile = $tempDir.DIRECTORY_SEPARATOR.'backup.sql';
            file_put_contents($backupFile, "-- test sql\n");

            $spyMarker = $tempDir.DIRECTORY_SEPARATOR.'mysql_invoked.log';
            $spyCmd = $tempDir.DIRECTORY_SEPARATOR.(DIRECTORY_SEPARATOR === '\\' ? 'spy-mysql.cmd' : 'spy-mysql.sh');
            if (DIRECTORY_SEPARATOR === '\\') {
                file_put_contents($spyCmd, "@echo off\r\necho %* >> \"{$spyMarker}\"\r\nexit /b 0\r\n");
            } else {
                file_put_contents($spyCmd, "#!/usr/bin/env sh\nprintf '%s\\n' \"\$*\" >> \"{$spyMarker}\"\ncat >/dev/null\nexit 0\n");
                @chmod($spyCmd, 0755);
            }

            $scriptPath = $this->repoRoot().DIRECTORY_SEPARATOR.'scripts'.DIRECTORY_SEPARATOR.'restore-local-backup.ps1';
            $baseArgs = [$psBinary, '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', $scriptPath];

            // Default unset LEGACY_DB_HOST resolves to 127.0.0.1 and validates cleanly.
            $defaultResult = $this->runProcess(
                array_merge($baseArgs, ['-ValidateOnly', '-BackupFile', $backupFile]),
                ['LEGACY_DB_HOST' => null, 'LEGACY_DB_PORT' => null]
            );
            $this->assertSame(0, $defaultResult['exitCode'], $defaultResult['stderr']);
            $this->assertStringContainsString('127.0.0.1:3307', $defaultResult['stdout']);

            foreach ($this->allowedLoopbackHosts() as $host) {
                $result = $this->runProcess(
                    array_merge($baseArgs, ['-ValidateOnly', '-MySqlHost', $host, '-BackupFile', $backupFile]),
                    ['LEGACY_DB_HOST' => null]
                );
                $this->assertSame(0, $result['exitCode'], "Expected allowed host '{$host}' to succeed: {$result['stderr']}");
            }

            foreach ($this->rejectedHosts() as $host) {
                $paramResult = $this->runProcess(
                    array_merge($baseArgs, ['-ValidateOnly', '-MySqlHost', $host, '-BackupFile', $backupFile]),
                    ['LEGACY_DB_HOST' => null]
                );
                $this->assertNotSame(0, $paramResult['exitCode'], "Expected -MySqlHost '{$host}' to be rejected.");

                // Win32 proc_open/C-runtime omits zero-length env entries on Windows, making empty strings unset.
                if ($host === '' && DIRECTORY_SEPARATOR === '\\') {
                    continue;
                }

                $envResult = $this->runProcess(
                    array_merge($baseArgs, ['-ValidateOnly', '-BackupFile', $backupFile]),
                    ['LEGACY_DB_HOST' => $host]
                );
                $this->assertNotSame(0, $envResult['exitCode'], "Expected LEGACY_DB_HOST='{$host}' to be rejected.");
            }

            foreach (['0', '65536', 'abc', ''] as $badPort) {
                $result = $this->runProcess(
                    array_merge($baseArgs, ['-ValidateOnly', '-MySqlHost', '127.0.0.1', '-Port', $badPort, '-BackupFile', $backupFile]),
                    ['LEGACY_DB_HOST' => null]
                );
                $this->assertNotSame(0, $result['exitCode'], "Expected invalid port '{$badPort}' to fail.");
            }

            // Non-validate mode must fail BEFORE invoking MySqlBin on non-local hosts.
            @unlink($spyMarker);
            $rejectSpyResult = $this->runProcess(
                array_merge($baseArgs, ['-MySqlHost', 'remote-db.example.com', '-BackupFile', $backupFile, '-MySqlBin', $spyCmd]),
                ['LEGACY_DB_HOST' => null, 'MYSQL_ROOT_PASSWORD' => 'dummy']
            );
            $this->assertNotSame(0, $rejectSpyResult['exitCode']);
            $this->assertFileDoesNotExist($spyMarker);

            // Normalized [::1] must reach MySqlBin without brackets as --host=::1.
            $allowSpyResult = $this->runProcess(
                array_merge($baseArgs, ['-MySqlHost', ' [::1] ', '-BackupFile', $backupFile, '-MySqlBin', $spyCmd]),
                ['LEGACY_DB_HOST' => null, 'MYSQL_ROOT_PASSWORD' => 'dummy']
            );
            $this->assertSame(0, $allowSpyResult['exitCode'], $allowSpyResult['stderr']);
            $this->assertFileExists($spyMarker);
            $this->assertStringContainsString('--host=::1', (string) file_get_contents($spyMarker));
        } finally {
            $this->removeDirectory($tempDir);
        }
    }

    /**
     * @return list<string>
     */
    private function allowedLoopbackHosts(): array
    {
        return ['127.0.0.1', 'localhost', 'LOCALHOST', '  localhost  ', '::1', '[::1]'];
    }

    /**
     * @return list<string>
     */
    private function rejectedHosts(): array
    {
        return ['db.example.com', '10.0.0.5', '192.168.1.10', 'mysql', '', '   ', 'localhost.localdomain', '127.0.0.2'];
    }

    /**
     * @param  list<string>  $command
     * @param  array<string, string|null>  $env
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function runProcess(array $command, array $env): array
    {
        $filteredEnv = [];
        foreach ($env as $key => $value) {
            // PHP on Windows treats empty strings vs unset carefully; false unsets, '' preserves empty value.
            $filteredEnv[$key] = $value === null ? false : $value;
        }

        $process = new Process($command, $this->repoRoot(), $filteredEnv);
        $process->setTimeout(30);
        $process->run();

        return [
            'exitCode' => $process->getExitCode() ?? 1,
            'stdout' => $process->getOutput(),
            'stderr' => $process->getErrorOutput(),
        ];
    }

    private function findPosixShellBinary(): ?string
    {
        $finder = new ExecutableFinder;
        if (DIRECTORY_SEPARATOR !== '\\') {
            return $finder->find('sh') ?? (is_file('/bin/sh') ? '/bin/sh' : null);
        }

        $sh = $finder->find('sh');
        if ($sh !== null && $this->isUsableSh($sh)) {
            return $sh;
        }

        $candidates = [];
        $git = $finder->find('git');
        if ($git !== null) {
            $gitRoot = dirname($git, 2);
            $candidates[] = $gitRoot.DIRECTORY_SEPARATOR.'bin'.DIRECTORY_SEPARATOR.'sh.exe';
            $candidates[] = $gitRoot.DIRECTORY_SEPARATOR.'usr'.DIRECTORY_SEPARATOR.'bin'.DIRECTORY_SEPARATOR.'sh.exe';
        }
        $candidates[] = 'C:\\Program Files\\Git\\bin\\sh.exe';
        $candidates[] = 'C:\\Program Files\\Git\\usr\\bin\\sh.exe';

        foreach ($candidates as $candidate) {
            if (is_file($candidate) && $this->isUsableSh($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function isUsableSh(string $binary): bool
    {
        $probe = new Process([$binary, '-c', 'echo ok']);
        $probe->setTimeout(10);
        $probe->run();

        return $probe->getExitCode() === 0 && str_contains($probe->getOutput(), 'ok');
    }

    private function findPowerShellBinary(): ?string
    {
        $finder = new ExecutableFinder;

        return $finder->find('pwsh') ?? $finder->find('powershell');
    }

    private function repoRoot(): string
    {
        return dirname(__DIR__, 4);
    }

    private function toPosixPath(string $path): string
    {
        $normalized = str_replace('\\', '/', $path);
        if (DIRECTORY_SEPARATOR === '\\' && preg_match('/^([A-Za-z]):(.*)$/', $normalized, $matches) === 1) {
            return '/'.strtolower($matches[1]).$matches[2];
        }

        return $normalized;
    }

    private function makeTempDirectory(string $prefix): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.$prefix.bin2hex(random_bytes(8));
        mkdir($path, 0777, true);

        return $path;
    }

    private function removeDirectory(string $path): void
    {
        if (! is_dir($path)) {
            return;
        }

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($items as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }

        @rmdir($path);
    }
}
