<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\RegulationParameter;
use App\Payroll\RegulationGuard;
use App\Support\RegulationValue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class RegulationController extends Controller
{
    public function index(RegulationGuard $guard): View
    {
        $catalog = config('regulation.parameters');
        $today = now()->toDateString();

        $rows = RegulationParameter::whereIn('key', array_keys($catalog))
            ->orderByDesc('effective_from')->get()->groupBy('key');

        $groups = [];

        foreach ($catalog as $key => $def) {
            $versions = $rows->get($key, collect())->values();
            $inForce = $versions->first(fn ($v) => $v->effective_from <= $today);

            $groups[$def['group']][$key] = [
                'label' => $def['label'],
                'versions' => $versions->map(fn ($v) => [
                    'id' => $v->id,
                    'value' => RegulationValue::display($def, $v->value),
                    'effective_from' => $v->effective_from,
                    'status' => $v->effective_from > $today ? 'scheduled' : (($inForce && $inForce->id === $v->id) ? 'current' : 'history'),
                    'deletable' => $guard->isModifiable($v->effective_from)
                        && $versions->contains(fn ($o) => $o->effective_from < $v->effective_from),
                ])->all(),
            ];
        }

        $terVersions = DB::table('ter_rates')
            ->select('effective_from', DB::raw('COUNT(*) as total'),
                DB::raw("SUM(CASE WHEN category = 'A' THEN 1 ELSE 0 END) as cat_a"),
                DB::raw("SUM(CASE WHEN category = 'B' THEN 1 ELSE 0 END) as cat_b"),
                DB::raw("SUM(CASE WHEN category = 'C' THEN 1 ELSE 0 END) as cat_c"))
            ->groupBy('effective_from')->orderByDesc('effective_from')->get();

        $inForceTer = $terVersions->first(fn ($v) => $v->effective_from <= $today);

        $terVersions = $terVersions->map(function ($v) use ($guard, $terVersions, $today, $inForceTer) {
            $v->status = $v->effective_from > $today ? 'scheduled' : (($inForceTer && $inForceTer->effective_from === $v->effective_from) ? 'current' : 'history');
            $v->deletable = $guard->isModifiable($v->effective_from)
                && $terVersions->contains(fn ($o) => $o->effective_from < $v->effective_from);

            return $v;
        });

        return view('regulation.index', [
            'catalog' => $catalog,
            'groups' => $groups,
            'terVersions' => $terVersions,
            'earliest' => $guard->earliestAllowed(),
            'lockedUntil' => $guard->lockedUntil(),
        ]);
    }

    public function store(Request $request, RegulationGuard $guard): RedirectResponse
    {
        $catalog = config('regulation.parameters');

        $data = $request->validate([
            'key' => ['required', Rule::in(array_keys($catalog))],
            'value' => ['required', 'string', 'max:20'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
        ], [
            'required' => ':attribute wajib diisi.',
            'in' => ':attribute tidak valid.',
            'max' => ':attribute terlalu panjang.',
            'date_format' => ':attribute tidak valid.',
        ], ['key' => 'Parameter', 'value' => 'Nilai', 'effective_from' => 'Tanggal berlaku']);

        $def = $catalog[$data['key']];
        $stored = RegulationValue::parse($def, $data['value']);

        if ($stored === null) {
            throw ValidationException::withMessages(['value' => "Nilai tidak valid untuk {$def['label']}. " . RegulationValue::hint($def)]);
        }

        if (($error = $guard->effectiveFromError($data['effective_from'])) !== null) {
            throw ValidationException::withMessages(['effective_from' => $error]);
        }

        if (RegulationParameter::where('key', $data['key'])->where('effective_from', $data['effective_from'])->exists()) {
            throw ValidationException::withMessages(['effective_from' => 'Sudah ada versi untuk parameter ini pada tanggal tersebut.']);
        }

        // Melalui model supaya tercatat di audit log (pelaku, nilai, tanggal berlaku).
        RegulationParameter::create(['key' => $data['key'], 'value' => (string) $stored, 'effective_from' => $data['effective_from']]);

        return redirect()->route('regulation.index')
            ->with('status', "Versi baru {$def['label']} ditambahkan, berlaku mulai " . date('d/m/Y', strtotime($data['effective_from'])) . '. Periode Draft perlu dihitung ulang.');
    }

    public function destroy(RegulationParameter $parameter, RegulationGuard $guard): RedirectResponse
    {
        if (! $guard->isModifiable($parameter->effective_from)) {
            return back()->with('error', 'Versi ini berlaku bagi periode yang sudah terkunci dan tidak dapat dihapus.');
        }

        $hasEarlier = RegulationParameter::where('key', $parameter->key)
            ->where('effective_from', '<', $parameter->effective_from)->exists();

        if (! $hasEarlier) {
            return back()->with('error', 'Versi paling awal tidak dapat dihapus, harus selalu ada aturan yang berlaku.');
        }

        $parameter->delete(); // tercatat di audit log

        return back()->with('status', 'Versi dihapus.');
    }
}
