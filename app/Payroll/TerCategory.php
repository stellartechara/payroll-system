<?php

declare(strict_types=1);

namespace App\Payroll;

enum TerCategory: string
{
    case A = 'A';
    case B = 'B';
    case C = 'C';

    public static function fromPtkp(string $ptkp): self
    {
        return match (strtoupper(trim($ptkp))) {
            'TK/0', 'TK/1', 'K/0' => self::A,
            'TK/2', 'TK/3', 'K/1', 'K/2' => self::B,
            'K/3' => self::C,
            default => throw new \InvalidArgumentException("Status PTKP tidak dikenal: {$ptkp}"),
        };
    }
}