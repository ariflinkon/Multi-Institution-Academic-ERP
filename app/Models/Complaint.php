<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToInstitute;
use Illuminate\Database\Eloquent\Model;

class Complaint extends Model
{
    use AppendOnly, BelongsToInstitute;

    protected $table = 'complaints';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['for' => 'array'];
}
