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

    public function progressiveTax(CarbonInterface $on): ProgressiveTaxTable
    {
        $effective = DB::table('tax_brackets')->where('effective_from', '<=', $on->toDateString())->max('effective_from');

        if ($effective === null) {
            throw new \RuntimeException("Tarif progresif Pasal 17 belum tersedia untuk tanggal {$on->toDateString()}. Jalankan: php artisan db:seed --class=TaxLastPeriodSeeder");
        }

        $layers = DB::table('tax_brackets')->where('effective_from', $effective)->orderBy('layer_order')->get()
            ->map(fn ($r) => ['upper' => $r->upper_limit === null ? null : (int) $r->upper_limit, 'rate_bps' => (int) $r->rate_bps])
            ->all();

        return new ProgressiveTaxTable($layers);
    }

    public function lastPeriodCalculator(CarbonInterface $on): LastPeriodTaxCalculator
    {
        return new LastPeriodTaxCalculator(
            $this->progressiveTax($on),
            new PtkpParams(
                $this->int('tax.ptkp_self', $on),
                $this->int('tax.ptkp_married_add', $on),
                $this->int('tax.ptkp_dependent_add', $on),
            ),
            new JobCostParams(
                $this->int('tax.job_cost_bps', $on),
                $this->int('tax.job_cost_monthly_cap', $on),
                $this->int('tax.job_cost_yearly_cap', $on),
            ),
            $this->int('tax.no_tax_id_multiplier_bps', $on),
        );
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