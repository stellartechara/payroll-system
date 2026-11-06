<?php

declare(strict_types=1);

namespace App\Payroll;

enum WorkPattern: string
{
    case FiveDay = '5';
    case SixDay = '6';
}