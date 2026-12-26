<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use Illuminate\Database\Eloquent\Model;

class Receipt extends Model
{
    use AppendOnly, BelongsToInstitute, Synced;

    protected $table = 'receipts';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['data' => 'array', 'day' => 'date:Y-m-d', 'at' => 'datetime'];
}
