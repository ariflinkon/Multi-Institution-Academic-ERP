<?php

namespace App\Console\Commands;

use App\Models\Audit;
use App\Models\Charge;
use App\Models\Institute;
use App\Models\Login;
use App\Models\Push;
use App\Models\Record;
use App\Models\Student;
use App\Services\Billing;
use App\Services\Book;
use App\Services\Notify;
use App\Services\Reports;
use App\Services\Shares;
use App\Support\Modules;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Once a night, one institute after the other: small fees for late months, salaries of the month, reminders, and old notes that nobody needs. */
class Night extends Command
{
    protected $signature = 'academy:night';

    protected $description = 'The work of the night for every institute';

    public function handle(Reports $reports): int
    {
        foreach (Institute::lazyById(50) as $institute) {
            if (! $institute->isRunning()) {
                continue;
            }
            // One institute with a problem does not stop the others.
            try {
                Tenant::for($institute, fn () => Tenant::change(fn () => $this->one($institute, $reports)));
            } catch (Throwable $e) {
                Log::error("The night of institute $institute->id failed: ".$e->getMessage());
            }
        }
        Login::withoutGlobalScopes()->where('expires_at', '<', now())->delete();
        Push::withoutGlobalScopes()->where('created_at', '<', now()->subDays(90))->delete();
        DB::table('ops')->where('created_at', '<', now()->subDays(120))->delete();
        Audit::withoutGlobalScopes()->where('created_at', '<', now()->subYears(3))->delete();

        return self::SUCCESS;
    }

    private function one(Institute $i, Reports $reports): void
    {
        Billing::late();
        $today = today();
        if (Modules::has('shares') && $today->day === 1) {
            Shares::run($today->subMonth()->format('Y-m'));
        }
        // Three days before the last day, and again a week after it: only to the guardian, and not more often.
        if (Modules::has('fees')) {
            foreach (Charge::whereIn('due_on', [$today->addDays(3)->format('Y-m-d'), $today->subDays(7)->format('Y-m-d')])->get()->groupBy('student_id') as $id => $bills) {
                $due = $bills->sum(fn (Charge $c): int => Book::due($c));
                $s = Student::find($id);
                $due > 0 && $s && Notify::family($s, 'due', 'ফি-র কথা', ['months' => $bills->pluck('label')->implode(', '), 'amount' => Money::taka($due)], '/fees', "due:$s->uuid:".$today->format('Y-m-d'), true);
            }
        }
        foreach ($reports->permits() as $p) {
            Notify::staff('paper', 'কাগজের মেয়াদ', $p['name'].' এর মেয়াদ '.Money::day(Carbon::parse($p['ends'])).' পর্যন্ত।', '/records/permit', "permit:{$p['name']}:".$today->format('Y-W'), 'settings');
        }
        foreach (Record::where('kind', 'loan')->where('is_active', true)->where('data->due', $today->subDay()->format('Y-m-d'))->get() as $r) {
            if (blank($r->data['back'] ?? null) && ($s = Student::find($r->student_id))) {
                Notify::family($s, 'notice', 'বই ফেরত', ['title' => 'লাইব্রেরির বই', 'body' => $s->name.' এর কাছে থাকা বইটি ফেরত দেওয়ার তারিখ পার হয়েছে।'], '/child/'.$s->uuid, "loan:$r->uuid");
            }
        }
    }
}
