<?php

namespace App\Support;

use App\Models\MasterDataAuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class MasterDataAuditLogger
{
    /**
     * Record Master Data activity in the primary audit log and mirror SIMRS activity when available.
     *
     * @param  array<string, mixed>  $metadata
     */
    public static function record(
        Request $request,
        string $action,
        int $statusCode,
        array $metadata = []
    ): void {
        $user = $request->user();
        $isVerifiedLocal = $user instanceof User
            && app(LegacyUserPermissionMapper::class)->isVerifiedLocalAccount($user);
        $legacyUserId = $isVerifiedLocal ? null : $user?->getLegacyUserId();
        $username = $user?->username;
        $userRole = $user instanceof User ? ($user->role ?? User::ROLE_USER) : null;
        $routeName = $request->route()?->getName();
        $path = $request->path();

        $auditMetadata = $metadata;
        if ($user instanceof User && is_array($user->permissions)) {
            $auditMetadata['permissions'] = array_values($user->permissions);
        }

        try {
            if (Schema::hasTable('master_data_audit_logs')) {
                MasterDataAuditLog::create([
                    'user_id' => $user?->id,
                    'legacy_user_id' => $legacyUserId,
                    'username' => $username,
                    'user_role' => $userRole,
                    'action' => $action,
                    'method' => $request->method(),
                    'path' => $path,
                    'route_name' => $routeName,
                    'status_code' => $statusCode,
                    'metadata' => $auditMetadata ?: null,
                    'ip_address' => $request->ip(),
                    'user_agent' => substr((string) $request->userAgent(), 0, 500),
                    'created_at' => now(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log internal Master Data: '.$e->getMessage());
        }

        if ($isVerifiedLocal) {
            return;
        }

        try {
            if (LegacyAccess::isAvailable('log_user')) {
                $detail = sprintf(
                    'Master Data %s [%s %s] (HTTP %d, legacy_user_id: %s)',
                    $action,
                    $request->method(),
                    $path,
                    $statusCode,
                    $legacyUserId !== null ? (string) $legacyUserId : 'null'
                );

                DB::connection('legacy')->table('log_user')->insert([
                    'waktu' => now(),
                    'user' => $username ?? 'system',
                    'role' => $userRole ?? 'master-data',
                    'log' => $detail,
                    'deleted_at' => '0000-00-00 00:00:00',
                    'status' => 1,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log legacy Master Data: '.$e->getMessage());
        }
    }
}
