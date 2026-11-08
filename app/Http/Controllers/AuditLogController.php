<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class AuditLogController extends Controller
{
    private const PER_PAGE = 50;

    public function index(Request $request): View
    {
        // Validasi manual (bukan $request->validate) supaya filter yang salah tidak memicu redirect berulang.
        $validator = Validator::make($request->query(), [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), ['after_or_equal:from'])],
            'action' => ['nullable', 'string', 'max:64'],
            'entity' => ['nullable', 'string', 'max:64'],
            'entity_id' => ['nullable', 'string', 'max:64'],
            'user_id' => ['nullable', 'integer'],
            'page' => ['nullable', 'integer', 'min:1'],
        ], [
            'date_format' => ':attribute harus berformat TTTT-BB-HH.',
            'after_or_equal' => ':attribute tidak boleh sebelum tanggal awal.',
            'integer' => ':attribute tidak valid.',
            'max' => ':attribute terlalu panjang.',
            'min' => ':attribute tidak valid.',
        ], [
            'from' => 'Tanggal awal', 'to' => 'Tanggal akhir', 'action' => 'Aksi', 'entity' => 'Objek',
            'entity_id' => 'ID objek', 'user_id' => 'Pengguna', 'page' => 'Halaman',
        ]);

        if ($validator->fails()) {
            $logs = new LengthAwarePaginator([], 0, self::PER_PAGE);
        } else {
            $logs = $this->query($validator->validated())->paginate(self::PER_PAGE)->withQueryString();
            $logs->through(function ($row) {
                $row->changes = $this->changes($row->old_value, $row->new_value);

                return $row;
            });
        }

        return view('audit.index', [
            'logs' => $logs,
            'filterErrors' => $validator->errors()->all(),
            'actions' => DB::table('audit_logs')->distinct()->orderBy('action')->pluck('action'),
            'entities' => DB::table('audit_logs')->distinct()->orderBy('entity')->pluck('entity'),
            'users' => DB::table('users')
                ->whereIn('id', DB::table('audit_logs')->whereNotNull('user_id')->distinct()->select('user_id'))
                ->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    /** @param array<string, mixed> $f */
    private function query(array $f): Builder
    {
        return DB::table('audit_logs as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->select('a.*', 'u.name as user_name')
            ->when(filled($f['from'] ?? null), fn ($q) => $q->where('a.created_at', '>=', $f['from'] . ' 00:00:00'))
            ->when(filled($f['to'] ?? null), fn ($q) => $q->where('a.created_at', '<=', $f['to'] . ' 23:59:59'))
            ->when(filled($f['action'] ?? null), fn ($q) => $q->where('a.action', $f['action']))
            ->when(filled($f['entity'] ?? null), fn ($q) => $q->where('a.entity', $f['entity']))
            ->when(filled($f['entity_id'] ?? null), fn ($q) => $q->where('a.entity_id', $f['entity_id']))
            ->when(filled($f['user_id'] ?? null), fn ($q) => $q->where('a.user_id', (int) $f['user_id']))
            ->orderByDesc('a.id');
    }

    /** @return array<int, array{0: string, 1: string, 2: string}> [kolom, nilai lama, nilai baru] */
    private function changes(?string $old, ?string $new): array
    {
        $old = $this->decode($old);
        $new = $this->decode($new);
        $rows = [];

        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $key) {
            $rows[] = [
                (string) $key,
                array_key_exists($key, $old) ? $this->format($old[$key]) : '',
                array_key_exists($key, $new) ? $this->format($new[$key]) : '',
            ];
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function decode(?string $json): array
    {
        if ($json === null || $json === '') {
            return [];
        }

        $data = json_decode($json, true);

        return is_array($data) ? $data : [];
    }

    private function format(mixed $value): string
    {
        $text = match (true) {
            $value === null => 'kosong',
            is_bool($value) => $value ? 'ya' : 'tidak',
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value, JSON_UNESCAPED_UNICODE),
        };

        return mb_strimwidth($text, 0, 200, '…');
    }
}
