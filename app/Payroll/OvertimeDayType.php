<?php

declare(strict_types=1);

namespace App\Payroll;

enum OvertimeDayType: string
{
    case Weekday = 'weekday';
    case Holiday = 'holiday';
}