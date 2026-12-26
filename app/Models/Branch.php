<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    use BelongsToInstitute, Synced;

    protected $table = 'branches';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['is_active' => 'boolean'];
}
