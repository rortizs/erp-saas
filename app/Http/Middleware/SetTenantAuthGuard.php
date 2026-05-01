<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Auth;

class SetTenantAuthGuard
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Solo cambiar si estamos en contexto de tenant
        if (app()->bound('tenant') && tenant()) {
            // Cambiar guard por defecto para Spatie Permission
            Config::set('auth.defaults.guard', 'sanctum');
            Config::set('auth.defaults.provider', 'tenant_users');
            
            // Configurar Sanctum para usar modelo de tenant
            Config::set('sanctum.guard', ['sanctum']);
        }
        
        return $next($request);
    }
}
