<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rescata tokens Sanctum móviles existentes de usuarios activos (status = 1)
     * que tenían expiración corta de 7 días, convirtiéndolos en sesiones permanentes
     * (hasta los 5 dispositivos más recientes por usuario) sin obligarlos a re-loguearse.
     */
    public function up(): void
    {
        if (!Schema::hasTable('personal_access_tokens') || !Schema::hasTable('users')) {
            return;
        }

        $mobileTokenNames = ['lernen', 'classgoapp', 'mobile-app', 'learnen'];

        $activeUserIds = DB::table('users')
            ->where('status', 1)
            ->pluck('id');

        foreach ($activeUserIds as $userId) {
            $recentTokenIds = DB::table('personal_access_tokens')
                ->where('tokenable_id', $userId)
                ->whereIn('name', $mobileTokenNames)
                ->orderByDesc('id')
                ->limit(5)
                ->pluck('id');

            if ($recentTokenIds->isEmpty()) {
                continue;
            }

            DB::table('personal_access_tokens')
                ->whereIn('id', $recentTokenIds)
                ->whereNotNull('expires_at')
                ->update(['expires_at' => null]);
        }
    }

    public function down(): void
    {
        // No revertir: no queremos volver a desconectar sesiones móviles activas.
    }
};
