<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use BelongsToInstitute;

    protected $table = 'orders';

    protected $guarded = ['id', 'institute_id'];

    protected $casts = ['charges' => 'array', 'data' => 'array'];
}
