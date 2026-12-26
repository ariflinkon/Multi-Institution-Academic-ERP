<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Group;
use App\Models\Institute;
use App\Models\Record;
use App\Models\Subject;
use App\Support\Modules;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** The first day is not an empty page: classes, subjects, fee heads, funds and the calendar of a kind are there. Prices are zero until the institute writes its own. */
class Starter
{
    private const PRIMARY = ['বাংলা', 'ইংরেজি', 'গণিত'];

    private const UPPER = ['বাংলা', 'ইংরেজি', 'গণিত', 'বাংলাদেশ ও বিশ্বপরিচয়', 'বিজ্ঞান', 'ধর্ম ও নৈতিক শিক্ষা'];

    private const HIGH = ['বাংলা', 'ইংরেজি', 'গণিত', 'বিজ্ঞান', 'বাংলাদেশ ও বিশ্বপরিচয়', 'ধর্ম ও নৈতিক শিক্ষা', 'তথ্য ও যোগাযোগ প্রযুক্তি'];

    /** kind => list of [kind of group, name, subjects] */
    private static function groups(string $kind): array
    {
        return match ($kind) {
            'kg' => [['class', 'প্লে', ['বাংলা', 'ইংরেজি', 'সংখ্যা', 'আঁকা ও ছড়া']], ['class', 'নার্সারি', ['বাংলা', 'ইংরেজি', 'গণিত', 'আঁকা ও ছড়া']], ['class', 'কেজি', ['বাংলা', 'ইংরেজি', 'গণিত', 'সাধারণ জ্ঞান', 'আঁকা']], ['class', 'প্রথম শ্রেণি', self::PRIMARY], ['class', 'দ্বিতীয় শ্রেণি', self::PRIMARY]],
            'school' => [['class', 'প্রথম শ্রেণি', self::PRIMARY], ['class', 'দ্বিতীয় শ্রেণি', self::PRIMARY], ['class', 'তৃতীয় শ্রেণি', self::UPPER], ['class', 'চতুর্থ শ্রেণি', self::UPPER], ['class', 'পঞ্চম শ্রেণি', self::UPPER], ['class', 'ষষ্ঠ শ্রেণি', self::HIGH], ['class', 'সপ্তম শ্রেণি', self::HIGH], ['class', 'অষ্টম শ্রেণি', self::HIGH], ['class', 'নবম শ্রেণি', self::HIGH], ['class', 'দশম শ্রেণি', self::HIGH]],
            'alia' => array_map(fn (string $n): array => ['class', $n, ['কুরআন মাজিদ', 'আকাইদ ও ফিকহ', 'আরবি', 'বাংলা', 'ইংরেজি', 'গণিত']], ['ইবতেদায়ি প্রথম', 'ইবতেদায়ি দ্বিতীয়', 'ইবতেদায়ি তৃতীয়', 'ইবতেদায়ি চতুর্থ', 'ইবতেদায়ি পঞ্চম', 'দাখিল ষষ্ঠ', 'দাখিল সপ্তম', 'দাখিল অষ্টম', 'দাখিল নবম', 'দাখিল দশম']),
            'qawmi' => [['jamat', 'মিযান', ['মিযানুস সরফ', 'নাহবেমীর', 'বাংলা', 'গণিত']], ['jamat', 'নাহবেমীর', ['নাহবেমীর', 'ইলমুস সীগাহ', 'রওযাতুল আদব']], ['jamat', 'হেদায়াতুন্নাহু', ['হেদায়াতুন্নাহু', 'মুখতাসারুল কুদূরী', 'নূরুল ইযাহ']], ['jamat', 'কাফিয়া', ['কাফিয়া', 'কানযুদ দাকায়েক', 'উসূলুশ শাশী']], ['jamat', 'শরহে বেকায়া', ['শরহে বেকায়া', 'নূরুল আনওয়ার', 'মাকামাতে হারীরী']], ['jamat', 'জালালাইন', ['জালালাইন', 'হেদায়া']], ['jamat', 'মিশকাত', ['মিশকাতুল মাসাবীহ', 'হেদায়া', 'শরহে নুখবা']], ['jamat', 'দাওরায়ে হাদিস', ['বুখারি শরীফ', 'মুসলিম শরীফ', 'তিরমিযি শরীফ', 'আবু দাউদ শরীফ', 'নাসাঈ শরীফ', 'ইবনে মাজাহ শরীফ']]],
            'hifz' => [['hifz', 'নাজেরা বিভাগ', []], ['hifz', 'হিফজ বিভাগ, দল ১', []], ['hifz', 'হিফজ শুনানি', []]],
            'noorani' => [['jamat', 'নূরানী প্রথম', ['কায়দা', 'দোয়া ও মাসআলা', 'বাংলা', 'গণিত']], ['jamat', 'নূরানী দ্বিতীয়', ['আমপারা', 'দোয়া ও মাসআলা', 'বাংলা', 'গণিত']], ['jamat', 'নূরানী তৃতীয়', ['নাজেরা', 'দোয়া ও মাসআলা', 'বাংলা', 'গণিত', 'ইংরেজি']]],
            default => [],
        };
    }

    /** Words that change with the kind. Every one can be changed in the settings. @return array<string, string> */
    public static function words(array $kinds): array
    {
        $first = Modules::families($kinds)[0] ?? 'school';

        return ['kg' => ['group' => 'শ্রেণি', 'groups' => 'শ্রেণি', 'subject' => 'বিষয়', 'teacher' => 'শিক্ষক', 'head' => 'প্রধান শিক্ষক', 'student' => 'শিশু', 'students' => 'শিশুরা'], 'school' => ['group' => 'শ্রেণি', 'groups' => 'শ্রেণি', 'subject' => 'বিষয়', 'teacher' => 'শিক্ষক', 'head' => 'প্রধান শিক্ষক', 'student' => 'শিক্ষার্থী', 'students' => 'শিক্ষার্থীরা'],
            'madrasa' => ['group' => $kinds === ['alia'] ? 'শ্রেণি' : 'জামাত', 'groups' => $kinds === ['alia'] ? 'শ্রেণি' : 'জামাত', 'subject' => 'কিতাব', 'teacher' => 'উস্তাদ', 'head' => 'মুহতামিম', 'student' => 'ছাত্র', 'students' => 'ছাত্ররা'], 'coaching' => ['group' => 'ব্যাচ', 'groups' => 'ব্যাচ', 'subject' => 'বিষয়', 'teacher' => 'শিক্ষক', 'head' => 'পরিচালক', 'student' => 'শিক্ষার্থী', 'students' => 'শিক্ষার্থীরা']][$first];
    }

    /** Called for a new institute, and again when a kind is added later. @param list<string> $kinds */
    public static function fill(Institute $i, array $kinds): void
    {
        Tenant::for($i, fn () => Tenant::change(function () use ($i, $kinds): void {
            $branch = Branch::orderBy('id')->first();
            $year = (int) today()->format('Y');
            $row = fn (string $kind, array $data, ?string $day = null) => Record::create(['kind' => $kind, 'branch_id' => null, 'day' => $day, 'data' => $data]);
            $sort = (int) Group::max('sort');
            foreach ($kinds as $kind) {
                $session = match (true) {
                    $kind === 'coaching' => null,
                    // The year of qawmi, hifz and noorani goes from Shawwal to Shaban.
                    in_array($kind, ['qawmi', 'hifz', 'noorani'], true) => self::lunar(),
                    default => ['name' => "$year", 'starts' => "$year-01-01", 'ends' => "$year-12-31", 'for' => 'সাধারণ', 'current' => true],
                };
                $kept = $session ? $row('session', $session, $session['starts']) : null;
                foreach (self::groups($kind) as [$type, $name, $subjects]) {
                    $g = Group::create(['branch_id' => $branch->id, 'kind' => $type, 'name' => $name, 'session' => $kept?->uuid, 'sort' => ++$sort, 'fees' => $kind === 'coaching' ? [] : [['head' => 'monthly', 'amount' => 0, 'every' => 'month'], ['head' => 'admission', 'amount' => 0, 'every' => 'once'], ['head' => 'session', 'amount' => 0, 'every' => 'once']]]);
                    foreach ($subjects as $n => $s) {
                        Subject::create(['group_id' => $g->id, 'name' => $s, 'sort' => $n]);
                    }
                }
            }
            if (Modules::families($kinds) !== ['coaching'] && in_array('madrasa', Modules::families($kinds), true) && ! Record::where('kind', 'fund')->exists()) {
                foreach (['যাকাত' => 'ছাত্র সহায়তা, বাজার ও রান্না, চিকিৎসা', 'লিল্লাহ ও গোরাবা' => 'ছাত্র সহায়তা, বাজার ও রান্না, চিকিৎসা, বই ও শিক্ষা উপকরণ', 'নির্মাণ' => 'নির্মাণ, মেরামত', 'এতিম' => 'ছাত্র সহায়তা, বাজার ও রান্না, চিকিৎসা, বই ও শিক্ষা উপকরণ'] as $name => $heads) {
                    $row('fund', ['name' => $name, 'heads' => $heads, 'note' => 'খাতগুলো শুধু শুরু করার জন্য। আপনাদের আলেম ও কমিটির পরামর্শে ঠিক করে নিন।', 'closed' => true]);
                }
            }
            if (in_array('coaching', $kinds, true)) {
                foreach (['কক্ষ ১', 'কক্ষ ২'] as $name) {
                    Record::where('kind', 'room')->get()->contains(fn (Record $r): bool => $r->data['name'] === $name) || $row('room', ['name' => $name, 'use' => 'ক্লাস', 'seats' => 40]);
                }
            }
            if (! Record::where('kind', 'holiday')->exists()) {
                // Only days whose date never moves. Days of the moon are announced every year, so the institute writes them itself.
                foreach (['02-21' => 'শহীদ দিবস ও আন্তর্জাতিক মাতৃভাষা দিবস', '03-26' => 'স্বাধীনতা দিবস', '04-14' => 'পহেলা বৈশাখ', '05-01' => 'মে দিবস', '12-16' => 'বিজয় দিবস'] as $d => $name) {
                    $day = "$year-$d" >= today()->format('Y-m-d') ? "$year-$d" : ($year + 1)."-$d";
                    $row('holiday', ['name' => $name, 'from' => $day, 'to' => $day, 'kind' => 'সরকারি'], $day);
                }
            }
        }));
    }

    /** Shawwal to Shaban, near enough to be put right by hand. @return array<string, mixed> */
    private static function lunar(): array
    {
        // 1 Shawwal 1447 was near 20 March 2026; a year of the moon has 354.37 days.
        $first = CarbonImmutable::parse('2026-03-20');
        $n = 0;
        while ($first->addDays((int) round(($n + 1) * 354.367))->lte(today())) {
            $n++;
        }
        $starts = $first->addDays((int) round($n * 354.367));

        return ['name' => (1447 + $n).'-'.(1448 + $n).' হিজরি', 'starts' => $starts->format('Y-m-d'), 'ends' => $starts->addDays(324)->format('Y-m-d'), 'for' => 'কিতাব', 'current' => true];
    }

    /** A short name for the address of the website. */
    public static function slug(string $name): string
    {
        $slug = Str::limit(Str::slug($name), 40, '') ?: 'institute';
        while (strlen($slug) < 4 || Institute::where('slug', $slug)->exists()) {
            $slug = Str::limit(Str::slug($name) ?: 'institute', 40, '').'-'.random_int(100, 9999);
        }

        return $slug;
    }

    /** Five signs without the ones that look alike. People type it to sign in. */
    public static function code(): string
    {
        do {
            $code = implode('', array_map(fn (): string => 'ACDEFGHJKLMNPQRTUVWXY34679'[random_int(0, 24)], range(1, 5)));
        } while (Institute::where('code', $code)->exists());

        return $code;
    }
}
