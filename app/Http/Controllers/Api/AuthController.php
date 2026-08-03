<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends ApiController
{
    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $key = 'login:' . strtolower($validated['email']) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return $this->failure(
                'Too many login attempts. Try again in ' . RateLimiter::availableIn($key) . ' seconds.',
                429,
            );
        }

        $user = User::where('email', $validated['email'])->first();
        if (!$user || !Hash::check($validated['password'], $user->password)) {
            RateLimiter::hit($key, 60);
            return $this->failure('Invalid email or password.', 401);
        }

        if (!$user->is_active) {
            return $this->failure('Your account is inactive. Contact an administrator.', 403);
        }

        RateLimiter::clear($key);
        $user->forceFill(['last_login_at' => now()])->save();
        $user->load(['companies' => fn ($q) => $q->where('companies.is_active', true)]);

        if ($user->active_company_id && !$user->belongsToCompany((int) $user->active_company_id)) {
            $user->forceFill(['active_company_id' => null])->save();
        }

        $token = $user->createToken($validated['device_name'] ?? 'crm-web')->plainTextToken;

        return $this->success([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->serializeUser($user),
            'roles' => $user->getRoleNames()->values(),
            'permissions' => $user->getAllPermissions()->pluck('name')->values(),
            'companies' => $user->companies,
            'active_company_id' => $user->active_company_id,
        ], 'Login successful.');
    }

    public function me(Request $request)
    {
        $user = $request->user()->load('companies');

        return $this->success([
            'user' => $this->serializeUser($user),
            'roles' => $user->getRoleNames()->values(),
            'permissions' => $user->getAllPermissions()->pluck('name')->values(),
            'companies' => $user->companies,
            'active_company_id' => $user->active_company_id,
        ], 'Authenticated user retrieved.');
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();
        return $this->success(null, 'Logged out successfully.');
    }

    public function logoutAll(Request $request)
    {
        $request->user()->tokens()->delete();
        return $this->success(null, 'All sessions have been logged out.');
    }

    private function serializeUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_active' => $user->is_active,
            'active_company_id' => $user->active_company_id,
            'last_login_at' => $user->last_login_at,
        ];
    }
}
