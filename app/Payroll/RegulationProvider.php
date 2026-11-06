<?php

declare(strict_types=1);

namespace App\Payroll;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class RegulationProvider
{
    public function calculator(CarbonInterface $on): PayrollCalculator
    {
        return new PayrollCalculator(
            $this->bpjsParams($on),
            $this->terRates($on),
            $this->int('tax.no_tax_id_multiplier_bps', $on),
        );
    }

    public function bpjsParams(CarbonInterface $on): BpjsParams
    {
        return new BpjsParams(
            jhtEmployeeBps: $this->int('bpjs.jht_employee_bps', $on),
            jpEmployeeBps: $this->int('bpjs.jp_employee_bps', $on),
            healthEmployeeBps: $this->int('bpjs.health_employee_bps', $on),
            jpWageCap: $this->int('bpjs.jp_wage_cap', $on),
            healthWageCap: $this->int('bpjs.health_wage_cap', $on),
            jkkBps: $this->int('bpjs.jkk_bps', $on),
            jkmBps: $this->int('bpjs.jkm_bps', $on),
        );
    }

    public function terRates(CarbonInterface $on): TerRateTable
    {
        $effective = DB::table('ter_rates')
            ->where('effective_from', '<=', $on->toDateString())
            ->max('effective_from');

        if ($effective === null) {
            throw new \RuntimeException("Tabel TER belum tersedia untuk tanggal {$on->toDateString()}.");
        }

        $rows = DB::table('ter_rates')
            ->where('effective_from', $effective)
            ->get()
            ->map(fn ($r) => [
                'category' => $r->category,
                'min' => (int) $r->min_gross,
                'max' => $r->max_gross === null ? null : (int) $r->max_gross,
                'rate_bps' => (int) $r->rate_bps,
            ])
            ->all();

        return new TerRateTable($rows);
    }

    public function overtimeRules(CarbonInterface $on): OvertimeRules
    {
        $effective = DB::table('overtime_multipliers')
            ->where('effective_from', '<=', $on->toDateString())
            ->max('effective_from');

        if ($effective === null) {
            throw new \RuntimeException("Aturan lembur belum tersedia untuk tanggal {$on->toDateString()}.");
        }

        $tiers = [];
        $rows = DB::table('overtime_multipliers')
            ->where('effective_from', $effective)
            ->orderBy('tier_order')
            ->get();

        foreach ($rows as $r) {
            // hari kerja berlaku untuk semua pola (work_pattern '*'), hari libur per pola 5/6
            $key = $r->day_type === 'weekday' ? 'weekday' : 'holiday_' . $r->work_pattern;
            $tiers[$key][] = [
                'minutes' => $r->tier_minutes === null ? null : (int) $r->tier_minutes,
                'multiplier_x100' => (int) $r->multiplier_x100,
            ];
        }

        return new OvertimeRules($tiers);
    }

    private function int(string $key, CarbonInterface $on): int
    {
        $row = DB::table('regulation_parameters')
            ->where('key', $key)
            ->where('effective_from', '<=', $on->toDateString())
            ->orderByDesc('effective_from')
            ->first();

        if ($row === null) {
            throw new \RuntimeException("Parameter '{$key}' belum tersedia untuk tanggal {$on->toDateString()}.");
        }

        return (int) $row->value;
    }
}