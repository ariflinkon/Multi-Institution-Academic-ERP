<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use Illuminate\Database\Eloquent\Model;

class Change extends Model
{
    use AppendOnly, BelongsToInstitute, Synced;

    protected $table = 'changes';

    protected $guarded = ['id', 'institute_id'];
}
