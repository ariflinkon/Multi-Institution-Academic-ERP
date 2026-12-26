<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use Illuminate\Database\Eloquent\Model;

class Op extends Model
{
    use BelongsToInstitute;

    protected $table = 'ops';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['result' => 'array'];
}
