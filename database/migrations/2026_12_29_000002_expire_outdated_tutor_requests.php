<?php

use App\Services\DirectScheduleRequestService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Cierra de una vez todas las solicitudes flexibles históricas vencidas en BD
     * (por ejemplo pruebas antiguas de meses anteriores) sin crear nuevos estados.
     */
    public function up(): void
    {
        app(DirectScheduleRequestService::class)->expireOutdatedRequests();
    }

    public function down(): void
    {
        // No revertir propuestas ya vencidas en el pasado.
    }
};
