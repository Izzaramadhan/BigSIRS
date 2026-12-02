<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'legacy_user_id',
    'username',
    'user_role',
    'action',
    'method',
    'path',
    'route_name',
    'status_code',
    'metadata',
    'ip_address',
    'user_agent',
    'created_at',
])]
class MasterDataAuditLog extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
