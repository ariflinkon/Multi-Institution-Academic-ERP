<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use Illuminate\Database\Eloquent\Model;

class Seen extends Model
{
    use BelongsToInstitute;

    protected $table = 'seens';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['data' => 'array'];
}
