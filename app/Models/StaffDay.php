<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use Illuminate\Database\Eloquent\Model;

class StaffDay extends Model
{
    use BelongsToInstitute, Synced;

    protected $table = 'staff_days';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['day' => 'date:Y-m-d'];
}
