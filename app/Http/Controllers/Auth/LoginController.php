<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class LoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;   // NFR-03: maksimal 5 kegagalan per menit
    private const DECAY_SECONDS = 60;

    public function show(): View
    {
        return view('auth.login');
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $email = Str::lower($credentials['email']);
        $ipKey = 'login-ip:' . $request->ip();
        $emailKey = 'login-email:' . sha1($email);

        foreach ([$ipKey, $emailKey] as $key) {
            if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
                $audit->log(null, 'auth.lockout', 'user');

                throw ValidationException::withMessages([
                    'email' => 'Terlalu banyak percobaan masuk. Coba lagi dalam ' . RateLimiter::availableIn($key) . ' detik.',
                ]);
            }
        }

        if (! Auth::attempt(['email' => $email, 'password' => $credentials['password'], 'is_active' => true])) {
            RateLimiter::hit($ipKey, self::DECAY_SECONDS);
            RateLimiter::hit($emailKey, self::DECAY_SECONDS);

            // Email dan kata sandi yang diketik sengaja tidak dicatat.
            $audit->log(null, 'auth.login_failed', 'user');

            throw ValidationException::withMessages(['email' => 'Email atau kata sandi salah.']);
        }

        // Hitungan IP tidak dihapus saat berhasil, supaya akun sah milik penyerang tidak bisa mereset batasnya.
        RateLimiter::clear($emailKey);

        $request->session()->regenerate(); // cegah session fixation
        $audit->log(Auth::id(), 'auth.login', 'user', Auth::id());

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request, AuditLogger $audit): RedirectResponse
    {
        $audit->log(Auth::id(), 'auth.logout', 'user', Auth::id());

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
