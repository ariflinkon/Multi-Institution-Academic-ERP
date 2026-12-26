<?php

namespace App\Console\Commands;

use App\Models\Exam;
use App\Models\Institute;
use App\Models\Message;
use App\Models\Record;
use App\Models\Student;
use App\Services\Acts\Exams;
use App\Services\Messenger;
use App\Services\Notify;
use App\Services\Pusher;
use App\Support\Money;
use App\Support\Platform;
use App\Support\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/** Every minute: results whose time has come, notifications in portions, and the automatic channels when a super admin has switched one on. */
class SendMessages extends Command
{
    protected $signature = 'academy:messages';

    protected $description = 'Publishes results on time and sends what waits';

    public function handle(Messenger $messenger): int
    {
        Cache::put('schedule:seen', time(), 86400);                 // academy:check looks at it
        foreach (Exam::withoutGlobalScopes()->where('state', '!=', 'published')->whereNotNull('publish_at')->where('publish_at', '<=', now())->limit(5)->get() as $exam) {
            Tenant::for(Institute::findOrFail($exam->institute_id), fn () => Tenant::change(fn () => Exams::out(Exam::findOrFail($exam->id))));
        }
        if (now()->minute % 5 === 0) {
            $this->lateBack();
        }
        Pusher::run();
        if (collect(Platform::channels())->except('share')->contains(fn (array $channel): bool => $channel['mode'] !== 'off')) {
            $messenger->deliver(Message::withoutGlobalScopes()->where('state', 'queued')->orderBy('created_at')->limit(50)->get());
        }

        return self::SUCCESS;
    }

    /** A student who went out and did not come back in time: the guardian and the house are told once. */
    private function lateBack(): void
    {
        foreach (Record::withoutGlobalScopes()->where('kind', 'outing')->where('state', 'out')->where('is_active', true)->where('created_at', '>=', now()->subDays(40))->get()->groupBy('institute_id') as $id => $out) {
            Tenant::for(Institute::findOrFail($id), function () use ($out): void {
                foreach ($out as $r) {
                    $due = Carbon::parse($r->data['due'], config('app.timezone'));
                    if ($due->isFuture() || ! ($s = Student::find($r->student_id))) {
                        continue;
                    }
                    $when = Money::day($due).', '.Money::digits($due->format('H:i'));
                    Notify::family($s, 'late_back', 'এখনো ফেরেনি', ['when' => $when], '/child/'.$s->uuid, "lateback:$r->uuid");
                    Notify::staff('late_back', 'এখনো ফেরেনি', "$s->name, ফেরার কথা ছিল $when", '/records/outing', "lateback:$r->uuid", 'hostel');
                }
            });
        }
    }
}
