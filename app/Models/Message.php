<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    use BelongsToInstitute;

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = ['institute_id'];
}
