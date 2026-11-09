<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Audit\AuditLogger;
use App\Payroll\RegulationGuard;
use App\Payroll\TerCsvValidator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class TerRatesController extends Controller
{
    private const SESSION_KEY = 'ter_preview';

    public function preview(Request $request, RegulationGuard $guard, TerCsvValidator $validator): RedirectResponse
    {
        $data = $request->validate([
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'csv' => ['required', 'file', 'max:200', 'mimes:csv,txt'],
        ], [
            'required' => ':attribute wajib diisi.',
            'date_format' => ':attribute tidak valid.',
            'file' => ':attribute harus berupa berkas.',
            'max' => ':attribute maksimal 200 KB.',
            'mimes' => ':attribute harus berformat CSV.',
        ], ['effective_from' => 'Tanggal berlaku', 'csv' => 'Berkas CSV']);

        if (($error = $guard->effectiveFromError($data['effective_from'])) !== null) {
            throw ValidationException::withMessages(['effective_from' => $error]);
        }

        if (DB::table('ter_rates')->where('effective_from', $data['effective_from'])->exists()) {
            throw ValidationException::withMessages([
                'effective_from' => 'Sudah ada versi tabel TER pada tanggal tersebut. Hapus versi itu dulu (jika masih boleh) atau pilih tanggal lain.',
            ]);
        }

        $content = (string) file_get_contents($request->file('csv')->getRealPath());
        $result = $validator->validate($content);
        $valid = $result['errors'] === [];

        $request->session()->put(self::SESSION_KEY, [
            'valid' => $valid,
            'date' => $data['effective_from'],
            'filename' => $request->file('csv')->getClientOriginalName(),
            'sha' => hash('sha256', $content),
            'rows' => $valid ? $result['rows'] : [],
            'errors' => $result['errors'],
            'warnings' => $result['warnings'],
            'diff' => $valid ? $this->diff($result['rows'], $data['effective_from']) : null,
        ]);

        return redirect()->route('regulation.ter.preview.show');
    }

    public function show(Request $request): View|RedirectResponse
    {
        $preview = $request->session()->get(self::SESSION_KEY);

        if ($preview === null) {
            return redirect()->route('regulation.index')->with('error', 'Tidak ada pratinjau. Unggah berkas CSV terlebih dahulu.');
        }

        return view('regulation.ter-preview', ['preview' => $preview]);
    }

    public function store(Request $request, RegulationGuard $guard, AuditLogger $audit): RedirectResponse
    {
        $request->validate(
            ['confirmed' => ['accepted']],
            ['accepted' => 'Centang pernyataan bahwa pratinjau sudah dicocokkan dengan lampiran resmi.'],
        );

        $preview = $request->session()->get(self::SESSION_KEY);

        if ($preview === null || ! $preview['valid']) {
            return redirect()->route('regulation.index')->with('error', 'Pratinjau tidak ditemukan atau tidak valid. Unggah ulang berkas.');
        }

        // Diperiksa ulang saat menyimpan: kondisi bisa berubah sejak pratinjau dibuat.
        if (($error = $guard->effectiveFromError($preview['date'])) !== null) {
            return redirect()->route('regulation.index')->with('error', $error);
        }
        if (DB::table('ter_rates')->where('effective_from', $preview['date'])->exists()) {
            return redirect()->route('regulation.index')->with('error', 'Sudah ada versi tabel TER pada tanggal tersebut.');
        }

        DB::transaction(function () use ($preview, $audit): void {
            $now = now();
            $records = array_map(fn ($r) => [
                'category' => $r['category'],
                'min_gross' => $r['min'],
                'max_gross' => $r['max'],
                'rate_bps' => $r['rate_bps'],
                'effective_from' => $preview['date'],
                'created_at' => $now,
                'updated_at' => $now,
            ], $preview['rows']);

            foreach (array_chunk($records, 100) as $chunk) {
                DB::table('ter_rates')->insert($chunk);
            }

            $audit->log(Auth::id(), 'regulation.ter_version_added', 'ter_rates', $preview['date'], null, [
                'effective_from' => $preview['date'],
                'rows' => count($records),
                'sha256' => $preview['sha'],
                'replaces' => $preview['diff']['previous'] ?? null,
            ]);
        });

        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('regulation.index')
            ->with('status', 'Versi tabel TER ditambahkan, berlaku mulai ' . date('d/m/Y', strtotime($preview['date'])) . '. Periode Draft perlu dihitung ulang.');
    }

    public function destroy(string $date, RegulationGuard $guard, AuditLogger $audit): RedirectResponse
    {
        if (! DB::table('ter_rates')->where('effective_from', $date)->exists()) {
            abort(404);
        }

        if (! $guard->isModifiable($date)) {
            return back()->with('error', 'Versi ini berlaku bagi periode yang sudah terkunci dan tidak dapat dihapus.');
        }

        if (! DB::table('ter_rates')->where('effective_from', '<', $date)->exists()) {
            return back()->with('error', 'Versi paling awal tidak dapat dihapus, harus selalu ada tabel yang berlaku.');
        }

        DB::transaction(function () use ($date, $audit): void {
            $count = DB::table('ter_rates')->where('effective_from', $date)->delete();

            $audit->log(Auth::id(), 'regulation.ter_version_deleted', 'ter_rates', $date, ['effective_from' => $date, 'rows' => $count], null);
        });

        return back()->with('status', 'Versi tabel TER dihapus.');
    }

    /** @return array{previous: string|null, changed?: int, added?: int, removed?: int, identical?: bool} */
    private function diff(array $newRows, string $date): array
    {
        $previous = DB::table('ter_rates')->where('effective_from', '<', $date)->max('effective_from');

        if ($previous === null) {
            return ['previous' => null];
        }

        $old = DB::table('ter_rates')->where('effective_from', $previous)->get()
            ->keyBy(fn ($r) => $r->category . ':' . $r->min_gross);
        $new = collect($newRows)->keyBy(fn ($r) => $r['category'] . ':' . $r['min']);

        $changed = 0;
        $added = 0;

        foreach ($new as $key => $row) {
            $o = $old->get($key);

            if ($o === null) {
                $added++;
            } elseif ((int) $o->rate_bps !== $row['rate_bps'] || ($o->max_gross === null ? null : (int) $o->max_gross) !== $row['max']) {
                $changed++;
            }
        }

        $removed = $old->keys()->diff($new->keys())->count();

        return [
            'previous' => $previous,
            'changed' => $changed,
            'added' => $added,
            'removed' => $removed,
            'identical' => $changed + $added + $removed === 0,
        ];
    }
}
