<?php

namespace App\Models;

use App\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Position extends Model
{
    use Auditable;

    protected $fillable = ['name', 'base_salary', 'fixed_allowance'];

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }
}
