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
     * Menu SIMRS wajib untuk modul Master Data yang sudah menerapkan gerbang per-menu.
     *
     * @var array<string, string>
     */
    private const MASTER_DATA_RESOURCE_MENUS = [
        'buildings' => User::MENU_MASTER_DATA_BUILDINGS,
        'floors' => User::MENU_MASTER_DATA_FLOORS,
        'wards' => User::MENU_MASTER_DATA_WARDS,
        'room-classes' => User::MENU_MASTER_DATA_ROOM_CLASSES,
        'rooms' => User::MENU_MASTER_DATA_ROOMS,
        'beds' => User::MENU_MASTER_DATA_BEDS,
        'polyclinics' => User::MENU_MASTER_DATA_POLYCLINICS,
        'employees' => User::MENU_MASTER_DATA_EMPLOYEES,
        'doctors' => User::MENU_MASTER_DATA_DOCTORS,
        'doctor-schedules' => User::MENU_MASTER_DATA_DOCTOR_SCHEDULES,
    ];

    /**
     * Multi-menu OR untuk endpoint dropdown `/options` dan referensi silang antar-modul.
     *
     * @var array<string, array<int, string>>
     */
    private const MASTER_DATA_OPTION_MENUS = [
        'buildings' => [User::MENU_MASTER_DATA_BUILDINGS, User::MENU_MASTER_DATA_FLOORS],
        'floors' => [User::MENU_MASTER_DATA_FLOORS, User::MENU_MASTER_DATA_WARDS],
        'wards' => [User::MENU_MASTER_DATA_WARDS, User::MENU_MASTER_DATA_ROOMS],
        'room-classes' => [User::MENU_MASTER_DATA_ROOM_CLASSES, User::MENU_MASTER_DATA_ROOMS],
        'rooms' => [User::MENU_MASTER_DATA_ROOMS, User::MENU_MASTER_DATA_BEDS],
        'polyclinics' => [User::MENU_MASTER_DATA_POLYCLINICS, User::MENU_MASTER_DATA_DOCTOR_SCHEDULES],
    ];

    /**
     * Enforce granular Master Data permissions (read, write, options, status, export)
     * plus SIMRS per-menu gates on consolidated Master Data routes.
     */
    public function handle(Request $request, Closure $next): Response
    {
        Gate::authorize($this->resolvePermission($request));

        $requiredMenus = $this->resolveRequiredMenus($request);
        if ($requiredMenus !== []) {
            Gate::authorize('master-data.menu', [$requiredMenus]);
        }

        return $next($request);
    }

    /**
     * Resolve required SIMRS menu permissions for protected `/api/v1/master-data/*` endpoints.
     *
     * @return array<int, string>
     */
    private function resolveRequiredMenus(Request $request): array
    {
        $path = trim(strtolower($request->path()), '/');
        if (! str_starts_with($path, 'api/v1/master-data/')) {
            return [];
        }

        $subPath = substr($path, strlen('api/v1/master-data/'));
        $resource = explode('/', $subPath)[0];
        if ($resource === '') {
            return [];
        }

        $actionMethod = strtolower((string) $request->route()?->getActionMethod());
        $isOptions = in_array($actionMethod, ['options', 'servicetypes'], true)
            || str_ends_with($path, '/options')
            || str_ends_with($path, '/service-types');

        if ($isOptions && isset(self::MASTER_DATA_OPTION_MENUS[$resource])) {
            return self::MASTER_DATA_OPTION_MENUS[$resource];
        }

        if (isset(self::MASTER_DATA_RESOURCE_MENUS[$resource])) {
            return [self::MASTER_DATA_RESOURCE_MENUS[$resource]];
        }

        return [];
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
