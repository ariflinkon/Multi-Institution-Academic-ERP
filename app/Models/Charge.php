<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Charge extends Model
{
    use AppendOnly, BelongsToInstitute, Synced;

    protected $table = 'charges';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['data' => 'array', 'due_on' => 'date:Y-m-d'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
