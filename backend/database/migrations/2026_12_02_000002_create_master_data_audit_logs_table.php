<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('master_data_audit_logs')) {
            return;
        }

        Schema::create('master_data_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('legacy_user_id')->nullable()->index();
            $table->string('username', 100)->nullable()->index();
            $table->string('user_role', 50)->nullable();
            $table->string('action', 50)->index();
            $table->string('method', 10);
            $table->string('path', 255);
            $table->string('route_name', 150)->nullable();
            $table->unsignedSmallInteger('status_code');
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('master_data_audit_logs');
    }
};
