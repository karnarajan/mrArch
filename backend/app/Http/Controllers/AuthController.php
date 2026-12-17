<?php

namespace App\Http\Controllers;

use App\Models\Organisation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:20'],
            'country' => ['required', 'in:IN,US'],
            'password' => ['required', Password::min(8)],
        ]);

        // Mobile OTP is not wired to an SMS provider yet; the number is stored for later verification.
        $user = DB::transaction(function () use ($data) {
            $org = Organisation::create([
                'name' => $data['company_name'],
                'country' => $data['country'],
                'currency' => $data['country'] === 'US' ? 'USD' : 'INR',
                'plan' => 'growth',
                'trial_ends_at' => now()->addDays(config('mrarch.trial_days')),
            ]);

            return User::create([
                'organisation_id' => $org->id,
                'name' => $data['name'],
                'email' => strtolower($data['email']),
                'phone' => $data['phone'],
                'role' => 'owner',
                'password' => $data['password'],
                'last_login_at' => now(),
            ]);
        });

        return response()->json($this->session($user), 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $key = 'login:'.strtolower($data['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 8)) {
            throw ValidationException::withMessages(['email' => 'Too many attempts. Try again in a few minutes.']);
        }
        $user = User::where('email', strtolower($data['email']))->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, 300);
            throw ValidationException::withMessages(['email' => 'Email or password is wrong.']);
        }
        if (! $user->is_active) {
            throw ValidationException::withMessages(['email' => 'This account has been disabled by your company admin.']);
        }
        RateLimiter::clear($key);
        $user->forceFill(['last_login_at' => now()])->save();

        return response()->json($this->session($user));
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['ok' => true]);
    }

    public function me(Request $request)
    {
        return response()->json($this->profile($request->user()));
    }

    public function changePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password:sanctum'],
            'password' => ['required', Password::min(8)],
        ]);
        $request->user()->update(['password' => $data['password']]);

        return response()->json(['ok' => true]);
    }

    private function session(User $user): array
    {
        return ['token' => $user->createToken('app')->plainTextToken] + $this->profile($user);
    }

    public static function profileFor(User $user): array
    {
        return [
            'user' => $user->toApi() + ['is_super_admin' => $user->isSuperAdmin()],
            'organisation' => $user->organisation?->summary(),
            'permissions' => $user->permissions(),
            'roles' => config('mrarch.roles'),
        ];
    }

    private function profile(User $user): array
    {
        return self::profileFor($user->fresh());
    }
}
