<?php

namespace App\Http\Middleware;

use App\Support\MasterDataAuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuditMasterDataAction
{
    /**
     * Handle an incoming request and audit mutating / export Master Data actions on success.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response->isSuccessful()) {
            return $response;
        }

        $action = $this->resolveAction($request);
        if ($action !== null) {
            MasterDataAuditLogger::record($request, $action, $response->getStatusCode(), [
                'query' => $request->query() ?: null,
            ]);
        }

        return $response;
    }

    private function resolveAction(Request $request): ?string
    {
        $path = strtolower($request->path());
        $method = strtoupper($request->method());

        if ($method === 'GET' && str_ends_with($path, '/export')) {
            return 'export';
        }

        if ($method === 'PATCH' && (str_ends_with($path, '/status') || str_ends_with($path, '/visibility'))) {
            return 'status';
        }

        return match ($method) {
            'POST' => 'create',
            'PUT', 'PATCH' => 'update',
            'DELETE' => 'delete',
            default => null,
        };
    }
}
