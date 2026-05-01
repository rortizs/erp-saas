<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

class MobileAuthController extends Controller
{
    /**
     * Login móvil
     */
    public function login(Request $request): JsonResponse
    {
        // Rate limiting
        $key = 'mobile-login.' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            return response()->json([
                'success' => false,
                'message' => 'Demasiados intentos de login. Intenta de nuevo en ' . $seconds . ' segundos.',
            ], 429);
        }

        try {
            $validated = $request->validate([
                'email' => 'required|email',
                'password' => 'required|string|min:6',
                'device_name' => 'required|string|max:255',
                'device_id' => 'nullable|string|max:255',
                'fcm_token' => 'nullable|string', // Para notificaciones push
            ]);

            $user = User::where('email', $validated['email'])->first();

            if (!$user || !Hash::check($validated['password'], $user->password)) {
                RateLimiter::hit($key, 300); // Bloquear por 5 minutos
                
                Log::warning('Mobile login failed', [
                    'email' => $validated['email'],
                    'ip' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'tenant_id' => tenant('id'),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Credenciales incorrectas',
                ], 401);
            }

            // Verificar si el usuario está activo
            if (!($user->is_active ?? true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Usuario inactivo',
                ], 403);
            }

            // Verificar permisos móviles
            if (!$user->can('mobile-access')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Sin permisos para acceso móvil',
                ], 403);
            }

            // Limpiar tokens antiguos del mismo dispositivo
            if (isset($validated['device_id'])) {
                PersonalAccessToken::where('tokenable_id', $user->id)
                    ->where('name', 'LIKE', '%' . $validated['device_id'] . '%')
                    ->delete();
            }

            // Crear nuevo token
            $tokenName = $validated['device_name'] . '-' . ($validated['device_id'] ?? uniqid());
            $token = $user->createToken($tokenName, ['mobile'])->plainTextToken;

            // Actualizar información del dispositivo
            $user->update([
                'last_login_at' => now(),
                'last_login_ip' => $request->ip(),
                'fcm_token' => $validated['fcm_token'] ?? null,
                'mobile_device_id' => $validated['device_id'] ?? null,
            ]);

            RateLimiter::clear($key);

            Log::info('Mobile login successful', [
                'user_id' => $user->id,
                'email' => $user->email,
                'device_name' => $validated['device_name'],
                'ip' => $request->ip(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Login exitoso',
                'data' => [
                    'token' => $token,
                    'token_type' => 'Bearer',
                    'expires_in' => config('sanctum.expiration', null),
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'roles' => $user->roles->pluck('name'),
                        'permissions' => $user->getAllPermissions()->pluck('name'),
                        'avatar' => $user->avatar ?? null,
                    ],
                    'tenant' => [
                        'id' => tenant('id'),
                        'name' => tenant('name'),
                    ],
                ],
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Mobile login error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'ip' => $request->ip(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error interno del servidor',
            ], 500);
        }
    }

    /**
     * Logout móvil
     */
    public function logout(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            // Eliminar token actual
            $request->user()->currentAccessToken()->delete();

            Log::info('Mobile logout', [
                'user_id' => $user->id,
                'email' => $user->email,
                'ip' => $request->ip(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Logout exitoso',
            ]);

        } catch (\Exception $e) {
            Log::error('Mobile logout error', [
                'error' => $e->getMessage(),
                'user_id' => $request->user()?->id,
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al cerrar sesión',
            ], 500);
        }
    }

    /**
     * Revocar todos los tokens del usuario
     */
    public function logoutAll(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            // Eliminar todos los tokens del usuario
            $user->tokens()->delete();

            Log::info('Mobile logout all devices', [
                'user_id' => $user->id,
                'email' => $user->email,
                'ip' => $request->ip(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Sesión cerrada en todos los dispositivos',
            ]);

        } catch (\Exception $e) {
            Log::error('Mobile logout all error', [
                'error' => $e->getMessage(),
                'user_id' => $request->user()?->id,
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al cerrar sesiones',
            ], 500);
        }
    }

    /**
     * Refrescar token
     */
    public function refresh(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $currentToken = $request->user()->currentAccessToken();
            
            $validated = $request->validate([
                'device_name' => 'nullable|string|max:255',
            ]);

            // Crear nuevo token
            $deviceName = $validated['device_name'] ?? $currentToken->name;
            $newToken = $user->createToken($deviceName, ['mobile'])->plainTextToken;
            
            // Eliminar token anterior
            $currentToken->delete();

            Log::info('Mobile token refreshed', [
                'user_id' => $user->id,
                'email' => $user->email,
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Token refrescado exitosamente',
                'data' => [
                    'token' => $newToken,
                    'token_type' => 'Bearer',
                    'expires_in' => config('sanctum.expiration', null),
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Mobile token refresh error', [
                'error' => $e->getMessage(),
                'user_id' => $request->user()?->id,
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al refrescar token',
            ], 500);
        }
    }

    /**
     * Obtener información del usuario autenticado
     */
    public function me(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            return response()->json([
                'success' => true,
                'message' => 'Usuario obtenido exitosamente',
                'data' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_active' => $user->is_active ?? true,
                    'roles' => $user->roles->map(fn($r) => [
                        'id' => $r->id,
                        'name' => $r->name,
                        'description' => $r->description,
                    ]),
                    'permissions' => $user->getAllPermissions()->map(fn($p) => [
                        'id' => $p->id,
                        'name' => $p->name,
                        'description' => $p->description,
                    ])->unique('id')->values(),
                    'mobile_permissions' => $user->getAllPermissions()
                        ->filter(fn($p) => str_starts_with($p->name, 'mobile-'))
                        ->pluck('name'),
                    'avatar' => $user->avatar ?? null,
                    'last_login_at' => $user->last_login_at?->toISOString(),
                    'created_at' => $user->created_at?->toISOString(),
                    'tenant' => [
                        'id' => tenant('id'),
                        'name' => tenant('name'),
                    ],
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Mobile me error', [
                'error' => $e->getMessage(),
                'user_id' => $request->user()?->id,
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al obtener información del usuario',
            ], 500);
        }
    }

    /**
     * Actualizar token FCM para notificaciones push
     */
    public function updateFcmToken(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'fcm_token' => 'required|string',
            ]);

            $user = $request->user();
            $user->update([
                'fcm_token' => $validated['fcm_token'],
            ]);

            Log::info('FCM token updated', [
                'user_id' => $user->id,
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Token FCM actualizado exitosamente',
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('FCM token update error', [
                'error' => $e->getMessage(),
                'user_id' => $request->user()?->id,
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar token FCM',
            ], 500);
        }
    }

    /**
     * Cambiar contraseña desde móvil
     */
    public function changePassword(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'current_password' => 'required|string',
                'new_password' => 'required|string|min:8|confirmed',
            ]);

            $user = $request->user();

            // Verificar contraseña actual
            if (!Hash::check($validated['current_password'], $user->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Contraseña actual incorrecta',
                ], 400);
            }

            // Actualizar contraseña
            $user->update([
                'password' => Hash::make($validated['new_password']),
                'password_changed_at' => now(),
            ]);

            // Revocar todos los tokens excepto el actual
            $currentTokenId = $request->user()->currentAccessToken()->id;
            $user->tokens()->where('id', '!=', $currentTokenId)->delete();

            Log::info('Password changed from mobile', [
                'user_id' => $user->id,
                'ip' => $request->ip(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Contraseña cambiada exitosamente',
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Mobile password change error', [
                'error' => $e->getMessage(),
                'user_id' => $request->user()?->id,
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al cambiar contraseña',
            ], 500);
        }
    }

    /**
     * Verificar conexión y estado del token
     */
    public function ping(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $token = $request->user()->currentAccessToken();

            return response()->json([
                'success' => true,
                'message' => 'Conexión exitosa',
                'data' => [
                    'user_id' => $user->id,
                    'token_name' => $token->name,
                    'server_time' => now()->toISOString(),
                    'token_created_at' => $token->created_at->toISOString(),
                    'tenant_id' => tenant('id'),
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Mobile ping error', [
                'error' => $e->getMessage(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error de conexión',
            ], 500);
        }
    }
}