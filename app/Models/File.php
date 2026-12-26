<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use Illuminate\Database\Eloquent\Model;

class File extends Model
{
    use BelongsToInstitute;

    protected $table = 'files';

    protected $guarded = ['id', 'institute_id'];
}
