<?php

namespace App\Support;

use App\Models\Institute;

/** The parts of the product, and which kinds of institutes have them. A part that is not for a kind does not exist there: no menu, no register, no act. */
class Modules
{
    /** Kind of institute => its family. */
    public const KINDS = ['kg' => 'kg', 'school' => 'school', 'alia' => 'madrasa', 'qawmi' => 'madrasa', 'hifz' => 'madrasa', 'noorani' => 'madrasa', 'coaching' => 'coaching'];

    public const KIND_NAMES = [
        'kg' => ['কিন্ডারগার্টেন', 'Kindergarten'], 'school' => ['স্কুল', 'School'], 'alia' => ['আলিয়া মাদ্রাসা', 'Alia madrasa'], 'qawmi' => ['কওমি মাদ্রাসা', 'Qawmi madrasa'],
        'hifz' => ['হিফজ মাদ্রাসা', 'Hifz madrasa'], 'noorani' => ['নূরানী মাদ্রাসা', 'Noorani madrasa'], 'coaching' => ['কোচিং সেন্টার', 'Coaching centre'],
    ];

    private const REGULAR = ['kg', 'school', 'alia', 'qawmi', 'hifz', 'noorani'];

    private const MADRASA = ['alia', 'qawmi', 'hifz', 'noorani'];

    private const ALL_KINDS = ['kg', 'school', 'alia', 'qawmi', 'hifz', 'noorani', 'coaching'];

    /** part => [name, kinds that have it, on from the start] */
    public const ALL = [
        'admission' => ['ভর্তি', self::ALL_KINDS, true],
        'attendance' => ['হাজিরা', self::ALL_KINDS, true],
        'waqt' => ['ওয়াক্তের হাজিরা', self::MADRASA, false],
        'fees' => ['ফি ও আদায়', self::ALL_KINDS, true],
        'accounts' => ['হিসাব', self::ALL_KINDS, true],
        'store' => ['স্টক ও বিক্রি', self::ALL_KINDS, true],
        'routine' => ['রুটিন', self::REGULAR, true],
        'study' => ['পড়া ও বাড়ির কাজ', self::ALL_KINDS, true],
        'meetings' => ['অভিভাবক সভা', self::ALL_KINDS, true],
        'exams' => ['পরীক্ষা ও ফল', self::ALL_KINDS, true],
        'questions' => ['প্রশ্ন ব্যাংক', self::ALL_KINDS, true],
        'board' => ['বোর্ড ফরম পূরণ', ['school', 'alia', 'qawmi'], true],
        'kg' => ['শিশুর যত্ন', ['kg'], true],
        'hifz' => ['হিফজ', ['hifz'], true],
        'noorani' => ['নাজেরা ও নূরানী', ['hifz', 'noorani'], true],
        'kitab' => ['কিতাব বিভাগ', ['qawmi', 'alia'], true],
        'amal' => ['আমল ও আখলাক', self::MADRASA, false],
        'funds' => ['দান ও ফান্ড', self::MADRASA, true],
        'hostel' => ['আবাসিক ও মিল', ['school', 'alia', 'qawmi', 'hifz', 'noorani'], true],
        'staff' => ['শিক্ষক ও স্টাফ', self::ALL_KINDS, true],
        'talks' => ['বার্তা', self::ALL_KINDS, true],
        'surveys' => ['মতামত', self::ALL_KINDS, true],
        'safety' => ['গোপন অভিযোগ', self::ALL_KINDS, true],
        'gate' => ['দর্শনার্থী ও গেট', self::ALL_KINDS, true],
        'transport' => ['পরিবহন', self::REGULAR, false],
        'library' => ['লাইব্রেরি', ['school', 'alia', 'qawmi', 'hifz', 'noorani'], false],
        'site' => ['ওয়েবসাইট', self::ALL_KINDS, true],
        'clubs' => ['ক্লাব ও অনুষ্ঠান', self::REGULAR, false],
        'papers' => ['কাগজের মেয়াদ', self::ALL_KINDS, true],
        'batches' => ['ব্যাচ বোর্ড', ['coaching'], true],
        'leads' => ['ভর্তির খোঁজ', ['coaching'], true],
        'shares' => ['শিক্ষকের ভাগ', ['coaching'], true],
        'omr' => ['OMR', ['coaching'], true],
        'online' => ['অনলাইন পরীক্ষা', ['coaching'], true],
        'qna' => ['প্রশ্নোত্তর', ['coaching'], true],
        'targets' => ['পরীক্ষার ক্যালেন্ডার', ['coaching'], true],
        'closure' => ['কোচিং বন্ধ', ['coaching'], true],
        'extra' => ['অতিরিক্ত ক্লাস', ['school', 'alia', 'qawmi'], false],
    ];

    /** @param list<string> $kinds @return list<string> */
    public static function families(array $kinds): array
    {
        return array_values(array_unique(array_map(fn (string $k): string => self::KINDS[$k], array_values(array_intersect($kinds, array_keys(self::KINDS))))));
    }

    /** The parts this institute could have. @return list<string> */
    public static function possible(Institute $i): array
    {
        return array_keys(array_filter(self::ALL, fn (array $m): bool => array_intersect($m[1], $i->kinds) !== []));
    }

    /** The parts that are switched on. @return list<string> */
    public static function on(Institute $i): array
    {
        $own = (array) $i->setting('modules');

        return array_values(array_filter(self::possible($i), fn (string $m): bool => (bool) ($own[$m] ?? self::ALL[$m][2])));
    }

    public static function has(string $module): bool
    {
        return in_array($module, self::on(Tenant::institute()), true);
    }
}
