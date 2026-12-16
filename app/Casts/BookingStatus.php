<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

class BookingStatus implements CastsAttributes
{
    public const ACCEPTED = 1;
    public const PENDING = 2;
    public const NOT_COMPLETED = 3;
    public const REJECTED = 4;
    public const COMPLETED = 5;
    public const IN_PROGRESS = 6;

    /**
     * Estados que ocupan agenda (bloquean solapamiento de tutor y estudiante).
     * Los estados 3 (No completado), 4 (Rechazado) y 5 (Completado) NUNCA bloquean.
     */
    public const BUSY_STATUSES = [
        self::ACCEPTED,
        self::PENDING,
        self::IN_PROGRESS,
    ];

    /**
     * Estados elegibles para cerrarse automáticamente como Completado (5) al vencer end_time.
     */
    public const COMPLETABLE_STATUSES = [
        self::ACCEPTED,
        self::IN_PROGRESS,
    ];

    public static $statuses = [
        'Aceptado'      => self::ACCEPTED,
        'Pendiente'     => self::PENDING,
        'No completado' => self::NOT_COMPLETED,
        'Rechazado'     => self::REJECTED,
        'Completado'    => self::COMPLETED,
        'Cursando'      => self::IN_PROGRESS,
    ];

    /**
     * Normaliza cualquier representación (int, string numérico, etiqueta en cualquier casing o snake_case)
     * al código entero canónico (1..6), o null si no es válido.
     */
    public static function normalize(mixed $status): ?int
    {
        if (is_int($status)) {
            return in_array($status, self::$statuses, true) ? $status : null;
        }

        if (is_numeric($status)) {
            $intVal = (int) $status;
            return in_array($intVal, self::$statuses, true) ? $intVal : null;
        }

        if (!is_string($status)) {
            return null;
        }

        $key = mb_strtolower(trim($status));
        $key = str_replace(['_', '-'], ' ', $key);
        $key = preg_replace('/\s+/', ' ', $key) ?? $key;

        return match ($key) {
            'aceptado', 'accepted', 'active', 'aceito' => self::ACCEPTED,
            'pendiente', 'pending', 'pendente' => self::PENDING,
            'no completado', 'not completed', 'expired', 'expirado', 'não concluído' => self::NOT_COMPLETED,
            'rechazado', 'rejected', 'observado', 'observed', 'cancelled', 'cancelado' => self::REJECTED,
            'completado', 'completed', 'concluído' => self::COMPLETED,
            'cursando', 'in progress', 'en curso' => self::IN_PROGRESS,
            default => null,
        };
    }

    /**
     * Devuelve la etiqueta canónica (ej. 'Aceptado') a partir de código o string.
     */
    public static function label(mixed $status): ?string
    {
        $code = self::normalize($status);
        if ($code === null) {
            return null;
        }

        $map = array_flip(self::$statuses);
        return $map[$code] ?? null;
    }

    public static function isBusy(mixed $status): bool
    {
        $code = self::normalize($status);
        return $code !== null && in_array($code, self::BUSY_STATUSES, true);
    }

    /**
     * Cast the given value.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        $map = array_flip(self::$statuses);
        return $map[$value] ?? $value;
    }

    /**
     * Prepare the given value for storage.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        return self::normalize($value) ?? (self::$statuses[$value] ?? $value);
    }
}
