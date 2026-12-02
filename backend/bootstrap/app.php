<?php

use App\Http\Middleware\AuditMasterDataAction;
use App\Http\Middleware\EnsureMasterDataAccess;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\SyncLegacyUserPermissions;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => null);
        $middleware->alias([
            'permission' => EnsurePermission::class,
            'master-data.access' => EnsureMasterDataAccess::class,
            'master-data.audit' => AuditMasterDataAction::class,
            'legacy.permissions.sync' => SyncLegacyUserPermissions::class,
        ]);
        $middleware->appendToPriorityList(
            Authenticate::class,
            SyncLegacyUserPermissions::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
