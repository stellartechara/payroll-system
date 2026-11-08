<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pengguna dengan kata sandi sementara hanya boleh membuka halaman ganti sandi dan keluar. */
final class ForcePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->must_change_password
            && ! $request->routeIs('password.edit', 'password.update', 'logout')) {
            return redirect()->route('password.edit')
                ->with('status', 'Anda wajib mengganti kata sandi sementara sebelum melanjutkan.');
        }

        return $next($request);
    }
}
