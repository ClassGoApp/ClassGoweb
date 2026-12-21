<?php

namespace App\Console\Commands;

use App\Models\FcmToken;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PruneStaleFcmTokens extends Command
{
    protected $signature = 'fcm:prune-stale {--days=60 : Días de inactividad antes de purgar el token}';

    protected $description = 'Elimina tokens FCM sin refrescar por más de N días (buena práctica oficial de Google FCM)';

    public function handle(): int
    {
        $days = max(7, (int) $this->option('days'));
        $deleted = FcmToken::stale($days)->delete();

        Log::info('PruneStaleFcmTokens: Limpieza ejecutada', [
            'days_threshold' => $days,
            'deleted_count' => $deleted,
        ]);

        $this->info("Tokens FCM obsoletos eliminados (>{$days} días): {$deleted}");

        return self::SUCCESS;
    }
}
