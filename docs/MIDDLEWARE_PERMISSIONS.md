# Middleware de Permisos y Roles - Documentación

## Introducción

El `TenantPermissionMiddleware` es un middleware robusto y completo diseñado para manejar autenticación, autorización, roles y permisos en un sistema multi-tenant Laravel. Proporciona control granular de acceso con soporte para múltiples operadores lógicos y opciones avanzadas.

## Características Principales

### ✅ Funcionalidades Implementadas

- **Autenticación multi-tenant** con guard `tenant_sanctum`
- **Validación de contexto de tenant** activo
- **Verificación de roles** con operadores AND/OR
- **Verificación de permisos** con operadores AND/OR
- **Sistema de super administradores** con bypass automático
- **Cache inteligente** para optimizar performance
- **Rate limiting** por usuario
- **Logging completo** para auditoría y debugging
- **Headers informativos** en las respuestas
- **Validación de estado de usuario** (activo/inactivo)
- **Validación de acceso a recursos específicos**
- **Métricas de performance**

## Instalación y Configuración

### 1. Registro del Middleware

El middleware ya está registrado en `bootstrap/app.php`:

```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->alias([
        'tenant.permissions' => \App\Http\Middleware\TenantPermissionMiddleware::class,
    ]);
})
```

### 2. Configuración de Roles de Super Admin

Los roles de super admin se configuran en la propiedad `$superAdminRoles`:

```php
protected array $superAdminRoles = ['super-admin', 'system-admin'];
```

## Uso del Middleware

### Sintaxis Básica

```php
Route::middleware(['auth:tenant_sanctum', 'tenant.permissions:PERMISOS,ROLES,OPCIONES'])
```

**Parámetros:**
- `PERMISOS`: Permisos requeridos (opcional)
- `ROLES`: Roles requeridos (opcional) 
- `OPCIONES`: Opciones adicionales (opcional)

### Ejemplos de Uso

#### 1. Solo Autenticación

```php
Route::middleware(['auth:tenant_sanctum'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index']);
});
```

#### 2. Rol Específico

```php
// Solo usuarios con rol 'admin'
Route::middleware(['auth:tenant_sanctum', 'tenant.permissions:,admin'])->group(function () {
    Route::get('/admin/users', [AdminController::class, 'users']);
});
```

#### 3. Permiso Específico

```php
// Solo usuarios con permiso 'manage-inventory'
Route::middleware(['auth:tenant_sanctum', 'tenant.permissions:manage-inventory'])->group(function () {
    Route::resource('inventory', InventoryController::class);
});
```

#### 4. Múltiples Roles (OR Logic)

```php
// Usuarios con rol 'admin', 'manager' O 'supervisor'
Route::middleware(['auth:tenant_sanctum', 'tenant.permissions:,admin|manager|supervisor'])->group(function () {
    Route::get('/reports', [ReportsController::class, 'index']);
});
```

#### 5. Múltiples Permisos (AND Logic)

```php
// Usuarios que tengan AMBOS permisos
Route::middleware(['auth:tenant_sanctum', 'tenant.permissions:view-reports&generate-reports'])->group(function () {
    Route::get('/financial-reports', [ReportsController::class, 'financial']);
});
```

#### 6. Múltiples Permisos (OR Logic)

```php
// Usuarios con al menos UNO de estos permisos
Route::middleware(['auth:tenant_sanctum', 'tenant.permissions:read-sales|write-sales'])->group(function () {
    Route::get('/sales', [SalesController::class, 'index']);
});
```

#### 7. Combinación de Roles y Permisos

```php
// Requiere permiso 'manage-sales' Y ser 'admin' o 'manager'
Route::middleware(['auth:tenant_sanctum', 'tenant.permissions:manage-sales,admin|manager'])->group(function () {
    Route::delete('/sales/{sale}', [SalesController::class, 'destroy']);
});
```

#### 8. Opciones Avanzadas

```php
// Con bypass de cache y logging personalizado
Route::middleware(['auth:tenant_sanctum', 'tenant.permissions:sensitive-data,admin,bypass_cache=true,no_log=false'])->group(function () {
    Route::get('/sensitive-data', [DataController::class, 'sensitive']);
});
```

## Opciones Disponibles

### Cache
- `bypass_cache=true`: Evita el cache para esta verificación
- Por defecto, los permisos se cachean por 30 minutos

### Logging
- `no_log=true`: Desactiva el logging para esta ruta
- `audit_log=false`: Desactiva logging en base de datos

### Rate Limiting
- Super admins: 1000 requests/minuto
- Usuarios regulares: 200 requests/minuto

## Operadores Lógicos

### Para Roles
- **Separador OR (`|`)**: `admin|manager` = admin O manager
- **Separador AND (`&`)**: `admin&manager` = admin Y manager (debe tener ambos roles)
- **Single**: `admin` = solo admin

### Para Permisos
- **Separador OR (`|`)**: `read-posts|write-posts` = leer O escribir posts
- **Separador AND (`&`)**: `read-posts&write-posts` = leer Y escribir posts  
- **Single**: `read-posts` = solo leer posts

## Headers de Respuesta

El middleware agrega headers informativos a las respuestas exitosas:

```
X-Tenant-ID: empresa1
X-User-ID: 123
X-User-Roles: admin,manager
X-Request-Timestamp: 2025-01-18T10:30:00Z
```

## Códigos de Error

| Código | Descripción |
|--------|-------------|
| 400 | Contexto de tenant inválido |
| 401 | No autenticado |
| 403 | Usuario inactivo, sin permisos o sin roles |
| 429 | Demasiadas solicitudes (rate limit) |
| 500 | Error interno de seguridad |

## Respuestas de Error

### Ejemplo de error por rol insuficiente:

```json
{
    "message": "Insufficient role privileges",
    "code": 403,
    "tenant_id": "empresa1",
    "timestamp": "2025-01-18T10:30:00Z",
    "details": {
        "required_roles": "admin|manager",
        "user_roles": ["user"],
        "operator": "OR"
    }
}
```

### Ejemplo de error por permisos insuficientes:

```json
{
    "message": "Insufficient permissions",
    "code": 403,
    "tenant_id": "empresa1", 
    "timestamp": "2025-01-18T10:30:00Z",
    "details": {
        "required_permissions": "view-reports&generate-reports",
        "user_permissions": ["view-reports"],
        "operator": "AND"
    }
}
```

## Logging y Auditoría

### Logs Disponibles

El middleware registra los siguientes eventos:

- `tenant_permission.access_granted`: Acceso exitoso
- `tenant_permission.access_denied`: Acceso denegado
- `tenant_permission.performance`: Métricas de rendimiento
- `tenant_permission.middleware_error`: Errores internos
- `tenant_permission.audit_log_failed`: Errores en auditoría

### Estructura de Logs

```json
{
    "tenant_id": "empresa1",
    "user_id": 123,
    "user_email": "admin@empresa1.com",
    "user_roles": ["admin"],
    "request_method": "GET",
    "request_path": "admin/dashboard",
    "request_ip": "192.168.1.100",
    "user_agent": "Mozilla/5.0...",
    "route_name": "admin.dashboard",
    "result": "access_granted",
    "success": true,
    "timestamp": "2025-01-18T10:30:00Z"
}
```

## Validaciones Específicas por Recurso

### Validación de Sucursales

Si una ruta contiene el parámetro `{branch_id}`:

- **Usuario con sucursal asignada**: Solo puede acceder a su sucursal
- **Usuario sin sucursal**: Requiere permiso `access-all-branches`

### Validación de Usuarios

Si una ruta contiene el parámetro `{user_id}`:

- **Acceso a perfil propio**: Siempre permitido
- **Acceso a otros usuarios**: Requiere permiso `manage-users`

## Testing

### Ejecutar Pruebas

```bash
# Hacer ejecutable (solo primera vez)
chmod +x test-permissions.sh

# Ejecutar pruebas completas
./test-permissions.sh
```

### Pruebas Incluidas

1. ✅ Autenticación de usuarios
2. ✅ Rutas básicas autenticadas  
3. ✅ Roles específicos
4. ✅ Múltiples roles (OR)
5. ✅ Permisos específicos
6. ✅ Múltiples permisos (AND)
7. ✅ Roles y permisos combinados
8. ✅ Opciones del middleware
9. ✅ Restricciones de super admin
10. ✅ Manejo de no autenticados
11. ✅ Tokens inválidos

## Performance

### Optimizaciones Implementadas

- **Cache Redis/Memcached**: Permisos y roles se cachean por 30 minutos
- **Rate Limiting**: Previene abuso del sistema
- **Lazy Loading**: Solo carga datos cuando son necesarios
- **Query Optimization**: Minimiza consultas a base de datos

### Métricas

- **Tiempo de procesamiento**: Se loguea si supera los 100ms
- **Cache Hit Rate**: Monitorea efectividad del cache
- **Rate Limit**: Rastrea intentos bloqueados

## Troubleshooting

### Problemas Comunes

#### 1. Error 401 "Unauthenticated"
- ✅ Verificar que el token sea válido
- ✅ Confirmar que el guard `tenant_sanctum` esté configurado
- ✅ Revisar middleware `auth:tenant_sanctum`

#### 2. Error 403 "Insufficient permissions"
- ✅ Verificar que el usuario tenga los permisos asignados
- ✅ Confirmar sintaxis de operadores (& para AND, | para OR)
- ✅ Revisar logs para detalles específicos

#### 3. Error 400 "Invalid tenant context"
- ✅ Verificar configuración de dominios de tenant
- ✅ Confirmar que el tenant existe en la base de datos
- ✅ Revisar middleware `InitializeTenancyByDomain`

#### 4. Performance Issues
- ✅ Verificar configuración de cache (Redis recomendado)
- ✅ Revisar logs de performance para rutas lentas
- ✅ Considerar aumentar tiempo de cache si es apropiado

### Debug Mode

Para debugging detallado, revisar:

```bash
# Logs de Laravel
tail -f storage/logs/laravel.log | grep tenant_permission

# Logs de tenant específico (si configured)
tail -f storage/tenant-logs/empresa1/laravel.log
```

## Ejemplos Avanzados

### Controlador con Validación Manual

```php
class AdvancedController extends Controller
{
    public function sensitiveAction(Request $request)
    {
        $user = auth('tenant_sanctum')->user();
        
        // Verificación adicional en el controlador
        if (!$user->hasAllRoles(['admin', 'auditor'])) {
            return response()->json([
                'message' => 'Requiere roles admin Y auditor'
            ], 403);
        }
        
        // Lógica del controlador...
    }
}
```

### Middleware Personalizado Adicional

```php
// Para casos muy específicos, puedes crear middleware adicional
class BranchSpecificMiddleware
{
    public function handle($request, Closure $next, $branchId = null)
    {
        $user = auth('tenant_sanctum')->user();
        
        if ($branchId && $user->branch_id != $branchId) {
            return response()->json(['message' => 'Branch access denied'], 403);
        }
        
        return $next($request);
    }
}
```

## Consideraciones de Seguridad

### ⚠️ Importantes

1. **Nunca confíes solo en el frontend**: Siempre valida en el backend
2. **Principio de menor privilegio**: Asigna solo los permisos mínimos necesarios
3. **Audit Trail**: Mantén logs de todos los accesos importantes
4. **Rate Limiting**: Implementado pero ajusta según tus necesidades
5. **Token Security**: Los tokens Sanctum deben manejarse de forma segura

### ✅ Buenas Prácticas

- Usar HTTPS en producción
- Rotar tokens periódicamente 
- Implementar logout en todos los dispositivos
- Monitorear logs de acceso denegado
- Actualizar roles y permisos regularmente

## Conclusión

El middleware `TenantPermissionMiddleware` proporciona una solución completa y robusta para el manejo de autenticación y autorización en aplicaciones multi-tenant. Con su amplio conjunto de funcionalidades, logging detallado y opciones de configuración, es una base sólida para cualquier sistema empresarial que requiera control de acceso granular.

Para más información o soporte, consulta los logs del sistema o contacta al equipo de desarrollo.