<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\UserRole;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class GoogleAuthController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        if (! config('services.google.client_id') || ! config('services.google.client_secret')) {
            return $this->frontend('/login?google_error=not_configured');
        }

        $role = $request->query('role');
        if ($role !== null && ! in_array($role, ['customer', 'carer'], true)) {
            abort(422);
        }
        $request->session()->forget('google_pending');
        $request->session()->put('google_intent', [
            'role' => $role,
        ]);

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        $intent = $request->session()->pull('google_intent');
        if (! is_array($intent)) {
            return $this->frontend('/login?google_error=expired');
        }
        try {
            // Socialite validates the one-time OAuth state held in the session.
            $google = Socialite::driver('google')->user();
        } catch (Throwable) {
            return $this->frontend('/login?google_error=cancelled');
        }
        $raw = $google->getRaw();
        $id = $google->getId();
        $email = Str::lower(trim((string) $google->getEmail()));
        if (! is_string($id) || $id === '' || strlen($id) > 255 || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 255 || ($raw['email_verified'] ?? false) !== true) {
            return $this->frontend('/login?google_error=unverified');
        }
        $name = Str::limit(trim((string) $google->getName()) ?: $email, 255, '');

        try {
            $user = User::query()->where('google_id', $id)->first();
            if ($user) {
                Auth::guard('web')->login($user);
                $request->session()->regenerate();

                return $this->frontend('/panel');
            }
            if (User::query()->where('email', $email)->exists()) {
                return $this->frontend('/login?google_error=existing_account');
            }
            $identity = ['id' => $id, 'email' => $email, 'name' => $name, 'created_at' => now()->timestamp];
            if (in_array($intent['role'], ['customer', 'carer'], true)) {
                $user = $this->createUser($identity, $intent['role']);
                Auth::guard('web')->login($user);
                $request->session()->regenerate();

                return $this->frontend('/panel');
            }
            $request->session()->put('google_pending', $identity);

            return $this->frontend('/register?google=choose_role');
        } catch (QueryException) {
            return $this->frontend('/login?google_error=existing_account');
        }
    }

    public function complete(Request $request): JsonResponse
    {
        $data = $request->validate(['role' => ['required', Rule::in(['customer', 'carer'])]]);
        $identity = $request->session()->pull('google_pending');
        if (! is_array($identity) || ! isset($identity['created_at']) || now()->timestamp - $identity['created_at'] > 600) {
            return response()->json(['message' => 'La sesión de Google expiró. Inténtalo de nuevo.'], 422);
        }
        try {
            $user = $this->createUser($identity, $data['role']);
        } catch (QueryException) {
            return response()->json(['message' => 'Ya existe una cuenta con este correo o Google. Inicia sesión con tu método habitual.'], 422);
        }
        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return response()->json(['message' => 'Cuenta creada.']);
    }

    private function createUser(array $identity, string $role): User
    {
        return DB::transaction(function () use ($identity, $role): User {
            $user = new User;
            $user->name = $identity['name'];
            $user->email = $identity['email'];
            $user->google_id = $identity['id'];
            $user->email_verified_at = now();
            $user->password = Str::random(64);
            $user->role = UserRole::from($role);
            $user->save();

            return $user;
        });
    }

    private function frontend(string $path): RedirectResponse
    {
        return redirect()->away(rtrim(config('services.frontend_url'), '/').$path);
    }
}
