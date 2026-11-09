<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class AccountPasswordController extends Controller
{
    public function edit(Request $request): View
    {
        return view('account.password', ['forced' => (bool) $request->user()->must_change_password]);
    }

    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        // Selama masih memakai kata sandi sementara, abaikan spasi atau baris baru sisa salin-tempel.
        if ($request->user()->must_change_password) {
            $request->merge(['current_password' => trim((string) $request->input('current_password'))]);
        }

        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:12', 'max:128', 'confirmed', 'different:current_password'],
        ], [
            'current_password.required' => 'Kata sandi saat ini wajib diisi.',
            'current_password.current_password' => 'Kata sandi saat ini salah.',
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.min' => 'Kata sandi baru minimal :min karakter.',
            'password.max' => 'Kata sandi baru maksimal :max karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak sama.',
            'password.different' => 'Kata sandi baru tidak boleh sama dengan yang lama.',
        ]);

        $user = $request->user();
        $user->forceFill([
            'password' => Hash::make($data['password']),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        $user->setRememberToken(Str::random(60));
        $user->save();

        // Akhiri sesi di perangkat lain; sesi ini tetap berjalan.
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())->delete();
        }
        $request->session()->regenerate();

        // Kata sandi tidak pernah dicatat.
        $audit->log($user->id, 'auth.password_changed', 'user', $user->id);

        return redirect()->route('dashboard')->with('status', 'Kata sandi berhasil diganti.');
    }
}
