<?php

namespace App\Support;

use App\Models\Institute;

/** What every institute and the product start with. Government and board rules change, so each number here can be changed: by a super admin (RULES) or by the institute (settings). */
class Defaults
{
    /** Kept in the admin of geckox.net, page Settings. */
    public const RULES = [
        'support_whatsapp' => null, 'help_video' => null, 'warn_days' => 7, 'referral_percent' => 10,
        'kind_kg' => true, 'kind_school' => true, 'kind_madrasa' => true, 'kind_coaching' => true,
        'readmission_words' => 'পুনঃভর্তি,পুনর্ভর্তি,পুন:ভর্তি,re-admission,readmission',
        'readmission_text' => 'একই প্রতিষ্ঠানে উত্তীর্ণ শিক্ষার্থীর কাছ থেকে প্রতি বছর পুনঃভর্তি ফি নেওয়ার বিষয়ে সরকারি নিষেধাজ্ঞা থাকতে পারে। সর্বশেষ নীতিমালা দেখে নিন। সেশন চার্জ আলাদা খাতে রাখুন।',
        'teacher_text' => 'শিক্ষা প্রতিষ্ঠানে কর্মরত শিক্ষকের কোচিংয়ে পড়ানোর বিষয়ে সরকারি নীতিমালা আছে। যোগ করার আগে সর্বশেষ নীতিমালা দেখে নিন।',
        'extra_most' => 40, 'extra_classes' => 12, 'extra_metro' => 300, 'extra_district' => 200, 'extra_other' => 150, 'extra_teacher' => 90,
    ];

    /** Accounts money can be in. Banks get their own names in the settings. */
    public const ACCOUNTS = ['cash' => 'নগদ টাকা', 'bkash' => 'বিকাশ', 'nagad' => 'নগদ অ্যাপ', 'rocket' => 'রকেট', 'card' => 'কার্ড'];

    public const FEE_HEADS = [
        'admission' => 'ভর্তি ফি', 'monthly' => 'মাসিক বেতন', 'session' => 'সেশন চার্জ', 'exam' => 'পরীক্ষার ফি', 'book' => 'বই ও খাতা', 'dress' => 'পোশাক', 'transport' => 'পরিবহন',
        'food' => 'খোরাকি', 'hostel' => 'আবাসিক', 'course' => 'কোর্স ফি', 'class' => 'ক্লাস ধরে ফি', 'board' => 'বোর্ড ফরম পূরণ', 'extra' => 'অতিরিক্ত ক্লাস', 'late' => 'বিলম্ব ফি', 'fine' => 'জরিমানা', 'other' => 'অন্যান্য',
    ];

    public const SPEND_HEADS = ['বেতন ও ভাতা', 'ভাড়া', 'বিদ্যুৎ, গ্যাস ও পানি', 'ইন্টারনেট ও ফোন', 'বই ও শিক্ষা উপকরণ', 'ছাপা ও স্টেশনারি', 'মেরামত', 'আসবাব', 'যাতায়াত', 'আপ্যায়ন', 'বাজার ও রান্না', 'চিকিৎসা', 'বিজ্ঞাপন', 'অনুষ্ঠান', 'ছাত্র সহায়তা', 'নির্মাণ', 'কর ও ফি', 'অন্যান্য'];

    /** @return array<string, mixed> */
    public static function settings(Institute $i): array
    {
        $family = $i->families()[0] ?? 'school';

        return [
            'modules' => [], 'words' => [], 'language' => 'bn', 'hijri_shift' => 0, 'weekend' => [5], 'look' => [], 'solo' => false,
            'banks' => [], 'spend_heads' => self::SPEND_HEADS, 'fee_heads' => self::FEE_HEADS, 'area' => 'district',
            'due_day' => 10, 'late_fee' => 0, 'late_most' => 0, 'bank_only' => false, 'voucher_limit' => 0, 'discount_limit' => 0, 'refund_days' => 15,
            'discounts' => ['ভাইবোন', 'এতিম', 'গরিব', 'মেধাবী', 'শিক্ষকের সন্তান', 'অন্যান্য'],
            'month_by' => 'calendar', 'grading' => self::grading($family), 'show_place' => true, 'mark_design' => 'classic', 'card_design' => 'board',
            'present_needed' => 0, 'risk_days' => 3, 'risk_months' => 2,
            'talk_from' => '08:00', 'talk_to' => '20:00', 'waqts' => ['fajr', 'zuhr', 'asr', 'maghrib', 'isha'], 'late_after' => '09:15', 'staff_late_after' => '09:00',
            'mushaf' => ['name' => '১৫ লাইনের মুসহাফ', 'pages' => array_merge([21], array_fill(0, 28, 20), [23])],
            'hifz_words' => ['sabaq' => 'সবক', 'seven' => 'সাত সবক', 'old' => 'আমোখতা'], 'para_days' => 15,
            'meals' => ['b' => 'সকাল', 'l' => 'দুপুর', 'd' => 'রাত'], 'meal_weight' => ['b' => 0.5, 'l' => 1, 'd' => 1], 'meal_rate' => 0,
            'complaint_to' => [], 'devices' => [], 'texts' => [], 'student_login' => false, 'receipt_note' => '', 'signatures' => ['প্রধান'],
            'site' => ['on' => false, 'about' => '', 'head_word' => '', 'admission' => true, 'result' => true, 'map' => '', 'facebook' => '', 'youtube' => ''],
            'referred_by' => null, 'coupons' => [], 'extra' => [],
        ];
    }

    /** Qawmi limits and the new structure of class 6 to 9 are not guessed: the institute fills them in. @return array<string, mixed> */
    private static function grading(string $family): array
    {
        return ['kg' => ['template' => 'primary12'], 'school' => ['template' => 'gpa5'], 'madrasa' => ['template' => 'gpa5'], 'coaching' => ['template' => 'marks']][$family];
    }

    /** The words of messages. {name} and the like are filled in. */
    public const TEXTS = [
        'absent' => 'আসসালামু আলাইকুম। {name} আজ {day} অনুপস্থিত। কারণ জানা থাকলে অ্যাপে বা ফোনে জানান। {institute} {phone}',
        'due' => 'সম্মানিত অভিভাবক, {name}-এর {months} বাবদ {amount} বাকি আছে। সুবিধামতো পরিশোধ করলে কৃতজ্ঞ থাকব। কোনো অসুবিধা থাকলে জানাবেন। {institute} {phone}',
        'paid' => '{name}-এর {amount} পাওয়া গেছে। রসিদ নম্বর {no}। ধন্যবাদ। {institute}',
        'result' => '{name}-এর {exam} এর ফল প্রকাশ হয়েছে। {result} {institute}',
        'closed' => '{day} প্রতিষ্ঠান বন্ধ থাকবে। কারণ: {why}। {institute}',
        'notice' => '{title}। {body} {institute}',
        'hifz' => '{name}-এর এই সপ্তাহের হিফজ: {report} {institute}',
        'weekly' => '{name}-এর এই সপ্তাহের খবর: {report} {institute}',
        'lead' => 'আসসালামু আলাইকুম। {name}, {course} কোর্সে ভর্তির বিষয়ে কথা বলতে চাই। কখন ফোন করলে সুবিধা হয়? {institute} {phone}',
        'donation' => 'আসসালামু আলাইকুম। {name}, আপনার {amount} দান পেয়েছি। রসিদ {no}। আল্লাহ কবুল করুন। {institute}',
        'pledge' => 'আসসালামু আলাইকুম। {name}, আপনার প্রতিশ্রুত {amount} এর কথা মনে করিয়ে দিচ্ছি। {institute} {phone}',
        'late_back' => '{name} এখনো ফেরেনি। ফেরার কথা ছিল {when}। {institute} {phone}',
        'pin' => '{institute} অ্যাপে ঢোকার তথ্য। কোড: {code}, নম্বর: {login}, প্রথম পিন: {pin}। প্রথমবার ঢুকে পিন বদলাতে হবে।',
    ];
}
