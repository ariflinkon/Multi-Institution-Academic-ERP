<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToInstitute;
use Illuminate\Database\Eloquent\Model;

class ComplaintStep extends Model
{
    use AppendOnly, BelongsToInstitute;

    protected $table = 'complaint_steps';

    protected $guarded = ['id', 'institute_id'];
}
