<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subject extends Model
{
    use BelongsToInstitute, Synced;

    protected $table = 'subjects';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['data' => 'array', 'is_active' => 'boolean'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'teacher_id');
    }
}
