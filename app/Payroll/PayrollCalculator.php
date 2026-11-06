<?php

declare(strict_types=1);

namespace App\Payroll;

final class PayrollCalculator
{
    public function __construct(
        private readonly BpjsParams $bpjs,
        private readonly TerRateTable $ter,
    ) {
    }

    public function calculate(PayrollInput $in): PayrollResult
    {
        $jht = Money::percentOf($in->bpjsWageBase, $this->bpjs->jhtEmployeeBps);
        $jp = Money::percentOf(min($in->bpjsWageBase, $this->bpjs->jpWageCap), $this->bpjs->jpEmployeeBps);
        $health = Money::percentOf(min($in->bpjsWageBase, $this->bpjs->healthWageCap), $this->bpjs->healthEmployeeBps);
        $bpjsEmployee = $jht + $jp + $health;

        $jkk = Money::percentOf($in->jkkJkmWageBase, $this->bpjs->jkkBps);
        $jkm = Money::percentOf($in->jkkJkmWageBase, $this->bpjs->jkmBps);

        $grossTax = $in->grossCash + $jkk + $jkm;

        $category = TerCategory::fromPtkp($in->ptkpStatus);
        $rateBps = $this->ter->rateBps($category, $grossTax);
        $pph21 = Money::percentOf($grossTax, $rateBps);

        $takeHomePay = $in->grossCash - $bpjsEmployee - $pph21 - $in->otherDeductions;

        return new PayrollResult(
            grossCash: $in->grossCash,
            grossTax: $grossTax,
            jht: $jht,
            jp: $jp,
            health: $health,
            bpjsEmployeeTotal: $bpjsEmployee,
            jkk: $jkk,
            jkm: $jkm,
            terCategory: $category,
            terRateBps: $rateBps,
            pph21: $pph21,
            takeHomePay: $takeHomePay,
        );
    }
}