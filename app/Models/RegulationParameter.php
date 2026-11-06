<?php

namespace App\Models;

use App\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;

class RegulationParameter extends Model
{
    use Auditable;

    protected $fillable = ['key', 'value', 'effective_from'];
}
