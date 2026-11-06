<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Position extends Model
{
    protected $fillable = ['name', 'base_salary', 'fixed_allowance'];

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }
}