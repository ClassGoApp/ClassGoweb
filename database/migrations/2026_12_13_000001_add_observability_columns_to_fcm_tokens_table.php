<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('fcm_tokens')) {
            return;
        }

        Schema::table('fcm_tokens', function (Blueprint $table) {
            if (!Schema::hasColumn('fcm_tokens', 'platform')) {
                $table->string('platform', 20)->nullable()->after('token');
            }
            if (!Schema::hasColumn('fcm_tokens', 'app_version')) {
                $table->string('app_version', 30)->nullable()->after('platform');
            }
            if (!Schema::hasColumn('fcm_tokens', 'last_refreshed_at')) {
                $table->timestamp('last_refreshed_at')->nullable()->after('app_version');
                $table->index('last_refreshed_at', 'idx_fcm_tokens_last_refreshed_at');
            }
        });

        DB::table('fcm_tokens')
            ->whereNull('last_refreshed_at')
            ->update([
                'last_refreshed_at' => DB::raw('COALESCE(updated_at, created_at, CURRENT_TIMESTAMP)'),
            ]);
    }

    public function down(): void
    {
        if (!Schema::hasTable('fcm_tokens')) {
            return;
        }

        Schema::table('fcm_tokens', function (Blueprint $table) {
            if (Schema::hasColumn('fcm_tokens', 'last_refreshed_at')) {
                $table->dropIndex('idx_fcm_tokens_last_refreshed_at');
                $table->dropColumn('last_refreshed_at');
            }
            if (Schema::hasColumn('fcm_tokens', 'app_version')) {
                $table->dropColumn('app_version');
            }
            if (Schema::hasColumn('fcm_tokens', 'platform')) {
                $table->dropColumn('platform');
            }
        });
    }
};
