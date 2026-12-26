<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Group extends Model
{
    use BelongsToInstitute, Synced;

    protected $table = 'groups';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['fees' => 'array', 'times' => 'array', 'data' => 'array', 'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d'];

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'teacher_id');
    }
}
