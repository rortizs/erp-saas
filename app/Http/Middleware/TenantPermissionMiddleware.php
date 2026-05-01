<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;
use Carbon\Carbon;
use Illuminate\Support\Str;

class TenantPermissionMiddleware
{
    /**
     * Lista de super administradores que pueden acceder a todo
     */
    protected array $superAdminRoles = ['super-admin', 'system-admin'];
    
    /**
     * Tiempo de cache para permisos (en minutos)
     */
    protected int $cacheTime = 30;
    
    /**
     * Prefijo para logs de auditoría
     */
    protected string $logPrefix = 'tenant_permission';
    
    /**
     * Variables para tracking de contexto
     */
    protected ?string $currentPermissions = null;
    protected ?string $currentRoles = null;
    protected ?float $requestStartTime = null;

    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string|null $permissions Permisos separados por | (OR) o & (AND)
     * @param  string|null $roles Roles separados por | (OR) o & (AND)
     * @param  string|null $options Opciones adicionales (bypass_cache, log_access, etc.)
     */
    public function handle(Request $request, Closure $next, ?string $permissions = null, ?string $roles = null, ?string $options = null): Response
    {
        $startTime = microtime(true);
        $this->requestStartTime = $startTime;
        $this->currentPermissions = $permissions;
        $this->currentRoles = $roles;
        
        try {
            // Validar contexto de tenant
            if (!$this->validateTenantContext()) {
                return $this->unauthorizedResponse('Invalid tenant context', 400);
            }
            
            // Obtener usuario autenticado
            $user = $this->getAuthenticatedUser();
            if (!$user) {
                return $this->unauthorizedResponse('Unauthenticated', 401);
            }
            
            // Verificar si el usuario está activo
            if (!$this->isUserActive($user)) {
                $this->logAccessAttempt($user, $request, 'inactive_user', false);
                return $this->unauthorizedResponse('User account is inactive', 403);
            }
            
            // Rate limiting por usuario
            if ($this->isRateLimited($user, $request)) {
                $this->logAccessAttempt($user, $request, 'rate_limited', false);
                return $this->unauthorizedResponse('Too many requests', 429);
            }
            
            // Parsear opciones
            $parsedOptions = $this->parseOptions($options);
            
            // Verificar si es super admin (bypass todas las verificaciones)
            if ($this->isSuperAdmin($user)) {
                $this->logAccessAttempt($user, $request, 'super_admin_access', true, $parsedOptions);
                return $next($request);
            }
            
            // Verificar roles si se especifican
            if ($roles && !$this->hasRequiredRoles($user, $roles, $parsedOptions)) {
                $this->logAccessAttempt($user, $request, 'insufficient_roles', false);
                return $this->unauthorizedResponse(
                    'Insufficient role privileges',
                    403,
                    $this->buildRoleErrorDetails($user, $roles)
                );
            }
            
            // Verificar permisos si se especifican
            if ($permissions && !$this->hasRequiredPermissions($user, $permissions, $parsedOptions)) {
                $this->logAccessAttempt($user, $request, 'insufficient_permissions', false);
                return $this->unauthorizedResponse(
                    'Insufficient permissions',
                    403,
                    $this->buildPermissionErrorDetails($user, $permissions)
                );
            }
            
            // Verificar permisos específicos por módulo/recurso
            if (!$this->validateResourceAccess($user, $request)) {
                $this->logAccessAttempt($user, $request, 'resource_access_denied', false);
                return $this->unauthorizedResponse('Resource access denied', 403);
            }
            
            // Log acceso exitoso
            $this->logAccessAttempt($user, $request, 'access_granted', true, $parsedOptions);
            
            // Agregar headers de información del usuario
            $response = $next($request);
            $this->addUserInfoHeaders($response, $user);
            
            // Log tiempo de procesamiento
            $processingTime = round((microtime(true) - $startTime) * 1000, 2);
            $this->logPerformanceMetrics($user, $request, $processingTime);
            
            return $response;
            
        } catch (\Exception $e) {
            // Log error inesperado
            Log::error("{$this->logPrefix}.middleware_error", [
                'tenant_id' => tenant('id'),
                'user_id' => auth('tenant_sanctum')->id(),
                'request_path' => $request->path(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            
            return $this->unauthorizedResponse('Internal security error', 500);
        }
    }
    
    /**
     * Validar contexto de tenant
     */
    protected function validateTenantContext(): bool
    {
        $tenantId = tenant('id');
        
        if (!$tenantId) {
            return false;
        }
        
        // Verificar que el tenant existe y está activo
        $tenant = \App\Models\Tenant::find($tenantId);
        
        return $tenant !== null;
    }
    
    /**
     * Obtener usuario autenticado con cache
     */
    protected function getAuthenticatedUser()
    {
        return auth('tenant_sanctum')->user();
    }
    
    /**
     * Verificar si el usuario está activo
     */
    protected function isUserActive($user): bool
    {
        if (!$user) {
            return false;
        }
        
        return $user->is_active === true && 
               ($user->deleted_at === null);
    }
    
    /**
     * Verificar rate limiting por usuario
     */
    protected function isRateLimited($user, Request $request): bool
    {
        $key = "tenant_permission:{$user->id}:" . tenant('id');
        
        // Límite más alto para admins
        $maxAttempts = $this->isSuperAdmin($user) ? 1000 : 200;
        $decayMinutes = 1;
        
        return RateLimiter::tooManyAttempts($key, $maxAttempts);
    }
    
    /**
     * Parsear opciones del middleware
     */
    protected function parseOptions(?string $options): array
    {
        if (!$options) {
            return [];
        }
        
        $parsedOptions = [];
        $optionParts = explode(',', $options);
        
        foreach ($optionParts as $option) {
            $option = trim($option);
            if (str_contains($option, '=')) {
                [$key, $value] = explode('=', $option, 2);
                $parsedOptions[trim($key)] = trim($value);
            } else {
                $parsedOptions[$option] = true;
            }
        }
        
        return $parsedOptions;
    }
    
    /**
     * Verificar si es super administrador
     */
    protected function isSuperAdmin($user): bool
    {
        $cacheKey = "user_super_admin:{$user->id}:" . tenant('id');
        
        return Cache::remember($cacheKey, $this->cacheTime, function () use ($user) {
            return $user->hasAnyRole($this->superAdminRoles);
        });
    }
    
    /**
     * Verificar roles requeridos
     */
    protected function hasRequiredRoles($user, string $roles, array $options): bool
    {
        if (empty($roles)) {
            return true;
        }
        
        $cacheKey = "user_roles:{$user->id}:" . md5($roles) . ':' . tenant('id');
        
        $bypassCache = $options['bypass_cache'] ?? false;
        
        if ($bypassCache) {
            return $this->evaluateRoles($user, $roles);
        }
        
        return Cache::remember($cacheKey, $this->cacheTime, function () use ($user, $roles) {
            return $this->evaluateRoles($user, $roles);
        });
    }
    
    /**
     * Evaluar lógica de roles (AND/OR)
     */
    protected function evaluateRoles($user, string $roles): bool
    {
        // Soporte para operadores AND (&) y OR (|)
        if (str_contains($roles, '&')) {
            // Lógica AND: el usuario debe tener TODOS los roles
            $requiredRoles = array_map('trim', explode('&', $roles));
            return $user->hasAllRoles($requiredRoles);
        } elseif (str_contains($roles, '|')) {
            // Lógica OR: el usuario debe tener AL MENOS UNO de los roles
            $requiredRoles = array_map('trim', explode('|', $roles));
            return $user->hasAnyRole($requiredRoles);
        } else {
            // Un solo rol
            return $user->hasRole(trim($roles));
        }
    }
    
    /**
     * Verificar permisos requeridos
     */
    protected function hasRequiredPermissions($user, string $permissions, array $options): bool
    {
        if (empty($permissions)) {
            return true;
        }
        
        $cacheKey = "user_permissions:{$user->id}:" . md5($permissions) . ':' . tenant('id');
        
        $bypassCache = $options['bypass_cache'] ?? false;
        
        if ($bypassCache) {
            return $this->evaluatePermissions($user, $permissions);
        }
        
        return Cache::remember($cacheKey, $this->cacheTime, function () use ($user, $permissions) {
            return $this->evaluatePermissions($user, $permissions);
        });
    }
    
    /**
     * Evaluar lógica de permisos (AND/OR)
     */
    protected function evaluatePermissions($user, string $permissions): bool
    {
        if (str_contains($permissions, '&')) {
            // Lógica AND: el usuario debe tener TODOS los permisos
            $requiredPermissions = array_map('trim', explode('&', $permissions));
            foreach ($requiredPermissions as $permission) {
                if (!$user->hasPermissionTo($permission)) {
                    return false;
                }
            }
            return true;
        } elseif (str_contains($permissions, '|')) {
            // Lógica OR: el usuario debe tener AL MENOS UNO de los permisos
            $requiredPermissions = array_map('trim', explode('|', $permissions));
            foreach ($requiredPermissions as $permission) {
                if ($user->hasPermissionTo($permission)) {
                    return true;
                }
            }
            return false;
        } else {
            // Un solo permiso
            return $user->hasPermissionTo(trim($permissions));
        }
    }
    
    /**
     * Validar acceso a recursos específicos
     */
    protected function validateResourceAccess($user, Request $request): bool
    {
        $route = $request->route();
        if (!$route) {
            return true;
        }
        
        $routeName = $route->getName();
        $routeParameters = $route->parameters();
        
        // Validaciones específicas por tipo de recurso
        if (isset($routeParameters['branch_id'])) {
            return $this->validateBranchAccess($user, $routeParameters['branch_id']);
        }
        
        if (isset($routeParameters['user_id'])) {
            return $this->validateUserAccess($user, $routeParameters['user_id']);
        }
        
        return true;
    }
    
    /**
     * Validar acceso a sucursal específica
     */
    protected function validateBranchAccess($user, $branchId): bool
    {
        // Si el usuario no tiene restricción de sucursal, puede acceder a todas
        if (!$user->branch_id) {
            return $user->hasPermissionTo('access-all-branches');
        }
        
        // Solo puede acceder a su propia sucursal
        return $user->branch_id == $branchId;
    }
    
    /**
     * Validar acceso a usuario específico
     */
    protected function validateUserAccess($user, $userId): bool
    {
        // Puede acceder a su propio perfil
        if ($user->id == $userId) {
            return true;
        }
        
        // Debe tener permiso para gestionar otros usuarios
        return $user->hasPermissionTo('manage-users');
    }
    
    /**
     * Log intentos de acceso con detalles completos
     */
    protected function logAccessAttempt($user, Request $request, string $result, bool $success, array $options = []): void
    {
        if ($options['no_log'] ?? false) {
            return;
        }
        
        $logData = [
            'tenant_id' => tenant('id'),
            'user_id' => $user->id,
            'user_email' => $user->email,
            'user_roles' => $user->getRoleNames(),
            'request_method' => $request->method(),
            'request_path' => $request->path(),
            'request_url' => $request->fullUrl(),
            'request_ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'route_name' => $request->route()?->getName(),
            'result' => $result,
            'success' => $success,
            'reason' => $this->getFailureReason(['result' => $result, 'success' => $success]),
            'timestamp' => Carbon::now()->toISOString(),
        ];
        
        if ($success) {
            Log::info("{$this->logPrefix}.access_granted", $logData);
        } else {
            Log::warning("{$this->logPrefix}.access_denied", $logData);
            
            // Procesar notificaciones de seguridad para accesos fallidos
            $this->processSecurityNotifications($logData);
        }
        
        // Guardar en tabla de auditoría si es necesario
        if ($options['audit_log'] ?? true) {
            $this->saveAuditLog($logData);
        }
    }
    
    /**
     * Log métricas de rendimiento
     */
    protected function logPerformanceMetrics($user, Request $request, float $processingTime): void
    {
        if ($processingTime > 100) { // Log solo si toma más de 100ms
            Log::info("{$this->logPrefix}.performance", [
                'tenant_id' => tenant('id'),
                'user_id' => $user->id,
                'request_path' => $request->path(),
                'processing_time_ms' => $processingTime,
                'timestamp' => Carbon::now()->toISOString(),
            ]);
        }
    }
    
    /**
     * Guardar log de auditoría en base de datos
     */
    protected function saveAuditLog(array $logData): void
    {
        try {
            \App\Models\TenantAccessLog::create([
                'tenant_id' => $logData['tenant_id'],
                'user_id' => $logData['user_id'],
                'user_email' => $logData['user_email'],
                'user_roles' => $logData['user_roles']->toArray(),
                'request_method' => $logData['request_method'],
                'request_path' => $logData['request_path'],
                'request_url' => request()->fullUrl(),
                'request_ip' => $logData['request_ip'],
                'user_agent' => $logData['user_agent'],
                'route_name' => $logData['route_name'],
                'route_parameters' => request()->route()?->parameters() ?? [],
                'result' => $logData['result'],
                'success' => $logData['success'],
                'reason' => $this->getFailureReason($logData),
                'required_permissions' => $this->extractRequiredPermissions(),
                'required_roles' => $this->extractRequiredRoles(),
                'user_permissions' => $this->getUserPermissionsList($logData['user_id']),
                'processing_time_ms' => $this->getCurrentProcessingTime(),
                'session_id' => request()->session()?->getId(),
                'tenant_database' => tenant()?->database,
                'additional_data' => $this->buildAdditionalData($logData),
                'occurred_at' => Carbon::now(),
            ]);
        } catch (\Exception $e) {
            Log::error("{$this->logPrefix}.audit_log_failed", [
                'error' => $e->getMessage(),
                'log_data' => $logData,
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }
    
    /**
     * Agregar headers informativos
     */
    protected function addUserInfoHeaders(Response $response, $user): void
    {
        $response->headers->set('X-Tenant-ID', tenant('id'));
        $response->headers->set('X-User-ID', $user->id);
        $response->headers->set('X-User-Roles', implode(',', $user->getRoleNames()->toArray()));
        $response->headers->set('X-Request-Timestamp', Carbon::now()->toISOString());
    }
    
    /**
     * Construir detalles del error de roles
     */
    protected function buildRoleErrorDetails($user, string $requiredRoles): array
    {
        return [
            'required_roles' => $requiredRoles,
            'user_roles' => $user->getRoleNames(),
            'operator' => str_contains($requiredRoles, '&') ? 'AND' : (str_contains($requiredRoles, '|') ? 'OR' : 'SINGLE'),
        ];
    }
    
    /**
     * Construir detalles del error de permisos
     */
    protected function buildPermissionErrorDetails($user, string $requiredPermissions): array
    {
        return [
            'required_permissions' => $requiredPermissions,
            'user_permissions' => $user->getAllPermissions()->pluck('name'),
            'operator' => str_contains($requiredPermissions, '&') ? 'AND' : (str_contains($requiredPermissions, '|') ? 'OR' : 'SINGLE'),
        ];
    }
    
    /**
     * Generar respuesta de no autorizado
     */
    protected function unauthorizedResponse(string $message, int $code, array $details = []): Response
    {
        $responseData = [
            'message' => $message,
            'code' => $code,
            'tenant_id' => tenant('id'),
            'timestamp' => Carbon::now()->toISOString(),
        ];
        
        if (!empty($details)) {
            $responseData['details'] = $details;
        }
        
        return response()->json($responseData, $code);
    }
    
    /**
     * Métodos helper para auditoría
     */
    protected function getFailureReason(array $logData): ?string
    {
        if ($logData['success']) {
            return null;
        }
        
        return match ($logData['result']) {
            'insufficient_permissions' => 'insufficient_permissions',
            'insufficient_roles' => 'insufficient_roles', 
            'inactive_user' => 'user_inactive',
            'rate_limited' => 'rate_limit_exceeded',
            'resource_access_denied' => 'resource_access_denied',
            default => $logData['result']
        };
    }
    
    protected function extractRequiredPermissions(): ?array
    {
        return $this->currentPermissions ? explode('&', str_replace('|', '&', $this->currentPermissions)) : null;
    }
    
    protected function extractRequiredRoles(): ?array
    {
        return $this->currentRoles ? explode('&', str_replace('|', '&', $this->currentRoles)) : null;
    }
    
    protected function getUserPermissionsList($userId): ?array
    {
        if (!$userId) {
            return null;
        }
        
        try {
            $user = \App\Models\Tenant\User::find($userId);
            return $user ? $user->getAllPermissions()->pluck('name')->toArray() : null;
        } catch (\Exception $e) {
            return null;
        }
    }
    
    protected function getCurrentProcessingTime(): ?float
    {
        if (!$this->requestStartTime) {
            return null;
        }
        
        return round((microtime(true) - $this->requestStartTime) * 1000, 2);
    }
    
    protected function buildAdditionalData(array $logData): array
    {
        return [
            'middleware_version' => '1.0.0',
            'laravel_version' => app()->version(),
            'php_version' => PHP_VERSION,
            'memory_usage' => memory_get_usage(true),
            'peak_memory' => memory_get_peak_usage(true),
            'request_size' => strlen(request()->getContent()),
            'referrer' => request()->header('Referer'),
            'accept_language' => request()->header('Accept-Language'),
            'timezone' => config('app.timezone'),
        ];
    }
    
    /**
     * Procesar notificaciones de seguridad
     */
    protected function processSecurityNotifications(array $logData): void
    {
        try {
            // Solo procesar si las notificaciones están habilitadas
            if (!config('security.notifications.enabled', true)) {
                return;
            }
            
            // Usar el servicio de notificaciones de seguridad
            $securityService = app(\App\Services\SecurityNotificationService::class);
            $securityService->analyzeAndNotify($logData);
            
        } catch (\Exception $e) {
            Log::error("{$this->logPrefix}.security_notification_failed", [
                'error' => $e->getMessage(),
                'log_data' => $logData,
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }
}
