<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use Illuminate\Database\Eloquent\Model;

class Conflict extends Model
{
    use BelongsToInstitute, Synced;

    protected $table = 'conflicts';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['data' => 'array', 'at' => 'datetime', 'fixed_at' => 'datetime'];
}
