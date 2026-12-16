<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FcmToken extends Model
{
    protected $fillable = [
        'user_id',
        'token',
        'platform',
        'app_version',
        'last_refreshed_at',
    ];

    protected function casts(): array
    {
        return [
            'last_refreshed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId)
            ->whereNotNull('token')
            ->where('token', '!=', '');
    }

    /**
     * Tokens inactivos/caducados según guía oficial de Google FCM (umbral por defecto: 60 días).
     */
    public function scopeStale($query, int $days = 60)
    {
        $cutoff = now()->subDays($days);

        return $query->where(function ($q) use ($cutoff) {
            $q->where('last_refreshed_at', '<', $cutoff)
                ->orWhere(function ($q2) use ($cutoff) {
                    $q2->whereNull('last_refreshed_at')
                        ->where(function ($q3) use ($cutoff) {
                            $q3->where('updated_at', '<', $cutoff)
                                ->orWhere(function ($q4) use ($cutoff) {
                                    $q4->whereNull('updated_at')
                                        ->where('created_at', '<', $cutoff);
                                });
                        });
                });
        });
    }
}
