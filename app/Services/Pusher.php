<?php

namespace App\Services;

use App\Models\Institute;
use App\Models\Login;
use App\Models\Member;
use App\Models\Push;
use App\Models\PushEnd;
use App\Support\Tenant;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends waiting notifications in small portions, called by the minute job. Browsers get them at once; the phone app fetches its own every few
 * minutes. For guardians with neither, they stay in "Messages of today" of the office.
 */
class Pusher
{
    public static function run(int $most = 150, int $seconds = 40): int
    {
        $end = microtime(true) + $seconds;
        $sent = 0;
        foreach (Push::withoutGlobalScopes()->where('state', 'waiting')->orderBy('id')->limit($most)->get()->groupBy('institute_id') as $id => $some) {
            $institute = Institute::find($id);
            if ($institute === null) {
                continue;
            }
            Tenant::for($institute, function () use ($some, $end, &$sent): void {
                $ends = PushEnd::whereIn('member_id', $some->pluck('member_id')->unique())->get()->groupBy('member_id');
                $apps = Login::where('app', true)->where('expires_at', '>', now())->whereIn('member_id', $some->pluck('member_id')->unique())->pluck('member_id')->flip();
                $people = Member::whereIn('id', $some->pluck('member_id')->unique())->get()->keyBy('id');
                foreach ($some as $p) {
                    if (microtime(true) > $end) {
                        return;
                    }
                    $quiet = in_array($p->event, (array) ($people[$p->member_id]->prefs['quiet'] ?? []), true);
                    $reached = false;
                    foreach ($quiet ? [] : ($ends[$p->member_id] ?? []) as $to) {
                        try {
                            WebPush::send($to, ['title' => $p->title, 'body' => $p->body, 'link' => $p->link, 'id' => $p->id]) ? $reached = true : $to->delete();
                        } catch (Throwable $e) {
                            Log::info('A notification did not go out: '.$e->getMessage());
                        }
                    }
                    // 'none': this person has no app and no browser that listens, so the office can share the words by hand.
                    $p->update(['state' => $reached || $quiet ? 'sent' : (isset($apps[$p->member_id]) ? 'app' : 'none')]);
                    $sent++;
                }
            });
        }

        return $sent;
    }

    /** What the phone app has not shown yet. @return list<array<string, mixed>> */
    public static function fetch(Member $m): array
    {
        $all = Push::where('member_id', $m->id)->whereIn('state', ['app', 'waiting'])->where('created_at', '>=', now()->subDays(3))->orderBy('id')->limit(20)->get();
        Push::whereKey($all->modelKeys())->update(['state' => 'sent']);

        return $all->map(fn (Push $p): array => ['id' => $p->id, 'title' => $p->title, 'body' => $p->body, 'link' => $p->link])->all();
    }
}
