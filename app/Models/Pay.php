<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use App\Support\Tenant;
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

    /** Money paid ahead shows on the student, so phones hear of the student again. */
    protected static function booted(): void
    {
        static::created(fn (self $p) => $p->charge_id === null && Student::whereKey($p->student_id)->toBase()->update(['rev' => Tenant::rev()]));
    }
}
