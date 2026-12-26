<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToInstitute;
use Illuminate\Database\Eloquent\Model;

class Audit extends Model
{
    use AppendOnly, BelongsToInstitute;

    protected $table = 'audits';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['details' => 'array'];
}
