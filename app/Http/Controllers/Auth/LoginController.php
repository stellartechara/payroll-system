<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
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

        // Kata sandi sementara dibuat sistem (huruf dan angka saja). Spasi atau baris baru di ujungnya
        // hampir pasti sisa salin-tempel, jadi dibuang hanya untuk akun yang wajib ganti sandi.
        $password = $credentials['password'];
        if (User::where('email', $email)->where('must_change_password', true)->exists()) {
            $password = trim($password);
        }

        foreach ([$ipKey, $emailKey] as $key) {
            if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
                $audit->log(null, 'auth.lockout', 'user');

                throw ValidationException::withMessages([
                    'email' => 'Terlalu banyak percobaan masuk. Coba lagi dalam ' . RateLimiter::availableIn($key) . ' detik.',
                ]);
            }
        }

        if (! Auth::attempt(['email' => $email, 'password' => $password, 'is_active' => true])) {
            RateLimiter::hit($ipKey, self::DECAY_SECONDS);
            RateLimiter::hit($emailKey, self::DECAY_SECONDS);

            // Email dan kata sandi yang diketik sengaja tidak dicatat.
            // Akun nonaktif hanya diberi tahu jika kata sandinya benar, supaya keberadaan akun tidak bisa ditebak.
            $account = User::where('email', $email)->first();

            if ($account !== null && ! $account->is_active && Hash::check($password, $account->password)) {
                $audit->log($account->id, 'auth.login_blocked_inactive', 'user', $account->id);

                throw ValidationException::withMessages(['email' => 'Akun Anda dinonaktifkan. Hubungi administrator.']);
            }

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
