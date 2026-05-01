<?php

namespace App\Services;

use App\Models\TenantAccessLog;
use App\Notifications\SecurityBreachAlert;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;
use App\Models\User;

class SecurityNotificationService
{
    /**
     * Configuración de umbrales para alertas
     */
    protected array $thresholds = [
        'failed_attempts_per_minute' => 5,
        'failed_attempts_per_hour' => 15,
        'different_ips_per_hour' => 3,
        'rate_limit_threshold' => 10,
        'suspicious_patterns' => [
            'sql_injection' => ['select', 'union', 'drop', 'insert', 'update'],
            'path_traversal' => ['../', '..\\', '/etc/', '/var/'],
            'xss_patterns' => ['<script', 'javascript:', 'onerror='],
        ],
    ];
    
    /**
     * Lista de administradores que recibirán notificaciones
     */
    protected array $securityAdmins = [];
    
    public function __construct()
    {
        $this->loadSecurityAdmins();
    }
    
    /**
     * Analizar log de acceso y enviar notificaciones si es necesario
     */
    public function analyzeAndNotify(array $logData): void
    {
        try {
            // Determinar tipo de alerta y severidad
            $alertType = $this->determineAlertType($logData);
            $severity = $this->calculateSeverity($logData, $alertType);
            
            // Solo procesar si hay una alerta válida
            if ($alertType && $severity > 0) {
                $additionalData = $this->gatherAdditionalData($logData, $alertType);
                
                // Verificar si debemos enviar la notificación (evitar spam)
                if ($this->shouldSendNotification($logData, $alertType, $severity)) {
                    $this->sendSecurityAlert($logData, $alertType, $severity, $additionalData);
                    $this->recordNotificationSent($logData, $alertType, $severity);
                }
            }
            
        } catch (\Exception $e) {
            Log::error('SecurityNotificationService.analyzeAndNotify_failed', [
                'error' => $e->getMessage(),
                'log_data' => $logData,
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }
    
    /**
     * Determinar el tipo de alerta basado en los datos del log
     */
    protected function determineAlertType(array $logData): ?string
    {
        $result = $logData['result'] ?? '';
        $reason = $logData['reason'] ?? '';
        $requestPath = $logData['request_path'] ?? '';
        $userAgent = $logData['user_agent'] ?? '';
        $ip = $logData['request_ip'] ?? '';
        
        // Acceso denegado por permisos/roles
        if (in_array($result, ['insufficient_permissions', 'insufficient_roles'])) {
            return 'access_denied';
        }
        
        // Rate limiting
        if ($result === 'rate_limited') {
            return 'rate_limit_exceeded';
        }
        
        // Detectar patrones sospechosos
        if ($this->detectSuspiciousPatterns($requestPath, $userAgent)) {
            return 'suspicious_activity';
        }
        
        // Múltiples intentos fallidos
        if ($this->detectMultipleFailedAttempts($logData)) {
            return 'multiple_failed_attempts';
        }
        
        // Posible ataque de fuerza bruta
        if ($this->detectBruteForce($ip)) {
            return 'brute_force';
        }
        
        // Patrón de acceso inusual
        if ($this->detectUnusualAccessPattern($logData)) {
            return 'unusual_access_pattern';
        }
        
        return null;
    }
    
    /**
     * Calcular severidad de la alerta (1-4)
     */
    protected function calculateSeverity(array $logData, string $alertType): int
    {
        $severity = 1; // Base severity
        
        // Incrementar severidad basada en tipo de alerta
        $severity += match($alertType) {
            'brute_force', 'privilege_escalation' => 3,
            'suspicious_activity', 'multiple_failed_attempts' => 2,
            'unusual_access_pattern', 'rate_limit_exceeded' => 1,
            default => 0
        };
        
        // Factores adicionales
        $ip = $logData['request_ip'] ?? '';
        $userAgent = $logData['user_agent'] ?? '';
        
        // IPs sospechosas conocidas
        if ($this->isKnownMaliciousIp($ip)) {
            $severity += 2;
        }
        
        // User agents sospechosos
        if ($this->isSuspiciousUserAgent($userAgent)) {
            $severity += 1;
        }
        
        // Horario fuera de lo normal
        $hour = Carbon::parse($logData['timestamp'] ?? now())->hour;
        if ($hour < 6 || $hour > 23) {
            $severity += 1;
        }
        
        // Frecuencia de intentos
        $recentAttempts = $this->getRecentFailedAttempts($logData);
        if ($recentAttempts > 10) {
            $severity += 2;
        } elseif ($recentAttempts > 5) {
            $severity += 1;
        }
        
        return min($severity, 4); // Max severity = 4
    }
    
    /**
     * Recopilar datos adicionales para la alerta
     */
    protected function gatherAdditionalData(array $logData, string $alertType): array
    {
        $additionalData = [];
        
        if ($alertType === 'multiple_failed_attempts') {
            $additionalData['failed_attempts'] = $this->getRecentFailedAttempts($logData);
            $additionalData['time_window'] = '15 minutos';
        }
        
        if ($alertType === 'suspicious_activity') {
            $additionalData['suspicious_type'] = $this->identifySuspiciousType($logData);
            $additionalData['pattern'] = $this->identifySuspiciousPattern($logData);
        }
        
        if ($alertType === 'brute_force') {
            $additionalData['attack_duration'] = $this->getAttackDuration($logData);
            $additionalData['total_attempts'] = $this->getTotalAttackAttempts($logData);
        }
        
        return $additionalData;
    }
    
    /**
     * Verificar si debe enviarse la notificación (evitar spam)
     */
    protected function shouldSendNotification(array $logData, string $alertType, int $severity): bool
    {
        $cacheKey = $this->getNotificationCacheKey($logData, $alertType);
        
        // Cooldown basado en severidad
        $cooldownMinutes = match($severity) {
            1 => 60,  // 1 hora
            2 => 30,  // 30 minutos
            3 => 15,  // 15 minutos
            4 => 5,   // 5 minutos
            default => 60
        };
        
        $lastNotification = Cache::get($cacheKey);
        
        if ($lastNotification) {
            $timeSinceLastNotification = Carbon::now()->diffInMinutes(Carbon::parse($lastNotification));
            return $timeSinceLastNotification >= $cooldownMinutes;
        }
        
        return true;
    }
    
    /**
     * Enviar alerta de seguridad
     */
    protected function sendSecurityAlert(array $logData, string $alertType, int $severity, array $additionalData): void
    {
        $notification = new SecurityBreachAlert(
            $logData,
            $alertType,
            $severity,
            $additionalData
        );
        
        // Enviar a administradores de seguridad
        if (!empty($this->securityAdmins)) {
            Notification::send($this->securityAdmins, $notification);
        }
        
        Log::info('SecurityNotificationService.alert_sent', [
            'alert_type' => $alertType,
            'severity' => $severity,
            'tenant_id' => $logData['tenant_id'] ?? null,
            'recipients_count' => count($this->securityAdmins),
        ]);
    }
    
    /**
     * Registrar que se envió una notificación
     */
    protected function recordNotificationSent(array $logData, string $alertType, int $severity): void
    {
        $cacheKey = $this->getNotificationCacheKey($logData, $alertType);
        Cache::put($cacheKey, Carbon::now()->toISOString(), 3600); // 1 hora de cache
    }
    
    /**
     * Obtener clave de cache para notificaciones
     */
    protected function getNotificationCacheKey(array $logData, string $alertType): string
    {
        $tenant = $logData['tenant_id'] ?? 'unknown';
        $ip = $logData['request_ip'] ?? 'unknown';
        $user = $logData['user_email'] ?? 'unknown';
        
        return "security_notification:{$tenant}:{$alertType}:{$ip}:{$user}";
    }
    
    /**
     * Detectar patrones sospechosos en la solicitud
     */
    protected function detectSuspiciousPatterns(string $path, string $userAgent): bool
    {
        $path = strtolower($path);
        $userAgent = strtolower($userAgent);
        
        foreach ($this->thresholds['suspicious_patterns'] as $type => $patterns) {
            foreach ($patterns as $pattern) {
                if (str_contains($path, $pattern) || str_contains($userAgent, $pattern)) {
                    return true;
                }
            }
        }
        
        return false;
    }
    
    /**
     * Detectar múltiples intentos fallidos
     */
    protected function detectMultipleFailedAttempts(array $logData): bool
    {
        $attempts = $this->getRecentFailedAttempts($logData);
        return $attempts >= $this->thresholds['failed_attempts_per_minute'];
    }
    
    /**
     * Detectar posible ataque de fuerza bruta
     */
    protected function detectBruteForce(string $ip): bool
    {
        $cacheKey = "brute_force_attempts:{$ip}";
        $attempts = Cache::get($cacheKey, 0);
        
        return $attempts >= $this->thresholds['rate_limit_threshold'];
    }
    
    /**
     * Detectar patrón de acceso inusual
     */
    protected function detectUnusualAccessPattern(array $logData): bool
    {
        // Implementar lógica para detectar patrones inusuales
        // Por ejemplo: acceso desde múltiples IPs en poco tiempo
        $userId = $logData['user_id'] ?? null;
        
        if (!$userId) {
            return false;
        }
        
        $recentIps = $this->getRecentIpsForUser($userId);
        return count($recentIps) >= $this->thresholds['different_ips_per_hour'];
    }
    
    /**
     * Obtener intentos fallidos recientes
     */
    protected function getRecentFailedAttempts(array $logData): int
    {
        $key = $logData['user_email'] ?? $logData['request_ip'] ?? 'unknown';
        $tenantId = $logData['tenant_id'] ?? 'unknown';
        
        return TenantAccessLog::forTenant($tenantId)
            ->failed()
            ->where(function($query) use ($key) {
                $query->where('user_email', $key)
                      ->orWhere('request_ip', $key);
            })
            ->where('occurred_at', '>=', Carbon::now()->subMinutes(15))
            ->count();
    }
    
    /**
     * Obtener IPs recientes para un usuario
     */
    protected function getRecentIpsForUser(int $userId): array
    {
        return TenantAccessLog::where('user_id', $userId)
            ->where('occurred_at', '>=', Carbon::now()->subHour())
            ->distinct()
            ->pluck('request_ip')
            ->toArray();
    }
    
    /**
     * Verificar si es una IP maliciosa conocida
     */
    protected function isKnownMaliciousIp(string $ip): bool
    {
        // Implementar verificación contra listas de IPs maliciosas
        $maliciousIps = config('security.malicious_ips', []);
        return in_array($ip, $maliciousIps);
    }
    
    /**
     * Verificar si es un User Agent sospechoso
     */
    protected function isSuspiciousUserAgent(string $userAgent): bool
    {
        $suspiciousAgents = ['sqlmap', 'nikto', 'burp', 'nessus', 'openvas', 'nmap'];
        $userAgent = strtolower($userAgent);
        
        foreach ($suspiciousAgents as $agent) {
            if (str_contains($userAgent, $agent)) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Identificar tipo de actividad sospechosa
     */
    protected function identifySuspiciousType(array $logData): string
    {
        $path = strtolower($logData['request_path'] ?? '');
        
        if (str_contains($path, 'select') || str_contains($path, 'union')) {
            return 'SQL Injection Attempt';
        }
        
        if (str_contains($path, '../') || str_contains($path, '/etc/')) {
            return 'Path Traversal Attempt';
        }
        
        if (str_contains($path, '<script') || str_contains($path, 'javascript:')) {
            return 'XSS Attempt';
        }
        
        return 'Unknown Suspicious Activity';
    }
    
    /**
     * Identificar patrón sospechoso específico
     */
    protected function identifySuspiciousPattern(array $logData): string
    {
        $path = $logData['request_path'] ?? '';
        $userAgent = $logData['user_agent'] ?? '';
        
        foreach ($this->thresholds['suspicious_patterns'] as $type => $patterns) {
            foreach ($patterns as $pattern) {
                if (str_contains(strtolower($path), $pattern)) {
                    return "Path contains: {$pattern}";
                }
                if (str_contains(strtolower($userAgent), $pattern)) {
                    return "User-Agent contains: {$pattern}";
                }
            }
        }
        
        return 'Pattern analysis inconclusive';
    }
    
    /**
     * Obtener duración del ataque
     */
    protected function getAttackDuration(array $logData): string
    {
        // Implementar lógica para calcular duración del ataque
        return '15 minutos';
    }
    
    /**
     * Obtener total de intentos de ataque
     */
    protected function getTotalAttackAttempts(array $logData): int
    {
        return $this->getRecentFailedAttempts($logData);
    }
    
    /**
     * Cargar lista de administradores de seguridad
     */
    protected function loadSecurityAdmins(): void
    {
        // Cargar administradores desde configuración o base de datos
        $adminEmails = config('security.admin_emails', []);
        
        if (empty($adminEmails)) {
            // Fallback: usar administradores del sistema
            $this->securityAdmins = User::whereHas('roles', function($query) {
                $query->whereIn('name', ['super-admin', 'security-admin']);
            })->get();
        } else {
            $this->securityAdmins = collect($adminEmails)->map(function($email) {
                return new \Illuminate\Notifications\AnonymousNotifiable();
            })->toArray();
        }
    }
}
     */
    public function __construct()
    {
        //
    }
}
