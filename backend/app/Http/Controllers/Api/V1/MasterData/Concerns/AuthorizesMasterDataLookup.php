<?php

namespace App\Http\Controllers\Api\V1\MasterData\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Menyesuaikan otorisasi indeks Master Data: `viewOptions` untuk endpoint `/api/v1/lookups/*`
 * dan `viewAny` untuk endpoint `/api/v1/master-data/*`.
 */
trait AuthorizesMasterDataLookup
{
    /**
     * @param  class-string  $modelClass
     */
    protected function authorizeMasterDataIndex(Request $request, string $modelClass): void
    {
        $ability = $request->is('api/v1/lookups/*') ? 'viewOptions' : 'viewAny';
        Gate::authorize($ability, $modelClass);
    }
}
