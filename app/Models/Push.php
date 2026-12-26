<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Push extends Model
{
    use BelongsToInstitute;

    protected $table = 'pushes';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['shared_at' => 'datetime'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
