<?php

namespace App\Services;

use Kreait\Firebase\Factory;
use Kreait\Firebase\Messaging\AndroidConfig;
use Kreait\Firebase\Messaging\ApnsConfig;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification;
use Kreait\Firebase\Exception\Messaging\NotFound;
use App\Models\FcmToken;
use Illuminate\Support\Facades\Log;

class FcmService
{
    /** Topics globales de producción que NUNCA deben dispararse desde entorno local (Regla D5). */
    public const PRODUCTION_BROADCAST_TOPICS = [
        'mass_notification',
        'tutor',
        'tutores',
        'estudiantes',
    ];

    protected $messaging;
    protected ?string $projectId = null;

    public function __construct()
    {
        try {
            $credentialsPath = config('services.firebase.credentials') ?? env('FIREBASE_CREDENTIALS');

            if ($credentialsPath) {
                $credentialsPath = ltrim($credentialsPath, './\\');
            }

            $fullPath = $credentialsPath ? base_path($credentialsPath) : null;

            if (!$fullPath || !is_file($fullPath)) {
                throw new \Exception("Archivo de credenciales de Firebase no encontrado o no es un archivo válido: {$fullPath}");
            }

            $raw = json_decode((string) file_get_contents($fullPath), true);
            $this->projectId = is_array($raw) ? ($raw['project_id'] ?? null) : null;

            $factory = (new Factory)->withServiceAccount($fullPath);
            $this->messaging = $factory->createMessaging();

            Log::info('FcmService: Firebase inicializado correctamente', [
                'project_id' => $this->projectId,
                'android_channel_id' => config('services.firebase.android_channel_id'),
            ]);
        } catch (\Throwable $e) {
            Log::error('FcmService: Error al inicializar Firebase', [
                'error' => $e->getMessage(),
                'error_class' => get_class($e),
            ]);
            throw $e;
        }
    }

    public function getProjectId(): ?string
    {
        return $this->projectId;
    }

    public function sendNotification($fcmToken, $title, $body, $data = [])
    {
        $normalizedData = $this->normalizeData($data);
        $androidConfig = $this->buildAndroidConfig();
        $channelId = config('services.firebase.android_channel_id') ?: 'default_manifest';

        try {
            $message = CloudMessage::withTarget('token', $fcmToken)
                ->withNotification(Notification::create($title, $body))
                ->withData($normalizedData)
                ->withAndroidConfig($androidConfig)
                ->withApnsConfig($this->buildApnsConfig());

            $result = $this->messaging->send($message);

            Log::info('FcmService: Push enviado', [
                'project_id' => $this->projectId,
                'channel_id' => $channelId,
                'type' => $normalizedData['type'] ?? 'unspecified',
                'screen' => $normalizedData['screen'] ?? 'unspecified',
                'token_hash' => substr(sha1((string) $fcmToken), 0, 10),
                'result' => $result,
            ]);

            return $result;
        } catch (\Throwable $e) {
            $classification = self::classifyException($e);

            Log::warning('FcmService: Error al enviar push', [
                'project_id' => $this->projectId,
                'channel_id' => $channelId,
                'type' => $normalizedData['type'] ?? 'unspecified',
                'screen' => $normalizedData['screen'] ?? 'unspecified',
                'token_hash' => substr(sha1((string) $fcmToken), 0, 10),
                'fcm_error_code' => $classification['code'],
                'remove_token' => $classification['remove_token'],
                'error' => $e->getMessage(),
                'error_class' => get_class($e),
            ]);
            throw $e;
        }
    }

    public function sendNotificationToTokens(array $fcmTokens, $title, $body, $data = []): array
    {
        $tokens = array_values(array_unique(array_filter($fcmTokens, fn($t) => is_string($t) && trim($t) !== '')));
        $results = [];
        $successCount = 0;
        $failureCount = 0;
        $removedCount = 0;

        foreach ($tokens as $fcmToken) {
            try {
                $result = $this->sendNotification($fcmToken, $title, $body, $data);
                $successCount++;

                $results[] = [
                    'token' => $fcmToken,
                    'success' => true,
                    'result' => $result,
                    'error_code' => null,
                    'remove_token' => false,
                ];
            } catch (\Throwable $e) {
                $failureCount++;
                $classification = self::classifyException($e);
                $removeToken = $classification['remove_token'];

                if ($removeToken) {
                    try {
                        FcmToken::where('token', $fcmToken)->delete();
                        $removedCount++;
                    } catch (\Throwable $ex) {
                        Log::error('FcmService: Error al eliminar token caducado de DB', [
                            'error' => $ex->getMessage(),
                        ]);
                    }
                }

                $results[] = [
                    'token' => $fcmToken,
                    'success' => false,
                    'error' => $e->getMessage(),
                    'error_class' => get_class($e),
                    'error_code' => $classification['code'],
                    'remove_token' => $removeToken,
                ];
            }
        }

        Log::info('FcmService: Resumen de lote enviado', [
            'project_id' => $this->projectId,
            'type' => $data['type'] ?? 'unspecified',
            'screen' => $data['screen'] ?? 'unspecified',
            'total_tokens' => count($tokens),
            'success_count' => $successCount,
            'failure_count' => $failureCount,
            'removed_tokens_count' => $removedCount,
        ]);

        return $results;
    }

    /**
     * Helper centralizado: envía push a todos los tokens activos de un usuario y limpia caducados.
     */
    public function sendToUser(int $userId, string $title, string $body, array $data = []): array
    {
        $tokens = FcmToken::forUser($userId)
            ->pluck('token')
            ->unique()
            ->values()
            ->all();

        if (empty($tokens)) {
            Log::info('FcmService: Usuario sin tokens FCM activos', [
                'user_id' => $userId,
                'type' => $data['type'] ?? 'unspecified',
            ]);
            return [];
        }

        return $this->sendNotificationToTokens($tokens, $title, $body, $data);
    }

    public static function isTopicBlockedInCurrentEnv(string $topic, ?string $envOverride = null): bool
    {
        $env = $envOverride ?? app()->environment();
        if ($env !== 'local') {
            return false;
        }

        if (filter_var(env('FCM_ALLOW_LOCAL_TOPICS', false), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        return in_array(strtolower(trim($topic)), self::PRODUCTION_BROADCAST_TOPICS, true);
    }

    public function sendToTopic(string $topic, string $title, string $body, array $data = [])
    {
        if (self::isTopicBlockedInCurrentEnv($topic)) {
            Log::warning('FcmService: Envío a topic global bloqueado en entorno local (Regla D5)', [
                'topic' => $topic,
                'project_id' => $this->projectId,
                'title' => $title,
            ]);

            return [
                'blocked_local_topic' => true,
                'topic' => $topic,
                'message' => "Envío al topic global '{$topic}' bloqueado en entorno local para proteger usuarios de producción.",
            ];
        }

        $normalizedData = $this->normalizeData($data);

        $message = CloudMessage::withTarget('topic', $topic)
            ->withNotification(Notification::create($title, $body))
            ->withData($normalizedData)
            ->withAndroidConfig($this->buildAndroidConfig())
            ->withApnsConfig($this->buildApnsConfig());

        return $this->messaging->send($message);
    }

    public function subscribeToTopic(string $topic, string|array $tokens): array
    {
        $tokens = array_values(array_filter(is_array($tokens) ? $tokens : [$tokens]));
        if (empty($tokens)) {
            return [];
        }

        return $this->messaging->subscribeToTopic($topic, $tokens);
    }

    public function normalizeData(array $data): array
    {
        $normalized = [];
        foreach ($data as $key => $value) {
            $stringKey = (string) $key;
            if (is_null($value)) {
                $normalized[$stringKey] = '';
            } elseif (is_string($value)) {
                $normalized[$stringKey] = $value;
            } elseif (is_bool($value)) {
                $normalized[$stringKey] = $value ? 'true' : 'false';
            } elseif (is_scalar($value)) {
                $normalized[$stringKey] = (string) $value;
            } else {
                $normalized[$stringKey] = json_encode($value, JSON_UNESCAPED_UNICODE) ?: '';
            }
        }

        return $normalized;
    }

    public static function defaultAndroidConfig(): AndroidConfig
    {
        $notification = [
            'sound' => 'default',
            'default_sound' => true,
            'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
        ];

        $channelId = config('services.firebase.android_channel_id');
        if (is_string($channelId) && trim($channelId) !== '') {
            $notification['channel_id'] = trim($channelId);
        }

        return AndroidConfig::fromArray([
            'priority' => 'high',
            'notification' => $notification,
        ]);
    }

    public static function defaultApnsConfig(): ApnsConfig
    {
        return ApnsConfig::fromArray([
            'headers' => [
                'apns-priority' => '10',
            ],
            'payload' => [
                'aps' => [
                    'sound' => 'default',
                    'content-available' => 1,
                ],
            ],
        ]);
    }

    public function buildAndroidConfig(): AndroidConfig
    {
        return self::defaultAndroidConfig();
    }

    public function buildApnsConfig(): ApnsConfig
    {
        return self::defaultApnsConfig();
    }

    /**
     * Clasifica excepciones de Firebase HTTP v1 según códigos oficiales de Google
     * para trazabilidad en logs y limpieza determinística de tokens caducados/inválidos.
     *
     * @return array{code: string, remove_token: bool}
     */
    public static function classifyException(\Throwable $e): array
    {
        $message = strtolower($e->getMessage());
        $class = strtolower(get_class($e));

        if (str_contains($message, 'sender_id_mismatch') ||
            str_contains($message, 'mismatchsenderid') ||
            str_contains($message, 'sender id mismatch')) {
            return ['code' => 'SENDER_ID_MISMATCH', 'remove_token' => true];
        }

        if ($e instanceof NotFound ||
            str_contains($class, 'notfound') ||
            str_contains($class, 'unregistered') ||
            str_contains($message, 'notregistered') ||
            str_contains($message, 'not registered') ||
            str_contains($message, 'requested entity was not found') ||
            str_contains($message, 'unregistered')) {
            return ['code' => 'UNREGISTERED', 'remove_token' => true];
        }

        if (str_contains($message, 'invalid registration token') ||
            str_contains($message, 'registration token is not a valid fcm registration token')) {
            return ['code' => 'INVALID_ARGUMENT', 'remove_token' => true];
        }

        if (str_contains($message, 'quota_exceeded') || str_contains($message, 'rate limit')) {
            return ['code' => 'QUOTA_EXCEEDED', 'remove_token' => false];
        }

        if (str_contains($message, 'unavailable') || str_contains($message, 'timed out') || str_contains($message, 'timeout')) {
            return ['code' => 'UNAVAILABLE', 'remove_token' => false];
        }

        return ['code' => 'UNKNOWN', 'remove_token' => false];
    }

    private function shouldRemoveTokenFromException(\Throwable $e): bool
    {
        return self::classifyException($e)['remove_token'];
    }
}
