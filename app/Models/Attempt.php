<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attempt extends Model
{
    use BelongsToInstitute, Synced;

    protected $table = 'attempts';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['answers' => 'array', 'data' => 'array', 'score' => 'float', 'started_at' => 'datetime', 'ended_at' => 'datetime'];

    public function paper(): BelongsTo
    {
        return $this->belongsTo(Paper::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
