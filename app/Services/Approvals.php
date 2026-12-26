<?php

namespace App\Services;

use App\Exceptions\Refused;
use App\Models\Approval;
use App\Models\Member;
use App\Support\Audits;
use App\Support\Tenant;
use Carbon\CarbonImmutable;

/** What one person may not do alone waits here until enough others said yes. Then the act runs as it was asked for. */
class Approvals
{
    /** @var list<int> who said yes to the act that runs now */
    public static array $by = [];

    /** Whether the act that runs now may go on. @param array<string, mixed> $data */
    public static function pass(string $type, string $title, array $data, ?string $reason = null, int $needs = 1): ?array
    {
        if (count(self::$by) >= $needs) {
            return null;
        }
        $me = Tenant::member();
        if ($needs === 1 && ($me === null || $me->can('approve'))) {
            return null;
        }
        $votes = $me?->can('approve') ? [['by' => $me->uuid, 'yes' => true, 'at' => now()->toIso8601String()]] : [];
        $a = Approval::create(['type' => $type, 'title' => $title, 'reason' => $reason, 'data' => $data, 'needs' => $needs, 'votes' => $votes, 'member_id' => $me?->id]);
        Notify::staff('approve', 'অনুমোদনের অপেক্ষা', $title, '/approvals', "approval:$a->uuid");

        return ['waiting' => $a->uuid];
    }

    /** @param array<string, mixed> $d @return array<string, mixed> */
    public function vote(array $d, CarbonImmutable $at): array
    {
        $a = Approval::need($d['approval'] ?? null);
        $me = Tenant::member();
        $a->state === 'waiting' || throw new Refused('DECIDED', 'এটির সিদ্ধান্ত আগেই হয়েছে।', 'This was decided already.');
        collect($a->votes)->contains('by', $me->uuid) && throw new Refused('VOTED', 'আপনি আগেই মত দিয়েছেন। আরেকজনের অনুমোদন লাগবে।', 'You have voted already. Another person has to approve.');
        $yes = (bool) ($d['yes'] ?? false);
        $a->votes = [...($a->votes ?? []), ['by' => $me->uuid, 'yes' => $yes, 'at' => now()->toIso8601String(), 'note' => mb_substr((string) ($d['note'] ?? ''), 0, 300)]];
        Audits::note('approval.vote', $a->uuid, ['type' => $a->type, 'yes' => $yes]);
        $result = null;
        if (! $yes) {
            $a->state = 'no';
        } elseif (count($a->votes) >= $a->needs) {
            $a->state = 'yes';
            self::$by = Member::whereIn('uuid', array_column($a->votes, 'by'))->pluck('id')->all();
            try {
                $result = app(Desk::class)->do($a->type, $a->data, $at, true);
            } finally {
                self::$by = [];
            }
        }
        $a->save();

        return ['state' => $a->state, 'result' => $result];
    }
}
