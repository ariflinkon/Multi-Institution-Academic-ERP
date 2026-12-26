<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use Illuminate\Database\Eloquent\Model;

class Entry extends Model
{
    use AppendOnly, BelongsToInstitute, Synced;

    protected $table = 'entries';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['data' => 'array', 'day' => 'date:Y-m-d'];
}
