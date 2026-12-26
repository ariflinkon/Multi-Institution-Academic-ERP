<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Paper extends Model
{
    use BelongsToInstitute, Synced;

    protected $table = 'papers';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['parts' => 'array', 'marks' => 'array', 'data' => 'array', 'day' => 'date:Y-m-d'];

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
