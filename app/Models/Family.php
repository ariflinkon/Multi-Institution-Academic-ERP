<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use Illuminate\Database\Eloquent\Model;

class Family extends Model
{
    use BelongsToInstitute, Synced;

    protected $table = 'families';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['data' => 'array'];
}
