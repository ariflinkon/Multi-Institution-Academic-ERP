<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitute;
use App\Models\Concerns\Synced;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Somebody who can sign in: the owner with the account of geckox.net; staff, guardians and students with the code of the institute, their number and a PIN. */
class Member extends Model
{
    use BelongsToInstitute, Synced;

    public const STAFF = ['owner', 'head', 'accountant', 'office', 'teacher', 'warden', 'librarian', 'driver', 'gate', 'collector'];

    /** What the head can allow or take away, and who has it from the start. The owner has all of it. */
    public const RIGHTS = [
        'settings' => ['head'], 'approve' => ['head'], 'staff' => ['head'], 'site' => ['head'], 'exams' => ['head'], 'notice' => ['head', 'office'],
        'students' => ['head', 'office'], 'attend' => ['head', 'office', 'teacher'], 'teach' => ['head', 'teacher'], 'hifz' => ['head', 'teacher'],
        'fees' => ['head', 'accountant', 'office'], 'money' => ['head', 'accountant'], 'reports' => ['head', 'accountant'], 'store' => ['head', 'accountant'],
        'donate' => ['head', 'accountant', 'collector'], 'hostel' => ['head', 'warden'], 'library' => ['head', 'librarian'], 'transport' => ['head', 'driver'],
        'gate' => ['head', 'office', 'gate'], 'blocked' => ['head', 'gate'], 'leads' => ['head', 'office'],
    ];

    protected $guarded = ['id', 'institute_id'];

    protected $hidden = ['pin', 'sealed'];

    protected $casts = ['is_active' => 'boolean', 'pin_first' => 'boolean', 'pin_locked_until' => 'datetime', 'rights' => 'array', 'prefs' => 'array', 'data' => 'array'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function isStaff(): bool
    {
        return in_array($this->role, self::STAFF, true);
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function can(string $right): bool
    {
        return $this->isStaff() && ($this->role === 'owner' || (bool) ($this->rights[$right] ?? in_array($this->role, self::RIGHTS[$right] ?? [], true)));
    }

    /** Teachers see only the groups they teach. */
    public function seesAll(): bool
    {
        return $this->role !== 'teacher' || $this->can('students');
    }
}
