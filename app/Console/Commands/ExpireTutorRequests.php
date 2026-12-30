<?php

namespace App\Console\Commands;

use App\Services\DirectScheduleRequestService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ExpireTutorRequests extends Command
{
    protected $signature = 'tutor-requests:expire {--grace=15 : Minutos de tolerancia tras la hora de inicio}';

    protected $description = 'Cierra automáticamente (status=rejected) las solicitudes flexibles tutor_requests cuya fecha/hora ya pasó.';

    public function handle(DirectScheduleRequestService $service): int
    {
        $grace = max(0, (int) $this->option('grace'));
        $expiredCount = $service->expireOutdatedRequests(null, null, $grace);

        if ($expiredCount > 0) {
            Log::info('tutor-requests:expire cerró propuestas vencidas', [
                'expired_count' => $expiredCount,
                'grace_minutes' => $grace,
            ]);
        }

        $this->info("Propuestas flexibles vencidas cerradas: {$expiredCount}");

        return self::SUCCESS;
    }
}
