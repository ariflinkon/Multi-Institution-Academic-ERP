<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pay extends Model
{
    use AppendOnly, BelongsToInstitute, Synced;

    protected $table = 'pays';

    protected $guarded = ['id', 'institute_id'];

    public function charge(): BelongsTo
    {
        return $this->belongsTo(Charge::class);
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }
}
