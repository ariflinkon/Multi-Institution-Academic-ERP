<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Enrolment extends Model
{
    use BelongsToInstitute, Synced;

    protected $table = 'enrolments';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['fee' => 'array', 'data' => 'array', 'joined_on' => 'date:Y-m-d', 'left_on' => 'date:Y-m-d'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }
}
