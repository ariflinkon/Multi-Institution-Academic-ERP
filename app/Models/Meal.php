<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use Illuminate\Database\Eloquent\Model;

class Meal extends Model
{
    use BelongsToInstitute, Synced;

    protected $table = 'meals';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['marks' => 'array', 'day' => 'date:Y-m-d'];
}
