<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use Illuminate\Database\Eloquent\Model;

class Exam extends Model
{
    use BelongsToInstitute, Synced;

    protected $table = 'exams';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['data' => 'array', 'publish_at' => 'datetime', 'published_at' => 'datetime'];
}
