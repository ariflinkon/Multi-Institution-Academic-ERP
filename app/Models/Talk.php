<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Talk extends Model
{
    use BelongsToInstitute, Synced;

    protected $table = 'talks';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['is_active' => 'boolean'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
