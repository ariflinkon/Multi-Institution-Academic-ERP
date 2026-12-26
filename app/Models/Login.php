<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Login extends Model
{
    use BelongsToInstitute;

    protected $table = 'logins';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['by_pin' => 'boolean', 'app' => 'boolean', 'expires_at' => 'datetime', 'seen_at' => 'datetime', 'synced_at' => 'datetime'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
