<?php

namespace App\Models;

use App\Support\Defaults;
use App\Support\Modules;
use Illuminate\Database\Eloquent\Model;

/** A tenant: one institute with its campuses, people, accounts and its own package. An owner can have several. */
class Institute extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['secrets'];

    protected $casts = ['kinds' => 'array', 'settings' => 'array', 'secrets' => 'encrypted:array', 'access' => 'array', 'access_checked_at' => 'datetime', 'active_at' => 'datetime', 'backup_at' => 'datetime', 'delete_requested_at' => 'datetime'];

    public function setting(string $key): mixed
    {
        return $this->settings[$key] ?? Defaults::settings($this)[$key] ?? null;
    }

    /** New entries are possible while the package runs and in the days after it. */
    public function isRunning(): bool
    {
        return $this->suspended_reason === null && in_array($this->access['status'] ?? null, ['active', 'grace'], true);
    }

    /** What the package allows. null: no limit; a key the package does not have: 0 or no. */
    public function allows(string $key): mixed
    {
        $all = $this->access['entitlements'] ?? null;

        return is_array($all) ? ($all[$key] ?? (array_key_exists($key, $all) ? null : 0)) : null;
    }

    /** Whether the package runs here: 'web' in a browser, 'android' in the phone app. */
    public function runsOn(string $platform): bool
    {
        $all = $this->access['entitlements']['platforms'] ?? null;

        return ! is_array($all) || in_array($platform, $all, true);
    }

    /** kg, school, madrasa, coaching: the first one gives the look. @return list<string> */
    public function families(): array
    {
        return Modules::families($this->kinds);
    }

    public function hasFamily(string $family): bool
    {
        return in_array($family, $this->families(), true);
    }

    public function logoUrl(): ?string
    {
        return $this->logo ? url('media/'.$this->uuid.'/'.basename($this->logo)) : null;
    }
}
