<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Auth;

class CheckModulePermission
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, string $module, string $action = 'view'): Response
    {
        if (!Auth::check()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No autorizado. Debe iniciar sesión.',
                    'error_code' => 'UNAUTHORIZED'
                ], 401);
            }
            
            return redirect()->route('login');
        }

        $user = Auth::user();
        $permission = "{$module}.{$action}";

        // Super administrador tiene acceso a todo
        if ($user->hasRole('Super Administrador')) {
            return $next($request);
        }

        // Verificar permiso específico
        if (!$user->can($permission)) {
            \Log::warning('Access denied', [
                'user_id' => $user->id,
                'user_email' => $user->email,
                'permission' => $permission,
                'route' => $request->route()?->getName(),
                'url' => $request->url(),
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tiene permisos para realizar esta acción.',
                    'error_code' => 'INSUFFICIENT_PERMISSIONS',
                    'required_permission' => $permission
                ], 403);
            }

            abort(403, 'No tiene permisos para acceder a esta sección.');
        }

        // Registrar acceso exitoso para auditoría
        \Log::info('Permission granted', [
            'user_id' => $user->id,
            'user_email' => $user->email,
            'permission' => $permission,
            'route' => $request->route()?->getName(),
            'module' => $module,
            'action' => $action,
        ]);

        return $next($request);
    }
}