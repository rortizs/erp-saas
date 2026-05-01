<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use App\Models\Tenant\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    /**
     * Mostrar formulario de login
     */
    public function showLogin()
    {
        return response()->json([
            'message' => 'Login form for tenant: ' . tenant('id'),
            'tenant_info' => [
                'id' => tenant('id'),
                'name' => tenant('data.company_name') ?? 'ERP System',
            ],
            'login_endpoint' => '/auth/login'
        ]);
    }

    /**
     * Procesar login
     */
    public function login(Request $request)
    {
        // Validación de entrada
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        // Rate limiting
        $key = Str::lower($request->input('email')).'|'.$request->ip();
        
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            
            return response()->json([
                'message' => 'Too many login attempts.',
                'retry_after' => $seconds
            ], 429);
        }

        // Buscar usuario
        $user = User::where('email', $request->email)
                    ->where('is_active', true)
                    ->first();

        // Verificar credenciales
        if (!$user || !Hash::check($request->password, $user->password)) {
            RateLimiter::hit($key, 300); // 5 minutos de bloqueo
            
            return response()->json([
                'message' => 'Invalid credentials',
                'errors' => [
                    'email' => ['The provided credentials are incorrect.']
                ]
            ], 422);
        }

        // Login exitoso
        RateLimiter::clear($key);
        
        // Actualizar último login
        $user->update(['last_login_at' => now()]);
        
        // Crear token (usando Sanctum)
        $token = $user->createToken('tenant-access-token', [
            'tenant:' . tenant('id')
        ])->plainTextToken;

        return response()->json([
            'message' => 'Login successful',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'position' => $user->position,
                'branch_id' => $user->branch_id,
                'permissions' => $user->getAllPermissions()->pluck('name'),
                'roles' => $user->getRoleNames(),
            ],
            'tenant' => [
                'id' => tenant('id'),
                'name' => tenant('data.company_name'),
            ],
            'access_token' => $token,
            'token_type' => 'Bearer',
            'expires_at' => now()->addDays(30)->toISOString(),
        ]);
    }

    /**
     * Register a new user
     */
    public function register(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
            'position' => 'nullable|string|max:255',
            'employee_code' => 'nullable|string|max:50|unique:users',
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'position' => $request->position,
            'employee_code' => $request->employee_code ?? User::generateEmployeeCode(),
            'email_verified_at' => now(), // Auto-verify in tenant context
            'is_active' => true,
        ]);

        // Assign default role (user)
        $user->assignRole('user');

        // Create token
        $token = $user->createToken('tenant-access-token', [
            'tenant:' . tenant('id')
        ])->plainTextToken;

        return response()->json([
            'message' => 'User registered successfully',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'position' => $user->position,
                'employee_code' => $user->employee_code,
                'permissions' => $user->getAllPermissions()->pluck('name'),
                'roles' => $user->getRoleNames(),
            ],
            'tenant' => [
                'id' => tenant('id'),
                'name' => tenant('data.company_name'),
            ],
            'access_token' => $token,
            'token_type' => 'Bearer',
            'expires_at' => now()->addDays(30)->toISOString(),
        ], 201);
    }

    /**
     * Logout
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Successfully logged out from tenant: ' . tenant('id')
        ]);
    }

    /**
     * Obtener usuario autenticado
     */
    public function me(Request $request)
    {
        $user = $request->user();
        
        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'position' => $user->position,
                'branch_id' => $user->branch_id,
                'employee_code' => $user->employee_code,
                'phone' => $user->phone,
                'avatar' => $user->avatar,
                'last_login_at' => $user->last_login_at,
                'permissions' => $user->getAllPermissions()->pluck('name'),
                'roles' => $user->getRoleNames(),
                'settings' => $user->settings,
            ],
            'tenant' => [
                'id' => tenant('id'),
                'name' => tenant('data.company_name'),
                'nit' => tenant('data.nit'),
            ]
        ]);
    }

    /**
     * Cambiar contraseña
     */
    public function changePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required',
            'new_password' => 'required|min:8|confirmed',
        ]);

        $user = $request->user();

        if (!Hash::check($request->current_password, $user->password)) {
            return response()->json([
                'message' => 'Current password is incorrect',
                'errors' => [
                    'current_password' => ['The current password is incorrect.']
                ]
            ], 422);
        }

        $user->update([
            'password' => Hash::make($request->new_password)
        ]);

        return response()->json([
            'message' => 'Password changed successfully'
        ]);
    }
}
