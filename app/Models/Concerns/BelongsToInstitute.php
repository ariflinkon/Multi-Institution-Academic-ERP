<?php

namespace App\Models\Concerns;

use App\Models\Institute;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Every query of this model is limited to the institute of the request, and fails when there is none. */
trait BelongsToInstitute
{
    protected static function bootBelongsToInstitute(): void
    {
        static::addGlobalScope('institute', fn (Builder $query) => $query->where($query->qualifyColumn('institute_id'), Tenant::id()));
        static::creating(function ($model): void {
            $model->institute_id = Tenant::id();
        });
    }

    public function institute(): BelongsTo
    {
        return $this->belongsTo(Institute::class);
    }
}
