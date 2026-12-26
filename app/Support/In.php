<?php

namespace App\Support;

use Illuminate\Support\Facades\Validator;

class In
{
    /** What an act may bring, checked. @param array<string, mixed> $data @param array<string, mixed> $rules @return array<string, mixed> */
    public static function check(array $data, array $rules): array
    {
        return Validator::make($data, $rules)->validate();
    }
}
