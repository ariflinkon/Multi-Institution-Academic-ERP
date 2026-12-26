<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Student extends Model
{
    use BelongsToInstitute, Synced;

    protected $table = 'students';

    protected $guarded = ['id', 'institute_id'];

    protected $hidden = ['sealed'];

    protected $casts = ['data' => 'array', 'consents' => 'array', 'born_on' => 'date:Y-m-d'];

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }
}
