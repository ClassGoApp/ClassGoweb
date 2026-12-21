<?php

namespace App\Console\Commands;

use App\Models\EmailBatch;
use App\Models\EmailBatchItem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;
use App\Mail\TutoriaInstanteNotificacionMail;
use App\Services\FcmService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;


class BatchesTick extends Command
{

    // protected $signature = 'batches:tick';
    protected $signature = 'batches:tick {--batch_id=}';

    protected $description = 'Envía emails por lotes desde email_batches/email_batch_items (tick cada minuto)';

  

    public function handle(): int
    {
        $batchIdOpt = (int) ($this->option('batch_id') ?? 0);

        // 0) cerrar batches expirados (global, rápido)
        EmailBatch::query()
            ->whereIn('status', ['pending', 'running'])
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->update([
                'status' => 'done',
                'last_error' => 'expired',
                'updated_at' => now(),
            ]);

        // 1) Seleccionar batches a procesar
        $batchesQ = EmailBatch::query()
            ->whereIn('status', ['pending', 'running'])
            ->where(function ($q) {
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->orderBy('id');

        if ($batchIdOpt > 0) {
            $batchesQ->where('id', $batchIdOpt);
        } else {
            // evita que un tick enorme mate el server si hay muchos
            $batchesQ->limit(25);
        }

        $batches = $batchesQ->get();

        if ($batches->isEmpty()) {
            return self::SUCCESS;
        }

        foreach ($batches as $candidate) {
            $batchId = (int) $candidate->id;

            // ✅ lock POR batch (no global)
            $lockName = "classgo_batches_tick_batch_{$batchId}";
            $gotLock = (int) (DB::selectOne("SELECT GET_LOCK(?, 0) AS l", [$lockName])->l ?? 0);
            if ($gotLock !== 1) {
                continue; // otro proceso ya lo está tickeando
            }

            try {
                // 2) Reservar items del batch (TX corta)
                [$batch, $items] = DB::transaction(function () use ($batchId) {

                    $batch = EmailBatch::query()
                        ->where('id', $batchId)
                        ->whereIn('status', ['pending', 'running'])
                        ->lockForUpdate()
                        ->first();

                    if (!$batch) return [null, collect()];

                    if ($batch->expires_at && now()->greaterThanOrEqualTo($batch->expires_at)) {
                        $batch->update([
                            'status' => 'done',
                            'last_error' => 'expired',
                            'updated_at' => now(),
                        ]);
                        return [null, collect()];
                    }

                    if ($batch->status === 'pending') {
                        $batch->update([
                            'status' => 'running',
                            'updated_at' => now(),
                        ]);
                    }

                    $toSend = max(1, (int) $batch->batch_size);

                    $items = EmailBatchItem::query()
                        ->where('batch_id', $batch->id)
                        ->where('status', 'pending')
                        ->orderBy('position')
                        ->lockForUpdate()
                        ->limit($toSend)
                        ->get();

                    if ($items->isEmpty()) {
                        // ✅ no hay pendientes, solo esperar aceptaciones hasta expires_at
                        return [null, collect()];
                    }

                    EmailBatchItem::query()
                        ->whereIn('id', $items->pluck('id'))
                        ->update([
                            'status' => 'sending',
                            'updated_at' => now(),
                        ]);

                    return [$batch, $items];
                });

                if (!$batch || $items->isEmpty()) {
                    continue;
                }

                // 3) Enviar fuera de TX
                foreach ($items as $item) {

                    $user = DB::table('users')
                        ->join('profiles', 'profiles.user_id', '=', 'users.id')
                        ->where('users.id', $item->user_id)
                        ->select(
                            'users.email',
                            'profiles.first_name',
                            'profiles.last_name'
                        )
                        ->first();

                    if (!$user || !$user->email) {
                        EmailBatchItem::whereKey($item->id)->update([
                            'status' => 'failed',
                            'last_error' => 'User sin email',
                            'updated_at' => now(),
                        ]);
                        continue;
                    }

                    $email = $user->email;
                    $tutorName = trim($user->first_name . ' ' . $user->last_name);


                    if (!$email) {
                        EmailBatchItem::whereKey($item->id)->update([
                            'status' => 'failed',
                            'last_error' => 'User sin email',
                            'updated_at' => now(),
                        ]);
                        continue;
                    }

                    try {
                        $gifUrl = 'https://media.giphy.com/media/3o7aD2saalBwwftBIY/giphy.gif';
                        $description = "Un estudiante está buscando tutor para la materia ID {$batch->subject_id}.";

                        // token 1 vez
                        if (!$item->accept_token) {
                            EmailBatchItem::whereKey($item->id)->update([
                                'accept_token' => Str::random(60),
                                'updated_at' => now(),
                            ]);
                            $item->accept_token = EmailBatchItem::whereKey($item->id)->value('accept_token');
                        }
                        $subjectName = DB::table('subjects')
                            ->where('id', $batch->subject_id)
                            ->value('name');

                        $buttonUrl  = route('waitlist.accept', ['t' => $item->accept_token]);
                        $buttonText = 'Ir a lista de espera';

                        // Enviar también notificación push FCM (antes solo se enviaba correo en las olas del cron)
                        try {
                            $isDirectBatch = ((int) ($batch->batch_size ?? 0) === 1);
                            $batchMode = $isDirectBatch ? 'direct' : 'broadcast';
                            $fcmService = app(FcmService::class);
                            $fcmService->sendToUser(
                                (int) $item->user_id,
                                $isDirectBatch ? 'Solicitud de tutoría directa' : 'Solicitud de tutoría al instante',
                                $isDirectBatch
                                    ? "Un estudiante te solicitó directamente para {$subjectName}. Entra a la sala para aceptar."
                                    : "Tienes una solicitud de tutoría al instante para {$subjectName}. Entra y espera a ser elegido.",
                                [
                                    'type' => 'tutoria_instant',
                                    'screen' => 'solicitud_tutor',
                                    'mode' => $batchMode,
                                    'data_tutor' => json_encode([
                                        'id' => (int) $item->user_id,
                                        'nombre' => $tutorName,
                                        'materia' => $subjectName,
                                        'batch_id' => (int) $batch->id,
                                        'mode' => $batchMode,
                                        'accept_token' => $item->accept_token,
                                    ]),
                                ]
                            );
                        } catch (Throwable $fcmErr) {
                            Log::warning("BatchesTick: fallo FCM item {$item->id} (continuando con email): " . $fcmErr->getMessage());
                        }

                        Mail::to($email)->send(new TutoriaInstanteNotificacionMail(
                            tutorName: $tutorName,
                            subjectName: $subjectName,
                            subjectId: (int)$batch->subject_id,
                            gifUrl: $gifUrl,
                            description: $description,
                            buttonUrl: $buttonUrl,
                            buttonText: $buttonText,
                        ));

                        DB::transaction(function () use ($batch, $item) {
                            EmailBatchItem::whereKey($item->id)->update([
                                'status' => 'sent',
                                'sent_at' => now(),
                                'last_error' => null,
                                'updated_at' => now(),
                            ]);

                            EmailBatch::whereKey($batch->id)->increment('sent_count');
                        });
                    } catch (Throwable $e) {
                        EmailBatchItem::whereKey($item->id)->update([
                            'status' => 'failed',
                            'last_error' => $e->getMessage(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            } finally {
                DB::select("SELECT RELEASE_LOCK(?)", [$lockName]);
            }
        }

        return self::SUCCESS;
    }
}
