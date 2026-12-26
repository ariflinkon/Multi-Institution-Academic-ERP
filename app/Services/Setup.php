<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Institute;
use App\Models\Member;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Opens an institute. An owner may have several; each has its own data, accounts and package. */
class Setup
{
    /** @param array{id: int, name: string, phone: ?string} $owner @param list<string> $kinds @param array<string, mixed> $more */
    public function open(string $name, array $owner, array $kinds, array $more = []): Institute
    {
        return DB::transaction(function () use ($name, $owner, $kinds, $more): Institute {
            $i = Institute::create($more + ['uuid' => (string) Str::uuid(), 'hub_user_id' => $owner['id'], 'code' => Starter::code(), 'slug' => Starter::slug($more['name_en'] ?? $name), 'name' => $name, 'kinds' => $kinds, 'phone' => $owner['phone'], 'settings' => ['words' => Starter::words($kinds)]]);
            Tenant::for($i, fn () => Tenant::change(function () use ($i, $owner): void {
                $branch = Branch::create(['name' => 'প্রধান শাখা', 'phone' => $i->phone, 'address' => $i->address]);
                Member::create(['branch_id' => $branch->id, 'hub_user_id' => $owner['id'], 'role' => 'owner', 'name' => $owner['name'], 'phone' => $owner['phone'], 'pin_first' => false]);
            }));
            Starter::fill($i, $kinds);

            return $i;
        });
    }
}
