<?php

use App\Support\LegacyUserPermissionMapper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'permission_source')) {
            return;
        }

        app(LegacyUserPermissionMapper::class)->backfillPermissionSources();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Rekonsiliasi log aktivitas & izin tak terkonfirmasi bersifat non-destruktif; rollback tidak mengembalikan izin lama.
    }
};
