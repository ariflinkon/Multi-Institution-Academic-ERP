<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Conflict;
use App\Models\Enrolment;
use App\Models\Entry;
use App\Models\Exam;
use App\Models\Group;
use App\Models\Member;
use App\Models\Paper;
use App\Models\Receipt;
use App\Models\Record;
use App\Models\Result;
use App\Models\Student;
use App\Services\Book;
use App\Services\FamilyView;
use App\Services\Feed;
use App\Services\Hifz;
use App\Services\Reports;
use App\Services\Shares;
use App\Support\Modules;
use App\Support\Tenant;
use Tests\TestCase;

/** The main ways of work from the first step to the last, with made-up names only. */
class FlowTest extends TestCase
{
    private function member(string $uuid): Member
    {
        return Member::where('uuid', $uuid)->firstOrFail();
    }

    private function on(string $student, string $group): Enrolment
    {
        return Enrolment::where('student_id', Student::byUuid($student)->id)->where('group_id', Group::byUuid($group)->id)->firstOrFail();
    }

    private function school(): array
    {
        $i = $this->open(['school']);
        $g = $this->act('group.save', ['uuid' => self::id(), 'kind' => 'class', 'name' => 'পরীক্ষামূলক শ্রেণি', 'fees' => [['head' => 'monthly', 'amount' => 50000, 'every' => 'month']], 'subjects' => [['uuid' => self::id(), 'name' => 'বাংলা'], ['uuid' => self::id(), 'name' => 'গণিত']]])['group'];

        return [$i, $g];
    }

    public function test_a_school_from_admission_to_what_is_still_owed(): void
    {
        [$i, $g] = $this->school();
        $s = $this->student('করিম নমুনা', '01711111111', [['group' => $g, 'roll' => 1, 'joined_on' => now()->startOfMonth()->format('Y-m-d')]]);
        $e = $this->on($s, $g);
        $this->act('sheet.mark', ['uuid' => self::id(), 'group' => $g, 'day' => today()->subDay()->format('Y-m-d'), 'marks' => []]); // everybody came
        $this->act('sheet.mark', ['uuid' => self::id(), 'group' => $g, 'day' => today()->format('Y-m-d'), 'marks' => [$e->uuid => ['A']]]);
        $this->act('sheet.mark', ['uuid' => self::id(), 'group' => $g, 'day' => today()->format('Y-m-d'), 'marks' => [$e->uuid => ['P']]]);

        $this->act('fee.discount', ['enrolment' => $e->uuid, 'head' => 'monthly', 'kind' => 'percent', 'value' => 20, 'reason' => 'ভাইবোন', 'from' => now()->startOfMonth()->format('Y-m-d')]);
        $month = now()->format('Y-m');
        $this->act('fee.run', ['group' => $g, 'month' => $month]);
        $this->act('fee.run', ['group' => $g, 'month' => $month]);
        $all = Charge::where('student_id', Student::byUuid($s)->id)->where('head', 'monthly')->where('period', 'like', "$month%")->get();
        $this->assertCount(1, $all, 'one month is charged once');
        $c = $all[0];
        $this->assertSame(40000, Book::due($c));

        $r = $this->act('receipt.take', ['uuid' => self::id(), 'account' => 'cash', 'lines' => [['charge' => $c->uuid, 'amount' => 15000]]]);
        $this->assertNotEmpty($r['no']);
        $this->assertSame(25000, Book::due($c->refresh()));

        // A new price leaves the bill that is written alone.
        $this->act('group.save', ['uuid' => $g, 'kind' => 'class', 'name' => 'পরীক্ষামূলক শ্রেণি', 'fees' => [['head' => 'monthly', 'amount' => 90000, 'every' => 'month']]]);
        $this->act('fee.run', ['group' => $g, 'month' => $month]);
        $this->assertSame(50000, $c->refresh()->amount);

        // Cancelling writes against it. Nothing is deleted.
        $this->act('receipt.cancel', ['uuid' => self::id(), 'receipt' => Receipt::first()->uuid, 'reason' => 'ভুল টাকা']);
        $this->assertSame(40000, Book::due($c->refresh()));
        $this->assertSame(2, Receipt::count());
        $this->assertSame(0, (int) Entry::where('kind', 'fee')->sum('amount'));
        $this->expectException(\Throwable::class);
        Receipt::query()->toBase()->delete();
    }

    public function test_marks_become_a_result_that_only_the_own_guardian_sees(): void
    {
        [$i, $g] = $this->school();
        $a = $this->student('করিম নমুনা', '01711111111', [['group' => $g, 'roll' => 1]]);
        $b = $this->student('রহিম নমুনা', '01722222222', [['group' => $g, 'roll' => 2]]);
        $bands = [[80, 'A+', 5], [70, 'A', 4], [33, 'D', 1], [0, 'F', 0]];
        $x = $this->act('exam.save', ['uuid' => self::id(), 'name' => 'বার্ষিক পরীক্ষা', 'kind' => 'term', 'papers' => true, 'data' => ['grading' => ['template' => 'gpa5', 'way' => 'gpa', 'bands' => $bands], 'groups' => [$g], 'parts' => [['id' => 'w', 'name' => 'লিখিত', 'full' => 100, 'pass' => 33]]]]);
        $papers = Paper::all();
        $this->assertCount(2, $papers);
        $exam = Exam::first();
        [$ea, $eb] = [$this->on($a, $g), $this->on($b, $g)];
        foreach ($papers as $p) {
            $this->refused('MARK', 'paper.marks', ['paper' => $p->uuid, 'marks' => [$ea->uuid => ['parts' => ['w' => 101]]]]);
            $this->act('paper.marks', ['paper' => $p->uuid, 'marks' => [$ea->uuid => ['parts' => ['w' => 85]], $eb->uuid => ['parts' => ['w' => 20]]]]);
        }
        $this->act('exam.calc', ['exam' => $exam->uuid, 'group' => $g]);
        $ra = Result::where('student_id', Student::byUuid($a)->id)->first();
        $this->assertSame('A+', $ra->grade);
        $this->assertSame('F', Result::where('student_id', Student::byUuid($b)->id)->first()->grade);
        $guardian = Member::where('role', 'guardian')->where('phone', '01711111111')->first();
        $this->as($i, $guardian);
        $this->assertSame([], FamilyView::all($guardian)['children'][0]['results'], 'nothing before it is published');

        $this->as($i, fn () => Member::where('role', 'owner')->first());
        $this->act('exam.publish', ['exam' => $exam->uuid, 'sure' => true]);
        $this->refused('LOCKED', 'paper.marks', ['paper' => $papers[0]->uuid, 'marks' => [$ea->uuid => ['parts' => ['w' => 90]]]]);

        $this->getJson('api/family', $this->key($i, $guardian))->assertStatus(403)->assertJsonPath('error.code', 'NEW_PIN');
        $this->as($i, $guardian);
        $guardian->forceFill(['pin_first' => false])->save();
        $key = $this->key($i, $guardian);
        $home = $this->getJson('api/family', $key)->assertOk()->json();
        $this->assertSame(['করিম নমুনা'], array_column($home['children'], 'name'));
        $this->assertCount(1, $home['children'][0]['results']);
        $this->assertStringNotContainsString('রহিম', json_encode($home, JSON_UNESCAPED_UNICODE));
        $this->getJson("api/student/$b", $key)->assertStatus(403);
        $this->getJson('api/feed?since=0', $key)->assertStatus(403);

        // The open page: roll and PIN, and no name of a child.
        $this->as($i, fn () => Member::where('role', 'owner')->first());
        $this->act('institute.save', ['settings' => ['site' => ['on' => true, 'result' => true]]]);
        $site = $this->getJson("api/public/site/$i->slug")->assertOk()->getContent();
        $this->assertStringNotContainsString('01711111111', $site);
        $this->assertStringNotContainsString('\u0995\u09b0\u09bf\u09ae', $site);
        $ask = ['exam' => $exam->uuid, 'group' => $g, 'roll' => 1];
        $this->postJson("api/public/result/$i->slug", $ask + ['pin' => $ra->pin === '000000' ? '111111' : '000000'], ['X-Academy' => '1'])->assertStatus(404);
        $this->postJson("api/public/result/$i->slug", $ask + ['pin' => $ra->pin], ['X-Academy' => '1'])->assertOk()->assertJsonPath('result.grade', 'A+');
    }

    public function test_one_institute_never_gets_the_data_of_another(): void
    {
        [$i, $g] = $this->school();
        $s = $this->student('করিম নমুনা', '01711111111', [['group' => $g]]);
        $other = $this->open(['coaching'], 'অন্য কোচিং');
        $this->assertNull(Student::byUuid($s));
        $owner = Member::where('role', 'owner')->first();
        $key = $this->key($other, $owner);
        $this->getJson("api/student/$s", $key)->assertStatus(404);
        $this->assertStringNotContainsString($s, $this->getJson('api/feed?since=0', $key)->assertOk()->getContent());
    }

    public function test_hifz_lines_become_a_map_and_a_week(): void
    {
        $this->open(['hifz']);
        $g = Group::where('kind', 'hifz')->first()?->uuid ?? $this->act('group.save', ['uuid' => self::id(), 'kind' => 'hifz', 'name' => 'হিফজ দল'])['group'];
        $s = $this->student('হাসান নমুনা', '01733333333', [['group' => $g]]);
        $this->act('recite.save', ['day' => today()->format('Y-m-d'), 'lines' => [['uuid' => self::id(), 'student' => $s, 'kind' => 'sabaq', 'para' => 30, 'from' => 1, 'to' => 4, 'quality' => 'good'], ['uuid' => self::id(), 'student' => $s, 'kind' => 'old', 'para' => 1, 'from' => 1, 'to' => 21, 'mistakes' => 3, 'quality' => 'weak']]]);
        $map = Hifz::map(Student::byUuid($s));
        $this->assertCount(30, $map['paras']);
        $this->assertSame(4, $map['paras'][29]['have']);
        $this->assertSame('weak', $map['paras'][0]['quality']);
        $this->assertStringContainsString('৪', Hifz::week(Student::byUuid($s)));
    }

    public function test_a_coaching_centre_from_the_first_call_to_the_profit_of_a_batch(): void
    {
        $this->open(['coaching']);
        $t = self::id();
        $this->act('member.save', ['uuid' => $t, 'role' => 'teacher', 'name' => 'নমুনা শিক্ষক', 'phone' => '01744444444']);
        $start = now()->startOfMonth()->format('Y-m-d');
        $batch = fn (string $name): string => $this->act('group.save', ['uuid' => self::id(), 'kind' => 'batch', 'name' => $name, 'teacher' => $t, 'seats' => 40, 'starts_on' => $start, 'fees' => [['head' => 'monthly', 'amount' => 100000, 'every' => 'month']]])['group'];
        [$one, $two] = [$batch('সকাল'), $batch('বিকাল')];
        $contract = fn (int $rate, string $from) => $this->act('record.save', ['uuid' => self::id(), 'kind' => 'contract', 'data' => ['member' => $t, 'type' => 'আয়ের শতাংশ', 'rate' => $rate, 'basis' => 'আদায় হওয়া টাকা', 'from' => $from]]);
        $contract(50, $start);

        $lead = self::id();
        $this->act('record.save', ['uuid' => $lead, 'kind' => 'lead', 'data' => ['name' => 'সুমন নমুনা', 'phone' => '01755555555', 'source' => 'Facebook']]);
        $this->act('record.save', ['uuid' => self::id(), 'kind' => 'demo', 'state' => 'came', 'data' => ['lead' => $lead, 'group' => $one, 'day' => today()->format('Y-m-d')]]);
        $s = $this->student('সুমন নমুনা', '01755555555', [['group' => $one, 'joined_on' => $start], ['group' => $two, 'joined_on' => $start]], ['lead' => $lead]);
        $this->assertSame('in', Record::byUuid($lead)->state);
        foreach ([$one, $two] as $g) {
            $this->act('fee.run', ['group' => $g, 'month' => now()->format('Y-m')]);
        }
        $bill = fn (string $g): Charge => Charge::where('group_id', Group::byUuid($g)->id)->where('head', 'monthly')->firstOrFail();
        // One receipt for both batches; the second one in parts.
        $this->act('receipt.take', ['uuid' => self::id(), 'account' => 'cash', 'lines' => [['charge' => $bill($one)->uuid, 'amount' => 100000], ['charge' => $bill($two)->uuid, 'amount' => 40000]]]);
        $this->assertSame(1, Receipt::count());
        $this->assertSame(60000, Book::due($bill($two)));
        $teacher = $this->member($t);
        $this->assertSame(70000, Shares::balance($teacher));

        // Another agreement does not touch what was earned before.
        $contract(10, today()->addDay()->format('Y-m-d'));
        $this->assertSame(70000, Shares::balance($teacher));

        $this->act('receipt.refund', ['uuid' => self::id(), 'charge' => $bill($one)->uuid, 'amount' => 20000, 'account' => 'cash', 'reason' => 'ক্লাস কম হয়েছে']);
        $this->assertSame(60000, Shares::balance($teacher), 'half of what went back');

        $before = $bill($two)->toArray();
        $this->act('enrol.leave', ['enrolment' => $this->on($s, $one)->uuid, 'on' => today()->format('Y-m-d'), 'why' => 'সময় মেলে না']);
        $this->assertSame('active', $this->on($s, $two)->state);
        $this->assertSame($before, $bill($two)->toArray());
        $this->assertSame(60000, Book::due($bill($two)));

        $r = app(Reports::class)->make('profit', ['from' => $start, 'to' => today()->format('Y-m-d')]);
        $this->assertNotEmpty($r['rows']);
    }

    public function test_zakat_stays_apart(): void
    {
        $this->open(['qawmi']);
        $zakat = Record::where('kind', 'fund')->get()->first(fn (Record $r): bool => str_contains($r->data['name'], 'যাকাত'))->uuid;
        $this->act('donation.take', ['uuid' => self::id(), 'name' => 'নমুনা দাতা', 'fund' => $zakat, 'amount' => 500000, 'account' => 'cash']);
        $this->act('donation.take', ['uuid' => self::id(), 'name' => 'নমুনা দাতা', 'fund' => 'general', 'amount' => 100000, 'account' => 'cash']);
        $this->assertSame([500000, 100000], [Book::fund($zakat), Book::fund('general')]);
        $r = $this->act('fund.move', ['uuid' => self::id(), 'from' => $zakat, 'to' => 'general', 'account' => 'cash', 'amount' => 1000, 'reason' => 'ভুল ফান্ডে লেখা হয়েছিল']);
        $this->assertArrayHasKey('waiting', $r, 'two people have to agree');
        $this->assertSame(500000, Book::fund($zakat));
    }

    public function test_a_stranger_does_not_get_the_child(): void
    {
        $i = $this->open(['kg']);
        $g = Group::where('kind', 'class')->first()->uuid;
        $s = $this->student('টুনি নমুনা', '01766666666', [['group' => $g]]);
        $this->assertFalse($this->act('pickup.out', ['uuid' => self::id(), 'student' => $s, 'person' => 'অচেনা লোক'])['given']);
        $this->as($i, fn () => Member::where('role', 'guardian')->first());
        $pin = $this->act('home.pin', ['student' => $s])['pin'];
        $this->as($i, fn () => Member::where('role', 'owner')->first());
        $this->assertTrue($this->act('pickup.out', ['uuid' => self::id(), 'student' => $s, 'person' => 'চাচা', 'pin' => (string) $pin])['given']);
        $this->assertFalse($this->act('pickup.out', ['uuid' => self::id(), 'student' => $s, 'person' => 'চাচা', 'pin' => (string) $pin])['given'], 'a PIN works once');
    }

    public function test_what_was_done_without_internet_comes_once_and_clashes_are_shown(): void
    {
        [$i, $g] = $this->school();
        $s = $this->student('করিম নমুনা', '01711111111', [['group' => $g, 'joined_on' => now()->startOfMonth()->format('Y-m-d')]]);
        $this->act('fee.run', ['group' => $g, 'month' => now()->format('Y-m')]);
        $c = Charge::where('head', 'monthly')->first();
        $key = $this->key($i, $this->as($i, fn () => Member::where('role', 'owner')->first()));
        $take = fn (): array => ['uuid' => self::id(), 'type' => 'receipt.take', 'offline' => true, 'at' => now()->toIso8601String(), 'data' => ['uuid' => self::id(), 'account' => 'cash', 'lines' => [['charge' => $c->uuid, 'amount' => 50000]]]];
        [$a, $b] = [$take(), $take()];
        $this->postJson('api/acts', ['acts' => [$a]], $key)->assertOk()->assertJsonPath('done.0.ok', true);
        $this->postJson('api/acts', ['acts' => [$a]], $key)->assertOk();
        $this->postJson('api/acts', ['acts' => [$b]], $key)->assertOk();
        $this->as($i);
        $this->assertSame(1, Conflict::count());
        // Both phones really took money: neither receipt is lost, and somebody decides what happens to the second.
        $this->assertSame(2, Receipt::count());
        $this->assertSame(0, Book::due($c->refresh()));
    }

    public function test_every_kind_has_only_its_own_parts(): void
    {
        $has = fn (array $kinds): array => Modules::on($this->open($kinds));
        $this->assertEmpty(array_intersect($has(['coaching']), ['hifz', 'hostel', 'funds', 'kg', 'noorani']));
        $this->assertEmpty(array_intersect($has(['hifz']), ['leads', 'batches', 'shares', 'kg', 'omr']));
        $this->assertEmpty(array_intersect($has(['school']), ['leads', 'hifz', 'kg', 'funds']));
        $this->assertEmpty(array_intersect($has(['kg']), ['leads', 'hifz', 'hostel', 'funds']));
        $this->assertContains('kg', Modules::on(Tenant::institute()));
        foreach (['school', 'coaching'] as $kind) {
            $this->open([$kind]);
            $this->assertNotEmpty((new Feed)->page(0, null));
        }
        foreach (Reports::ALL as $name => $x) {
            Modules::has($x[2] ?? 'fees') && ! in_array('exam', $x[3], true) && $this->assertIsArray(app(Reports::class)->make($name, ['from' => today()->startOfMonth()->format('Y-m-d'), 'to' => today()->format('Y-m-d'), 'month' => today()->format('Y-m'), 'year' => today()->format('Y'), 'account' => 'cash']), $name);
        }
    }

    public function test_letters_change_and_an_unknown_font_does_not(): void
    {
        $i = $this->open(['school']);
        $this->act('institute.save', ['settings' => ['look' => ['body' => 'mina', 'heading' => 'galada', 'size' => 'l']]]);
        $this->refused('FONT', 'institute.save', ['settings' => ['look' => ['body' => 'galada']]]);
        $this->getJson('api/door', $this->key($i, Member::where('role', 'owner')->first()))->assertOk()->assertJsonPath('me.letters.body', 'mina')->assertJsonPath('me.size', 'l');
    }
}
