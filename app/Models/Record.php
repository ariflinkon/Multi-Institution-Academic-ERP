<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use Illuminate\Database\Eloquent\Model;

class Record extends Model
{
    use BelongsToInstitute, Synced;

    protected $table = 'records';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['data' => 'array', 'day' => 'date:Y-m-d', 'is_active' => 'boolean'];
}
