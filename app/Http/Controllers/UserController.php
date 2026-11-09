<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Audit\AuditLogger;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class UserController extends Controller
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function index(): View
    {
        $users = User::with('roles')->orderBy('name')->get();

        $employees = DB::table('employees')
            ->whereIn('id', $users->pluck('employee_id')->filter()->all())
            ->get(['id', 'employee_number', 'name'])->keyBy('id');

        return view('users.index', ['users' => $users, 'employees' => $employees]);
    }

    public function create(): View
    {
        return view('users.form', [
            'user' => new User(),
            'role' => null,
            'employees' => $this->availableEmployees(null),
        ]);
    }

    public function store(Request $request): Response
    {
        $data = $this->validated($request);
        $password = $this->temporaryPassword();

        $user = DB::transaction(function () use ($data, $password): User {
            $user = new User();
            $user->forceFill([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($password),
                'employee_id' => $data['role'] === 'employee' ? (int) $data['employee_id'] : null,
                'must_change_password' => true,
            ])->save();
            $user->syncRoles([$data['role']]);

            return $user;
        });

        $this->audit->log(Auth::id(), 'user.created', 'user', $user->id, null, [
            'email' => '***', 'role' => $data['role'], 'employee_id' => $user->employee_id,
        ]);

        return $this->credentials($user, $password, 'Akun dibuat');
    }

    public function edit(User $user): View
    {
        return view('users.form', [
            'user' => $user,
            'role' => $user->getRoleNames()->first(),
            'employees' => $this->availableEmployees($user),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);
        $currentRole = $user->getRoleNames()->first();

        if ($user->id === Auth::id() && $data['role'] !== $currentRole) {
            throw ValidationException::withMessages(['role' => 'Anda tidak dapat mengubah peran akun sendiri.']);
        }

        $old = ['name' => $user->name, 'email' => $user->email, 'role' => $currentRole, 'employee_id' => $user->employee_id];
        $employeeId = $data['role'] === 'employee' ? (int) $data['employee_id'] : null;

        DB::transaction(function () use ($user, $data, $employeeId): void {
            $user->forceFill(['name' => $data['name'], 'email' => $data['email'], 'employee_id' => $employeeId])->save();
            $user->syncRoles([$data['role']]);
        });

        $new = ['name' => $data['name'], 'email' => $data['email'], 'role' => $data['role'], 'employee_id' => $employeeId];
        $oldLog = [];
        $newLog = [];

        foreach (['name', 'role', 'employee_id'] as $key) {
            if ($old[$key] != $new[$key]) {
                $oldLog[$key] = $old[$key];
                $newLog[$key] = $new[$key];
            }
        }
        if ($old['email'] !== $new['email']) {
            $oldLog['email'] = $newLog['email'] = '***';
        }
        if ($newLog !== []) {
            $this->audit->log(Auth::id(), 'user.updated', 'user', $user->id, $oldLog, $newLog);
        }

        return redirect()->route('users.index')->with('status', "Akun {$user->name} diperbarui.");
    }

    public function status(Request $request, User $user): RedirectResponse
    {
        $request->validate(['active' => ['required', 'boolean']]);
        $active = $request->boolean('active');

        if ($user->id === Auth::id()) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun sendiri.');
        }

        if ($active === (bool) $user->is_active) {
            return back()->with('status', 'Tidak ada perubahan status.');
        }

        $user->forceFill(['is_active' => $active])->save();

        if (! $active) {
            $this->endSessions($user);
        }

        $this->audit->log(Auth::id(), $active ? 'user.activated' : 'user.deactivated', 'user', $user->id);

        return back()->with('status', $active ? "Akun {$user->name} diaktifkan." : "Akun {$user->name} dinonaktifkan dan sesinya diakhiri.");
    }

    public function resetPassword(User $user): Response|RedirectResponse
    {
        if ($user->id === Auth::id()) {
            return back()->with('error', 'Untuk akun sendiri, gunakan menu ganti kata sandi.');
        }

        $password = $this->temporaryPassword();

        $user->forceFill([
            'password' => Hash::make($password),
            'must_change_password' => true,
            'password_changed_at' => null,
        ]);
        $user->setRememberToken(Str::random(60));
        $user->save();

        $this->endSessions($user);
        RateLimiter::clear('login-email:' . sha1(Str::lower($user->email)));

        // Kata sandi tidak pernah dicatat.
        $this->audit->log(Auth::id(), 'user.password_reset', 'user', $user->id, null, ['via' => 'admin']);

        return $this->credentials($user, $password, 'Kata sandi direset');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?User $user = null): array
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $isEmployeeRole = $request->input('role') === 'employee';

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'role' => ['required', Rule::in(array_keys(config('modules.role_labels')))],
            'employee_id' => [
                Rule::requiredIf($isEmployeeRole),
                Rule::prohibitedIf(! $isEmployeeRole && $request->filled('employee_id')),
                'nullable',
                'integer',
                Rule::exists('employees', 'id')->whereNull('deleted_at'),
                Rule::unique('users', 'employee_id')->ignore($user?->id),
            ],
        ], [
            'required' => ':attribute wajib diisi.',
            'email' => ':attribute tidak valid.',
            'unique' => ':attribute sudah dipakai.',
            'in' => ':attribute tidak valid.',
            'exists' => ':attribute tidak ditemukan.',
            'integer' => ':attribute tidak valid.',
            'max' => ':attribute terlalu panjang.',
            'prohibited' => 'Karyawan hanya boleh ditautkan pada peran Karyawan.',
        ], [
            'name' => 'Nama', 'email' => 'Email', 'role' => 'Peran', 'employee_id' => 'Karyawan',
        ]);
    }

    private function availableEmployees(?User $user)
    {
        $linked = User::whereNotNull('employee_id')
            ->when($user, fn ($q) => $q->where('id', '!=', $user->id))
            ->select('employee_id');

        return Employee::whereNotIn('id', $linked)->orderBy('employee_number')->get(['id', 'employee_number', 'name']);
    }

    private function temporaryPassword(): string
    {
        // Tanpa karakter yang mudah tertukar saat dibaca atau diketik: I, l, 1, O, 0.
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
        $last = strlen($alphabet) - 1;
        $password = '';

        for ($i = 0; $i < 16; $i++) {
            $password .= $alphabet[random_int(0, $last)];
        }

        return $password;
    }

    private function endSessions(User $user): void
    {
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }
    }

    /** Ditampilkan langsung di respons (bukan flash session) supaya tidak tersimpan di tabel sessions. */
    private function credentials(User $user, string $password, string $title): Response
    {
        return response()->view('users.credentials', [
            'title' => $title,
            'targetName' => $user->name,
            'targetEmail' => $user->email,
            'temporaryPassword' => $password,
        ])->header('Cache-Control', 'no-store, private');
    }
}
