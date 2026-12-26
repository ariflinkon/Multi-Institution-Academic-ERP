<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use Illuminate\Database\Eloquent\Model;

class Move extends Model
{
    use AppendOnly, BelongsToInstitute, Synced;

    protected $table = 'moves';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['day' => 'date:Y-m-d', 'qty' => 'float'];
}
