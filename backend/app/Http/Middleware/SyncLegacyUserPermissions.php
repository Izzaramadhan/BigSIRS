<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\LegacyUserPermissionMapper;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menyelaraskan role & izin akun terkelola SIMRS pada setiap request sesi aktif
 * sehingga pencabutan atau penurunan hak SIMRS berlaku seketika tanpa login ulang.
 */
class SyncLegacyUserPermissions
{
    public const string SYNCED_ATTRIBUTE = '_legacy_permissions_synced';

    public function __construct(private readonly LegacyUserPermissionMapper $mapper) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->attributes->get(self::SYNCED_ATTRIBUTE, false)) {
            $user = $request->user();
            if ($user instanceof User && $user->exists) {
                $user->refresh();
                $this->mapper->syncActiveSession($user);
            }

            $request->attributes->set(self::SYNCED_ATTRIBUTE, true);
        }

        return $next($request);
    }
}
