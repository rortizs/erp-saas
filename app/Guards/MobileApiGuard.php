<?php

namespace App\Guards;

use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Http\Request;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;
use Illuminate\Support\Facades\Cache;

class MobileApiGuard implements Guard
{
    protected $request;
    protected $provider;
    protected $user;
    protected $token;

    public function __construct(UserProvider $provider, Request $request)
    {
        $this->request = $request;
        $this->provider = $provider;
    }

    public function check()
    {
        return !is_null($this->user());
    }

    public function guest()
    {
        return !$this->check();
    }

    public function user()
    {
        if (!is_null($this->user)) {
            return $this->user;
        }

        $token = $this->getTokenFromRequest();
        
        if (!$token) {
            return null;
        }

        // Cache del token para evitar consultas múltiples
        $cacheKey = "mobile_token_{$token}";
        $tokenData = Cache::remember($cacheKey, 300, function () use ($token) {
            return PersonalAccessToken::findToken($token);
        });

        if (!$tokenData) {
            return null;
        }

        // Verificar que el token sea válido para la API móvil
        if (!$tokenData->can('mobile-access')) {
            \Log::warning('Invalid mobile token attempted', [
                'token_id' => $tokenData->id,
                'user_id' => $tokenData->tokenable_id,
                'abilities' => $tokenData->abilities,
                'ip' => $this->request->ip(),
                'user_agent' => $this->request->userAgent(),
            ]);
            return null;
        }

        $this->token = $tokenData;
        $this->user = $tokenData->tokenable;

        // Actualizar última actividad
        if ($this->user) {
            $this->updateLastActivity();
        }

        return $this->user;
    }

    public function id()
    {
        if ($user = $this->user()) {
            return $user->id;
        }
    }

    public function validate(array $credentials = [])
    {
        // Validar credenciales para login móvil
        if (empty($credentials['email']) || empty($credentials['password'])) {
            return false;
        }

        $user = $this->provider->retrieveByCredentials($credentials);
        
        if ($user && $this->provider->validateCredentials($user, $credentials)) {
            // Verificar que el usuario esté activo
            if ($user->status !== 'active' || $user->employment_status !== 'active') {
                \Log::warning('Inactive user attempted mobile login', [
                    'user_id' => $user->id,
                    'user_email' => $user->email,
                    'status' => $user->status,
                    'employment_status' => $user->employment_status,
                ]);
                return false;
            }

            // Verificar permisos móviles
            if (!$user->can('mobile.access')) {
                \Log::warning('User without mobile permissions attempted login', [
                    'user_id' => $user->id,
                    'user_email' => $user->email,
                ]);
                return false;
            }

            return true;
        }

        return false;
    }

    public function hasUser()
    {
        return !is_null($this->user);
    }

    public function setUser($user)
    {
        $this->user = $user;
        return $this;
    }

    public function getTokenFromRequest()
    {
        $header = $this->request->header('Authorization');
        
        if (!$header) {
            return null;
        }

        if (strpos($header, 'Bearer ') !== 0) {
            return null;
        }

        return substr($header, 7);
    }

    public function getCurrentToken()
    {
        return $this->token;
    }

    protected function updateLastActivity()
    {
        if (!$this->user) {
            return;
        }

        // Actualizar cada 5 minutos para no saturar la DB
        $cacheKey = "user_activity_{$this->user->id}";
        $lastUpdate = Cache::get($cacheKey);

        if (!$lastUpdate || $lastUpdate < now()->subMinutes(5)) {
            $this->user->update([
                'last_activity_at' => now(),
                'last_login_ip' => $this->request->ip(),
            ]);

            Cache::put($cacheKey, now(), 600); // Cache por 10 minutos
        }
    }

    public function createMobileToken(User $user, array $abilities = ['mobile-access'])
    {
        // Revocar tokens móviles anteriores si es necesario
        $this->revokePreviousMobileTokens($user);

        $token = $user->createToken('mobile-app', $abilities);
        
        \Log::info('Mobile token created', [
            'user_id' => $user->id,
            'user_email' => $user->email,
            'token_id' => $token->accessToken->id,
            'abilities' => $abilities,
        ]);

        return $token;
    }

    public function revokeMobileToken()
    {
        if ($this->token) {
            $this->token->delete();
            
            \Log::info('Mobile token revoked', [
                'user_id' => $this->user?->id,
                'token_id' => $this->token->id,
            ]);

            // Limpiar cache
            Cache::forget("mobile_token_{$this->token->token}");
            
            $this->token = null;
            $this->user = null;
        }
    }

    protected function revokePreviousMobileTokens(User $user, int $keepLast = 5)
    {
        // Mantener solo los últimos N tokens móviles
        $mobileTokens = $user->tokens()
            ->where('name', 'mobile-app')
            ->latest()
            ->get();

        if ($mobileTokens->count() > $keepLast) {
            $tokensToRevoke = $mobileTokens->skip($keepLast);
            
            foreach ($tokensToRevoke as $token) {
                Cache::forget("mobile_token_{$token->token}");
                $token->delete();
            }
        }
    }
}