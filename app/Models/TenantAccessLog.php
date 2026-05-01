<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Carbon\Carbon;

class TenantAccessLog extends Model
{
    protected $fillable = [
        'tenant_id',
        'user_id',
        'user_email',
        'user_roles',
        'request_method',
        'request_path',
        'request_url',
        'request_ip',
        'user_agent',
        'route_name',
        'route_parameters',
        'result',
        'success',
        'reason',
        'required_permissions',
        'required_roles',
        'user_permissions',
        'processing_time_ms',
        'session_id',
        'tenant_database',
        'additional_data',
        'occurred_at',
    ];

    protected $casts = [
        'user_roles' => 'array',
        'route_parameters' => 'array',
        'required_permissions' => 'array',
        'required_roles' => 'array',
        'user_permissions' => 'array',
        'additional_data' => 'array',
        'success' => 'boolean',
        'processing_time_ms' => 'decimal:2',
        'occurred_at' => 'datetime',
    ];

    protected $dates = [
        'occurred_at',
    ];

    /**
     * Relación con el usuario (si existe)
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Tenant\User::class, 'user_id');
    }

    /**
     * Scopes para consultas frecuentes
     */
    public function scopeForTenant($query, string $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeSuccessful($query)
    {
        return $query->where('success', true);
    }

    public function scopeFailed($query)
    {
        return $query->where('success', false);
    }

    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    public function scopeByResult($query, string $result)
    {
        return $query->where('result', $result);
    }

    public function scopeByIp($query, string $ip)
    {
        return $query->where('request_ip', $ip);
    }

    public function scopeInDateRange($query, Carbon $startDate, Carbon $endDate)
    {
        return $query->whereBetween('occurred_at', [$startDate, $endDate]);
    }

    public function scopeSlowRequests($query, float $minTime = 100.0)
    {
        return $query->where('processing_time_ms', '>=', $minTime);
    }

    /**
     * Métodos de análisis
     */
    public static function getTopFailureReasons(string $tenantId, int $days = 7): array
    {
        return static::forTenant($tenantId)
            ->failed()
            ->where('occurred_at', '>=', Carbon::now()->subDays($days))
            ->groupBy('reason')
            ->selectRaw('reason, count(*) as count')
            ->orderByDesc('count')
            ->pluck('count', 'reason')
            ->toArray();
    }

    public static function getAccessStatsByHour(string $tenantId, int $days = 1): array
    {
        return static::forTenant($tenantId)
            ->where('occurred_at', '>=', Carbon::now()->subDays($days))
            ->selectRaw('HOUR(occurred_at) as hour, success, count(*) as count')
            ->groupBy('hour', 'success')
            ->get()
            ->groupBy('hour')
            ->map(function ($hourData) {
                return [
                    'successful' => $hourData->where('success', true)->sum('count'),
                    'failed' => $hourData->where('success', false)->sum('count'),
                ];
            })
            ->toArray();
    }

    public static function getTopIpsWithFailures(string $tenantId, int $days = 7, int $limit = 10): array
    {
        return static::forTenant($tenantId)
            ->failed()
            ->where('occurred_at', '>=', Carbon::now()->subDays($days))
            ->groupBy('request_ip')
            ->selectRaw('request_ip, count(*) as failure_count')
            ->orderByDesc('failure_count')
            ->limit($limit)
            ->pluck('failure_count', 'request_ip')
            ->toArray();
    }

    public static function getAverageProcessingTime(string $tenantId, int $days = 7): float
    {
        return static::forTenant($tenantId)
            ->where('occurred_at', '>=', Carbon::now()->subDays($days))
            ->whereNotNull('processing_time_ms')
            ->avg('processing_time_ms') ?? 0.0;
    }

    /**
     * Métodos helper
     */
    public function isSuccessful(): bool
    {
        return $this->success === true;
    }

    public function isFailed(): bool
    {
        return $this->success === false;
    }

    public function wasSlow(float $threshold = 100.0): bool
    {
        return $this->processing_time_ms && $this->processing_time_ms >= $threshold;
    }

    public function getFormattedDuration(): string
    {
        if (!$this->processing_time_ms) {
            return 'N/A';
        }
        
        if ($this->processing_time_ms < 1000) {
            return number_format($this->processing_time_ms, 2) . 'ms';
        }
        
        return number_format($this->processing_time_ms / 1000, 2) . 's';
    }

    public function getResultBadgeClass(): string
    {
        return match ($this->result) {
            'access_granted' => 'success',
            'access_denied', 'insufficient_permissions', 'insufficient_roles' => 'danger',
            'rate_limited' => 'warning',
            'inactive_user' => 'secondary',
            default => 'info'
        };
    }
}
