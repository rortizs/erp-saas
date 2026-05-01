<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Models\Tenant;

class TenantHasModule
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string  $module
     */
    public function handle(Request $request, Closure $next, string $module): Response
    {
        // Get current tenant from Filament context
        $tenant = Filament::getTenant();
        
        // If no tenant context, check if we're in a tenant route
        if (!$tenant && tenancy()->initialized) {
            $tenant = tenancy()->tenant;
        }
        
        if (!$tenant) {
            // Not in tenant context, allow access
            return $next($request);
        }
        
        // Check if tenant has access to the module
        if (!$tenant->hasAccessToModule($module)) {
            // Redirect to upgrade page or show access denied
            return redirect()->route('tenant.upgrade', [
                'tenant' => $tenant->id,
                'module' => $module
            ])->with('error', "You need to subscribe to the {$module} module to access this feature.");
        }
        
        return $next($request);
    }
}
