<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_devices', function (Blueprint $table) {
            $table->string('app_version', 20)->nullable()->after('user_agent');
            $table->timestamp('push_token_at')->nullable()->after('push_token');
            $table->timestamp('last_push_at')->nullable()->after('push_token_at');
            $table->string('last_push_error', 190)->nullable()->after('last_push_at');
        });
    }

    public function down(): void
    {
        Schema::table('staff_devices', function (Blueprint $table) {
            $table->dropColumn(['app_version', 'push_token_at', 'last_push_at', 'last_push_error']);
        });
    }
};
