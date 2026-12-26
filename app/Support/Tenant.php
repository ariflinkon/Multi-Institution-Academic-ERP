<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Member;
use App\Models\Institute;
use Closure;
use Illuminate\Support\Facades\DB;
use LogicException;

/** The institute this request works for. Without one, nothing of any institute can be read (App\Models\Concerns\BelongsToInstitute). */
class Tenant
{
    private static ?Institute $institute = null;

    private static ?Member $member = null;

    private static ?Branch $branch = null;

    private static bool $chosen = false;

    private static ?int $rev = null;

    public static function use(?Institute $institute, ?Member $member = null): void
    {
        [self::$institute, self::$member, self::$branch, self::$chosen] = [$institute, $member, null, false];
    }

    /** The owner looks at another branch. */
    public static function at(Branch $branch): void
    {
        [self::$branch, self::$chosen] = [$branch, true];
    }

    /** Runs something for an institute and goes back to the one before. */
    public static function for(Institute $institute, Closure $work): mixed
    {
        $before = [self::$institute, self::$member, self::$branch, self::$chosen];
        self::use($institute);
        try {
            return $work();
        } finally {
            [self::$institute, self::$member, self::$branch, self::$chosen] = $before;
        }
    }

    /** The number of the change that is being written. The row of the institute is locked, so changes of one institute come one after the other. */
    public static function rev(): int
    {
        return self::$rev ?? self::next();
    }

    private static function next(): int
    {
        $institute = Institute::query()->whereKey(self::id())->lockForUpdate()->firstOrFail(['id', 'rev']);
        Institute::query()->whereKey($institute->id)->toBase()->update(['rev' => $institute->rev + 1]);

        return $institute->rev + 1;
    }

    /** One change: all of it or nothing, and nobody else of the institute writes meanwhile. */
    public static function change(Closure $work): mixed
    {
        return DB::transaction(function () use ($work): mixed {
            self::$rev = self::next();
            try {
                return $work();
            } finally {
                self::$rev = null;
            }
        });
    }

    public static function institute(): Institute
    {
        return self::$institute ?? throw new LogicException('No institute is chosen.');
    }

    public static function id(): int
    {
        return self::institute()->id;
    }

    public static function member(): ?Member
    {
        return self::$member;
    }

    public static function branch(): Branch
    {
        return self::$branch ??= self::$member?->branch ?? Branch::query()->orderBy('id')->firstOrFail();
    }

    /** The one branch this request may look at; null: all of them. */
    public static function seen(): ?int
    {
        return self::$chosen || (self::$member !== null && ! self::$member->hasRole('owner', 'head')) ? self::branch()->id : null;
    }
}
