<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use Illuminate\Database\Eloquent\Model;

class PushEnd extends Model
{
    use BelongsToInstitute;

    protected $table = 'push_ends';

    protected $guarded = ['id', 'institute_id'];
}
