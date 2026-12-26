<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use Illuminate\Database\Eloquent\Model;

class Sheet extends Model
{
    use BelongsToInstitute, Synced;

    protected $table = 'sheets';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['marks' => 'array', 'day' => 'date:Y-m-d'];
}
