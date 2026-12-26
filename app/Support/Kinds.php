<?php

namespace App\Support;

use App\Models\Member;

/**
 * The registers: everything an institute writes down that needs no table of its own. A field is "name*:label:type:choices", with * for one that must be filled.
 * The app draws lists and forms from the same words, so a register is described once.
 */
class Kinds
{
    /** kind => [name, part, who reads, who writes, days kept on a device (null: all), what a guardian may (null, see, write), fields] */
    private const ALL = [
        // ---------------------------------------------------------------- set-up
        'session' => ['শিক্ষাবর্ষ', null, '*', 'settings', null, null, 'name*:নাম:text|starts*:শুরু:date|ends*:শেষ:date|for:কোন বিভাগের:choice:সব,সাধারণ,হিফজ,কিতাব,নূরানী,কোচিং|current:এখন চলছে:yes'],
        'room' => ['কক্ষ', null, '*', 'settings,hostel', null, null, 'name*:নাম বা নম্বর:text|building:ভবন:text|use:কী কাজে:choice:ক্লাস,আবাসিক,হল,ল্যাব,অফিস|seats:আসন:int|cost:প্রতি ক্লাসে খরচ:money'],
        'course' => ['কোর্স', 'batches', '*', 'settings', null, 'see', 'name*:কোর্সের নাম:text|type*:ধরন:choice:একাডেমিক,ভর্তি পরীক্ষা,চাকরি,ভাষা,দক্ষতা,নিজের ব্যাচ|fee:ফি:money|months:মেয়াদ (মাস):int|about:বিবরণ:long|public:ওয়েবসাইটে দেখাবে:yes'],
        'holiday' => ['ছুটির দিন', null, '*', 'settings', null, 'see', 'name*:কারণ:text|from*:শুরু:date|to*:শেষ:date|kind:ধরন:choice:সরকারি,প্রতিষ্ঠানের,পরীক্ষা,অনুষ্ঠান'],
        // ---------------------------------------------------------------- admission and students
        'applicant' => ['ভর্তির আবেদন', 'admission', 'students', 'students', 400, null, 'name*:শিক্ষার্থীর নাম:text|name_en:নাম (ইংরেজি):text|born_on:জন্ম তারিখ:date|gender:ছেলে না মেয়ে:choice:ছেলে,মেয়ে|guardian*:অভিভাবকের নাম:text|phone*:মোবাইল:phone|address:ঠিকানা:text|group:কোথায় ভর্তি:group|before:আগের প্রতিষ্ঠান:text|test_on:পরীক্ষার তারিখ:date|score:পরীক্ষার নম্বর:num|luck:লটারির ক্রম:int|source:কোথা থেকে জেনেছে:text|note:নোট:long'],
        'behave' => ['আচরণ ও পুরস্কার', 'admission', 'students,teach', 'students,teach', 400, 'see', 'student*:শিক্ষার্থী:student|type*:ধরন:choice:ভালো কাজ,পুরস্কার,সতর্কতা,ঘটনা|title*:কী হয়েছে:text|note:বিস্তারিত:long'],
        'care' => ['বাড়তি যত্ন', 'exams', 'teach', 'teach', 400, 'see', 'student*:শিক্ষার্থী:student|subject*:বিষয়:text|why:কারণ:text|plan*:কী করা হবে:long|until:কত তারিখ পর্যন্ত:date|result:ফল কী হলো:long'],
        'leave' => ['ছুটির আবেদন', 'attendance', 'attend', 'attend', 120, 'write', 'student*:শিক্ষার্থী:student|from*:শুরু:date|to*:শেষ:date|why*:কারণ:text'],
        'promise' => ['পরিশোধের কথা', 'fees', 'fees', 'fees', 200, null, 'student*:শিক্ষার্থী:student|on*:কবে দেবেন:date|amount:কত টাকা:money|parts:কত কিস্তিতে:int|note:কী কথা হলো:long'],
        // ---------------------------------------------------------------- money
        'claim' => ['অভিভাবকের জমা', 'fees', 'fees', 'fees', 120, 'write', 'student*:শিক্ষার্থী:student|amount*:টাকা:money|method*:মাধ্যম:choice:বিকাশ,নগদ অ্যাপ,রকেট,ব্যাংক|trx:TrxID বা স্লিপ নম্বর:text|file:স্লিপের ছবি:file|note:নোট:text'],
        'budget' => ['বাজেট', 'accounts', 'money', 'money', null, null, 'year*:বছর:int|head*:খাত:text|side*:আয় না ব্যয়:choice:আয়,ব্যয়|amount*:টাকা:money'],
        'bankline' => ['ব্যাংকের বিবরণীর লাইন', 'accounts', 'money', 'money', 400, null, 'account*:হিসাব:text|day*:তারিখ:date|amount*:টাকা (তোলা হলে বিয়োগ):money|note:বিবরণ:text|entry:খাতার যে এন্ট্রির সাথে মিলেছে:text'],
        'asset' => ['সম্পদ', 'store', 'store', 'store', null, null, 'name*:নাম:text|qty:সংখ্যা:int|place:কোথায় আছে:text|bought_on:কেনার তারিখ:date|price:দাম:money|seller:কার কাছ থেকে:text|condition:অবস্থা:choice:ভালো,মেরামত দরকার,নষ্ট|note:নোট:text'],
        'good' => ['স্টকের জিনিস', 'store', 'store,fees,hostel', 'store', null, null, 'name*:নাম:text|type*:ধরন:choice:বই ও খাতা,পোশাক,শিট ও নোট,রান্নাঘর,অন্যান্য|unit*:একক:text|price:বিক্রির দাম:money|low:কত হলে জানাবে:num'],
        'coupon' => ['কুপন', 'fees', 'fees', 'approve', null, null, 'code*:কোড:text|kind*:ছাড়ের ধরন:choice:শতাংশ,টাকা|value*:কত:num|until:শেষ তারিখ:date|most:সর্বোচ্চ কতবার:int'],
        // ---------------------------------------------------------------- lessons
        'slot' => ['রুটিন', 'routine', '*', 'settings', null, 'see', 'group*:শ্রেণি:group|subject:বিষয়:text|member:শিক্ষক:member|room:কক্ষ:record.room|weekday*:বার:choice:0,1,2,3,4,5,6|from*:শুরু:time|to*:শেষ:time'],
        'cover' => ['বদলি ক্লাস', 'routine', 'teach', 'settings', 60, null, 'day*:তারিখ:date|slot*:ক্লাস:record.slot|member*:যিনি নেবেন:member'],
        'plan' => ['সিলেবাস ও পাঠ পরিকল্পনা', 'study', 'teach', 'teach', null, 'see', 'group*:শ্রেণি বা ব্যাচ:group|subject*:বিষয়:text|chapter*:অধ্যায়:text|topics:কী কী পড়ানো হবে:long|by:কবে শেষ হবে:date|percent:কত শতাংশ শেষ:int'],
        'material' => ['পড়ার ফাইল ও লিংক', 'study', 'teach', 'teach', 400, 'see', 'group*:শ্রেণি বা ব্যাচ:group|title*:শিরোনাম:text|subject:বিষয়:text|type*:ধরন:choice:ফাইল,ভিডিও,লাইভ ক্লাস|link:লিংক:link|file:ফাইল:file|at:লাইভের সময়:datetime'],
        'handin' => ['জমা দেওয়া বাড়ির কাজ', 'study', 'teach', 'teach', 60, 'write', 'student*:শিক্ষার্থী:student|lesson*:কোন কাজ:text|text:উত্তর:long|file:ছবি:file|remark:শিক্ষকের মন্তব্য:long|stars:মান:stars'],
        'meeting' => ['অভিভাবক সভা', 'meetings', 'teach', 'notice', 200, 'see', 'title*:বিষয়:text|day*:তারিখ:date|from*:শুরু:time|to*:শেষ:time|minutes*:প্রতি জনে কত মিনিট:int|members:যে শিক্ষকেরা থাকবেন:members|place:কোথায়:text'],
        'booking' => ['সভার সময়', 'meetings', 'teach', 'teach', 200, 'write', 'meeting*:সভা:record.meeting|student*:শিক্ষার্থী:student|member*:শিক্ষক:member|time*:সময়:time|came:এসেছেন:yes|note:আলোচনার নোট:long'],
        'question' => ['প্রশ্ন', 'questions', 'teach', 'teach', null, null, 'subject*:বিষয়:text|chapter:অধ্যায়:text|level:শ্রেণি বা স্তর:text|type*:ধরন:choice:MCQ,সংক্ষিপ্ত,রচনামূলক,সৃজনশীল|text*:প্রশ্ন:math|a:ক:math|b:খ:math|c:গ:math|d:ঘ:math|answer:সঠিক উত্তর:choice:ক,খ,গ,ঘ|explain:ব্যাখ্যা:math|marks:নম্বর:num'],
        'boardform' => ['বোর্ড ফরম পূরণ', 'board', 'exams', 'exams', null, 'see', 'student*:শিক্ষার্থী:student|exam*:পরীক্ষা:text|reg:রেজিস্ট্রেশন নম্বর:text|roll:রোল:text|subjects:বিষয়:text|fee:ফি:money|done:ফরম পূরণ হয়েছে:yes'],
        // ---------------------------------------------------------------- small children
        'pickup' => ['যারা নিতে পারবেন', 'kg', 'gate,teach', 'gate', null, 'write', 'student*:শিশু:student|name*:নাম:text|relation*:সম্পর্ক:text|phone*:মোবাইল:phone|file:ছবি:file'],
        'blocked' => ['নিতে নিষেধ', 'kg', 'blocked', 'blocked', null, null, 'student*:শিশু:student|name*:নাম:text|relation:সম্পর্ক:text|file:ছবি:file|why:কারণ:long'],
        'handover' => ['হস্তান্তর', 'kg', 'gate,teach', 'gate', 60, 'see', 'student*:শিশু:student|person*:কে নিলেন:text|relation:সম্পর্ক:text|how*:কীভাবে:choice:তালিকার মানুষ,এককালীন পিন,ফিরিয়ে দেওয়া হয়েছে|note:নোট:text'],
        'childday' => ['শিশুর দিন', 'kg', 'teach', 'teach', 60, 'see', 'student*:শিশু:student|food:খাওয়া:choice:সব খেয়েছে,কিছু খেয়েছে,খায়নি|sleep:ঘুম (মিনিট):int|mood:মেজাজ:choice:হাসিখুশি,শান্ত,কান্নাকাটি,অসুস্থ মনে হয়েছে|toilet:টয়লেট:int|note:ছোট নোট:long'],
        'skill' => ['দক্ষতার অগ্রগতি', 'kg', 'teach', 'teach', 400, 'see', 'student*:শিশু:student|area*:দক্ষতা:choice:ভাষা,সংখ্যা,আঁকা,মেলামেশা,নিজের কাজ|stars*:তারকা:stars|note:মন্তব্য:long'],
        'artwork' => ['কাজের অ্যালবাম', 'kg', 'teach', 'teach', 400, 'see', 'student*:শিশু:student|title*:শিরোনাম:text|file*:ছবি:file'],
        'medicine' => ['ওষুধ', 'kg', 'teach,gate', 'teach', 120, 'write', 'student*:শিশু:student|name*:ওষুধের নাম:text|dose*:কতটুকু:text|times*:কখন:text|until*:কত তারিখ পর্যন্ত:date|given:দেওয়ার রেকর্ড:rows'],
        'accident' => ['ছোট দুর্ঘটনা', 'kg', 'teach', 'teach', 400, 'see', 'student*:শিশু:student|what*:কী হয়েছে:long|place:কোথায়:text|time:কখন:time|did*:কী করা হয়েছে:long'],
        // ---------------------------------------------------------------- madrasa
        'reading' => ['নাজেরা ও নূরানী', 'noorani', 'hifz', 'hifz', 200, 'see', 'student*:ছাত্র:student|topic*:কী পড়ছে:choice:কায়দা,আমপারা,নাজেরা,দোয়া,মাসআলা,হাতের লেখা|upto*:কত দূর:text|percent:কত শতাংশ:int|quality:মান:choice:ভালো,মধ্যম,দুর্বল|note:নোট:text'],
        'amal' => ['আমল ও আখলাক', 'amal', 'hifz', 'hifz', 60, 'see', 'student*:ছাত্র:student|salah:নামাজ:choice:৫ ওয়াক্ত জামাতে,কিছু জামাতে,কাযা হয়েছে|amal:আমল:text|akhlaq:আখলাক:choice:উত্তম,ভালো,যত্ন দরকার|note:নোট:long'],
        'ceremony' => ['খতম, সবিনা ও দস্তারবন্দি', 'hifz', 'hifz', 'hifz', null, 'see', 'type*:ধরন:choice:হিফজ পরীক্ষা,খতম,সবিনা,দস্তারবন্দি|day*:তারিখ:date|place:কোথায়:text|students*:ছাত্ররা:students|note:নোট:long'],
        'fund' => ['ফান্ড', 'funds', '*', 'approve', null, null, 'name*:নাম:text|heads*:যে খাতে খরচ করা যাবে (কমা দিয়ে):long|note:নিয়ম:long|closed:শুধু নিজের খাতে থাকবে:yes'],
        'donor' => ['দাতা', 'funds', 'donate', 'donate', null, null, 'name*:নাম:text|phone:মোবাইল:phone|address:ঠিকানা:text|monthly:মাসিক চাঁদা:money|fund:কোন ফান্ডে:fund|since:কবে থেকে:date|hidden:নাম গোপন থাকবে:yes'],
        'pledge' => ['প্রতিশ্রুতি', 'funds', 'donate', 'donate', null, null, 'donor*:দাতা:record.donor|amount*:টাকা:money|fund*:ফান্ড:fund|on:কবে দেবেন:date|note:নোট:text'],
        'sponsor' => ['স্পন্সর', 'funds', 'donate', 'donate', null, 'see', 'donor*:দাতা:record.donor|student*:ছাত্র:student|monthly*:মাসে কত:money|fund*:ফান্ড:fund|from*:কবে থেকে:date'],
        // ---------------------------------------------------------------- living there
        'bed' => ['সিট', 'hostel', 'hostel', 'hostel', null, 'see', 'student*:শিক্ষার্থী:student|room*:কক্ষ:record.room|bed*:সিট নম্বর:text|from*:কবে থেকে:date|to:কবে পর্যন্ত:date'],
        'guestmeal' => ['মেহমানের খাবার', 'hostel', 'hostel', 'hostel', 90, null, 'day*:তারিখ:date|meal*:কোন বেলা:choice:সকাল,দুপুর,রাত|count*:কতজন:int|who:কারা:text'],
        'outing' => ['বের হওয়া ও ফেরা', 'hostel', 'hostel,gate', 'hostel,gate', 120, 'write', 'student*:শিক্ষার্থী:student|out*:কখন বের হবে:datetime|due*:কখন ফিরবে:datetime|why*:কারণ:text|with:কার সাথে:text|back:ফিরেছে:datetime'],
        'sick' => ['অসুস্থতা ও চিকিৎসা', 'hostel', 'hostel,teach', 'hostel', 400, 'see', 'student*:শিক্ষার্থী:student|what*:কী হয়েছে:text|did*:কী চিকিৎসা হলো:long|doctor:ডাক্তার:text|cost:খরচ:money'],
        // ---------------------------------------------------------------- staff
        'staffleave' => ['স্টাফের ছুটি', 'staff', 'own.staff', '*', 400, null, 'member*:কার:member|type*:ধরন:choice:নৈমিত্তিক,অসুস্থতা,মাতৃত্ব,বিনা বেতন,অন্যান্য|from*:শুরু:date|to*:শেষ:date|why*:কারণ:text'],
        'contract' => ['শিক্ষকের চুক্তি', 'shares', 'own.staff', 'staff', null, null, 'member*:শিক্ষক:member|group:ব্যাচ (খালি মানে সব ব্যাচ):group|type*:হিসাবের ধরন:choice:আয়ের শতাংশ,ক্লাস প্রতি,শিক্ষার্থী প্রতি,মাসিক বেতন|rate*:হার (শতাংশ বা টাকা):num|basis:কিসের ওপর:choice:আদায় হওয়া টাকা,মোট বিল|from*:কবে থেকে:date'],
        'payslip' => ['বেতন স্লিপ', 'staff', 'own.staff', 'none', 400, null, 'member*:কার:member|month*:মাস:text'],
        'letter' => ['স্টাফের কাগজ', 'staff', 'staff', 'staff', null, null, 'member*:কার:member|name*:কাগজের নাম:text|file:ছবি:file|ends:মেয়াদ:date'],
        // ---------------------------------------------------------------- people outside
        'notice' => ['নোটিশ', null, '*', 'notice', 120, 'see', 'title*:শিরোনাম:text|body*:লেখা:long|to*:কারা দেখবে:audience|file:ছবি:file|site:ওয়েবসাইটেও দেখাবে:yes'],
        'survey' => ['মতামত ও জরিপ', 'surveys', 'notice', 'notice', 200, 'see', 'title*:বিষয়:text|questions*:প্রশ্ন (প্রতি লাইনে একটি):long|kind*:উত্তরের ধরন:choice:১ থেকে ৫ তারকা,হ্যাঁ বা না,লিখে জানাবে|until:শেষ তারিখ:date'],
        'visitor' => ['দর্শনার্থী', 'gate', 'gate', 'gate', 60, null, 'name*:নাম:text|phone:মোবাইল:phone|whom*:কার কাছে:text|why*:কারণ:text|came*:ঢুকেছেন:datetime|left:বের হয়েছেন:datetime|pass:পাস নম্বর:text'],
        'vehicle' => ['গাড়ি', 'transport', 'transport', 'transport', null, null, 'name*:গাড়ির নাম:text|plate:নম্বর:text|seats:আসন:int|driver:চালক:member|papers:কাগজের মেয়াদ:date'],
        'route' => ['রুট', 'transport', 'transport', 'transport', null, 'see', 'name*:রুটের নাম:text|vehicle:গাড়ি:record.vehicle|stops*:স্টপেজ, সময় ও ভাড়া:stops'],
        'rider' => ['গাড়ির যাত্রী', 'transport', 'transport', 'transport', null, 'see', 'student*:শিক্ষার্থী:student|route*:রুট:record.route|stop*:স্টপেজ:text|fare*:মাসিক ভাড়া:money|from*:কবে থেকে:date'],
        'book' => ['বই', 'library', 'library', 'library', null, null, 'title*:বইয়ের নাম:text|author:লেখক:text|code*:নম্বর:text|copies*:কত কপি:int|shelf:তাক:text'],
        'loan' => ['বই দেওয়া-নেওয়া', 'library', 'library', 'library', 400, 'see', 'book*:বই:record.book|student*:কে নিল:student|out*:কবে নিল:date|due*:কবে ফেরত:date|back:ফেরত দিয়েছে:date|fine:জরিমানা:money'],
        'club' => ['ক্লাব', 'clubs', 'teach', 'teach', null, 'see', 'name*:নাম:text|member:দায়িত্বে:member|when:কবে বসে:text|students:সদস্য:students'],
        'event' => ['অনুষ্ঠান ও খেলা', 'clubs', 'teach', 'teach', 400, 'see', 'name*:নাম:text|day*:তারিখ:date|place:কোথায়:text|note:বিবরণ:long|winners:বিজয়ী:long'],
        'gallery' => ['ওয়েবসাইটের ছবি', 'site', 'site', 'site', null, null, 'title*:শিরোনাম:text|file*:ছবি (শিক্ষার্থীর মুখ থাকলে লিখিত সম্মতি লাগবে):file|students:ছবিতে যে শিক্ষার্থীরা আছে:students'],
        'success' => ['সাফল্যের তালিকা', 'site', 'site', 'site', null, null, 'student*:শিক্ষার্থী (ফল প্রকাশের সম্মতি আছে এমন):student|text*:কী অর্জন:text|year*:বছর:int'],
        'permit' => ['প্রতিষ্ঠানের কাগজ', 'papers', 'settings', 'settings', null, null, 'name*:কাগজের নাম:text|number:নম্বর:text|ends*:মেয়াদ শেষ:date|before*:কত দিন আগে জানাবে:int|file:ছবি:file'],
        // ---------------------------------------------------------------- coaching
        'lead' => ['ভর্তির খোঁজ', 'leads', 'leads', 'leads', 400, null, 'name*:নাম:text|phone*:মোবাইল:phone|course:কোন কোর্স:record.course|level:কোন শ্রেণি:text|source*:কোথা থেকে জেনেছে:choice:Facebook,পোস্টার,রেফারেল,ওয়েবসাইট,সরাসরি এসেছে,অন্যান্য|next:পরের ফোন কবে:date|log:কথা:rows'],
        'adspend' => ['বিজ্ঞাপনের খরচ', 'leads', 'leads', 'leads', null, null, 'source*:কোথায়:choice:Facebook,পোস্টার,রেফারেল,ওয়েবসাইট,সরাসরি এসেছে,অন্যান্য|month*:মাস:month|amount*:টাকা:money|group:কোন ব্যাচের জন্য:group'],
        'demo' => ['ডেমো ক্লাস', 'leads', 'leads,teach', 'leads', 200, null, 'lead*:কে:record.lead|group:কোন ব্যাচে:group|day*:তারিখ:date|time:সময়:time|note:কেমন লাগল:text'],
        'referral' => ['রেফারেল', 'leads', 'leads', 'leads', null, null, 'student*:যে এনেছে:student|friend*:যে ভর্তি হলো:student|reward:পুরস্কার:money|given:দেওয়া হয়েছে:yes'],
        'handout' => ['শিট বিতরণ', 'batches', 'teach,store', 'teach,store', 400, 'see', 'group*:ব্যাচ:group|good*:শিট বা নোট:record.good|day*:তারিখ:date|got:যারা পেয়েছে:students'],
        'examdate' => ['পরীক্ষার ক্যালেন্ডার', 'targets', '*', 'teach', null, 'see', 'name*:পরীক্ষা:text|apply:আবেদনের শেষ দিন:date|admit:প্রবেশপত্র:date|day:পরীক্ষার দিন:date|link:লিংক:link|note:নোট:text'],
        'target' => ['নিজের লক্ষ্য', 'targets', 'teach', 'teach', null, 'write', 'student*:শিক্ষার্থী:student|exam*:পরীক্ষা:record.examdate|goal*:লক্ষ্য:text'],
        'interest' => ['পরের কোর্সে আগ্রহী', 'batches', 'leads', 'leads', null, null, 'name*:নাম:text|phone*:মোবাইল:phone|course:কোর্স:record.course|note:নোট:text'],
        'closure' => ['কোচিং বন্ধের আদেশ', 'closure', 'settings', 'none', null, null, 'from*:শুরু:date|to*:শেষ:date|why*:কারণ:text'],
        'extraask' => ['অতিরিক্ত ক্লাসের আবেদন', 'extra', 'students', 'students', 400, 'write', 'student*:শিক্ষার্থী:student|subjects*:কোন বিষয়:text|text*:অভিভাবকের আবেদন:long|area:এলাকা:choice:মহানগর,জেলা,উপজেলা ও অন্য এলাকা'],
    ];

    /** Steps a record of a kind goes through. The first one counts for a new record. */
    public const STATES = [
        'applicant' => ['new' => 'নতুন', 'test' => 'পরীক্ষা দেবে', 'waiting' => 'অপেক্ষমাণ', 'chosen' => 'নির্বাচিত', 'accepted' => 'ভর্তি হয়েছে', 'refused' => 'নেওয়া হয়নি'],
        'leave' => ['waiting' => 'অপেক্ষায়', 'yes' => 'মঞ্জুর', 'no' => 'নামঞ্জুর'], 'staffleave' => ['waiting' => 'অপেক্ষায়', 'yes' => 'মঞ্জুর', 'no' => 'নামঞ্জুর'],
        'claim' => ['waiting' => 'যাচাই বাকি', 'yes' => 'রসিদ হয়েছে', 'no' => 'মেলেনি'], 'pickup' => ['waiting' => 'যাচাই বাকি', 'yes' => 'অনুমোদিত', 'no' => 'বাতিল'],
        'medicine' => ['waiting' => 'অভিভাবকের অনুমতি নেই', 'yes' => 'অনুমতি আছে', 'done' => 'শেষ'], 'accident' => ['new' => 'অভিভাবক দেখেননি', 'seen' => 'অভিভাবক জেনেছেন'],
        'outing' => ['waiting' => 'অনুমতির অপেক্ষা', 'yes' => 'অনুমতি আছে', 'out' => 'বাইরে', 'back' => 'ফিরেছে', 'no' => 'অনুমতি নেই'], 'pledge' => ['open' => 'বাকি', 'done' => 'দিয়েছেন'],
        'sponsor' => ['waiting' => 'পরিচয় গোপন', 'yes' => 'অভিভাবকের অনুমতি আছে'], 'lead' => ['new' => 'নতুন', 'talking' => 'কথা চলছে', 'demo' => 'ডেমো ক্লাস', 'in' => 'ভর্তি হয়েছে', 'lost' => 'হয়নি'],
        'demo' => ['booked' => 'বুক করা', 'came' => 'এসেছিল', 'missed' => 'আসেনি'], 'handin' => ['new' => 'দেখা বাকি', 'seen' => 'দেখা হয়েছে'], 'booking' => ['booked' => 'বুক করা', 'done' => 'শেষ'],
        'payslip' => ['made' => 'দেওয়া বাকি', 'paid' => 'পরিশোধিত'], 'extraask' => ['waiting' => 'অপেক্ষায়', 'yes' => 'গৃহীত', 'no' => 'নেওয়া হয়নি'],
    ];

    /** Steps only the decision of somebody with this right leads to. */
    public const DECIDES = ['leave' => 'attend', 'staffleave' => 'staff', 'pickup' => 'gate', 'extraask' => 'students'];

    /** @return list<array{name: string, need: bool, label: string, type: string, options: list<string>}> */
    public static function fields(string $kind): array
    {
        return array_map(function (string $f): array {
            [$name, $label, $type, $options] = explode(':', $f, 4) + [3 => ''];

            return ['name' => rtrim($name, '*'), 'need' => str_ends_with($name, '*'), 'label' => $label, 'type' => $type, 'options' => $options === '' ? [] : explode(',', $options)];
        }, explode('|', self::ALL[$kind][6]));
    }

    public static function is(string $kind): bool
    {
        return isset(self::ALL[$kind]) && (self::ALL[$kind][1] === null || Modules::has(self::ALL[$kind][1]));
    }

    public static function name(string $kind): string
    {
        return self::ALL[$kind][0];
    }

    public static function days(string $kind): ?int
    {
        return self::ALL[$kind][4];
    }

    /** null, see or write */
    public static function guardian(string $kind): ?string
    {
        return self::ALL[$kind][5];
    }

    private static function may(Member $m, string $who): bool
    {
        if ($who === '*') {
            return $m->isStaff();
        }
        $who = str_starts_with($who, 'own.') ? substr($who, 4) : $who;

        return $who !== 'none' && collect(explode(',', $who))->contains(fn (string $right): bool => $m->can($right));
    }

    public static function mayRead(Member $m, string $kind): bool
    {
        return self::is($kind) && self::may($m, self::ALL[$kind][2]);
    }

    /** Somebody may read only what is about them. */
    public static function readsOwn(string $kind): bool
    {
        return str_starts_with(self::ALL[$kind][2], 'own.');
    }

    public static function mayWrite(Member $m, string $kind): bool
    {
        return self::is($kind) && self::may($m, self::ALL[$kind][3]);
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_keys(self::ALL);
    }

    /** For the app: the registers this person sees. @return array<string, mixed> */
    public static function forApp(Member $m): array
    {
        $all = [];
        foreach (self::ALL as $kind => $k) {
            if (self::mayRead($m, $kind) || self::mayWrite($m, $kind) || (! $m->isStaff() && self::is($kind) && $k[5] !== null)) {
                $all[$kind] = ['name' => $k[0], 'module' => $k[1], 'write' => $m->isStaff() ? self::mayWrite($m, $kind) : $k[5] === 'write', 'fields' => self::fields($kind), 'states' => self::STATES[$kind] ?? null];
            }
        }

        return $all;
    }
}
