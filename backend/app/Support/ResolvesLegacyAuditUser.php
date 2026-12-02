<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

class ResolvesLegacyAuditUser
{
    public const UNMAPPED_MESSAGE = 'Identitas pengguna tidak terdaftar atau tidak dapat dipetakan ke database SIMRS.';

    /**
     * Resolve the authenticated user's legacy tbl_user.id without falling back to ID 1 or 0.
     * Rejects with 403 when tbl_user exists and the current user cannot be mapped.
     */
    public static function resolve(?Request $request = null): ?int
    {
        $user = self::resolveUser($request);
        $legacyUserId = $user?->getLegacyUserId();

        if (LegacyAccess::isAvailable('tbl_user') && ! $legacyUserId) {
            throw new HttpResponseException(response()->json([
                'message' => self::UNMAPPED_MESSAGE,
            ], 403));
        }

        return $legacyUserId;
    }

    /**
     * Resolve legacy tbl_user.id when available without throwing on unmapped optional contexts.
     * Never falls back to ID 1 or Laravel users.id.
     */
    public static function resolveNullable(?Request $request = null): ?int
    {
        return self::resolveUser($request)?->getLegacyUserId();
    }

    private static function resolveUser(?Request $request): ?User
    {
        $resolved = $request?->user() ?? request()->user() ?? auth()->user();

        return $resolved instanceof User ? $resolved : null;
    }
}
