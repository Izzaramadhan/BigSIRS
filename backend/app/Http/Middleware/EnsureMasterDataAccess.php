<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class EnsureMasterDataAccess
{
    /**
     * Enforce granular Master Data permissions (read, write, options, status, export).
     */
    public function handle(Request $request, Closure $next): Response
    {
        Gate::authorize($this->resolvePermission($request));

        return $next($request);
    }

    private function resolvePermission(Request $request): string
    {
        $actionMethod = strtolower((string) $request->route()?->getActionMethod());
        $path = strtolower($request->path());
        $method = strtoupper($request->method());

        if (in_array($actionMethod, ['export'], true) || ($method === 'GET' && str_ends_with($path, '/export'))) {
            return User::PERMISSION_MASTER_DATA_EXPORT;
        }

        if (
            in_array($actionMethod, ['status', 'updatestatus', 'updatevisibility'], true)
            || ($method === 'PATCH' && (str_ends_with($path, '/status') || str_ends_with($path, '/visibility')))
        ) {
            return User::PERMISSION_MASTER_DATA_STATUS;
        }

        if (
            str_starts_with($path, 'api/v1/lookups/') && $method === 'GET'
            || in_array($actionMethod, ['options', 'lookup', 'servicetypes', 'list'], true)
        ) {
            return User::PERMISSION_MASTER_DATA_OPTIONS;
        }

        if (in_array($method, ['GET', 'HEAD'], true)) {
            return User::PERMISSION_MASTER_DATA_READ;
        }

        return User::PERMISSION_MASTER_DATA_WRITE;
    }
}
