# START HERE: hand-over for whoever continues

State on 2026-12-26. Branch `claude/project-thread-hncv5b` (the only branch). **Nothing has been compiled, type-checked, migrated or tested yet, and nothing is live.** The owner's original request (150 features, design and safety rules) is not in this repository: ask the owner for that message and read it first.

## Done (written, never run)
- Server, Laravel 13 / PHP 8.3: `config/academy.php`, `database/migrations`, `app/Models`, `app/Support` (modules, registers in `Kinds.php`, defaults), `app/Services` (writes go through `Desk::ACTS` into `Services/Acts/*`), API + hub controllers, attendance machines, commands, `routes`, `resources/worker.js`.
- App, React 19 / Vite 8 / Capacitor 9 in `ui/`: `src/lib` (offline store, print, OMR, xlsx), `src/parts`, and all staff screens in `src/screens` listed in `shell.tsx`, except those below.

## Partly done
- `ui/src/screens/settings.tsx`: just written. Icon names (`institute`, `text`, `finger`, `bank`, `home`, `person`, `next`, `up`, `key`, `logout`) must be checked against `src/parts/icons.tsx`; the classes `.chips`, `.chip` and `.plaintext` may be missing from `app.css`. In the hifz tab `.paras` is styled for the 30-para map, not for inputs.
- The setting `student_login` is kept, but the server does not refuse a guardian's consent to a login when it is off (`Services/Acts/Home.php`).
- `deploy/`, `.env.example`, `.github/workflows`, `ui/android`: present, but text, names and the launcher icon still need checking.

## Not started
1. Screens (named exports, loaded by `shell.tsx` / `main.tsx`; the build fails without them): `website.tsx` (`Website`), `help.tsx` (`Help`), `family.tsx` (default: guardian and student app, data from `GET api/family`, see `app/Services/FamilyView.php`), `public.tsx` (default: `/s/{slug}`, `/r/`, `/v/`, `/m/`, `/c/`, see `PublicController.php`).
2. `ui/src/words/en.ts` and `ar.ts` (default export: Bangla text => translation, for every `t('…')`).
3. Tests, `docs/`, README, `composer update --lock`.
4. GeckoX-Business-Hub (nothing changed): product `geckox-academy` in `config/tools.php`, settings form, four landing pages, product entry, and several licences for one owner (`licenses` list in `app/Services/OnlineTools.php` and `Api/ToolApiController.php`; `?license=` and `?new_license=1` in `ToolController::plans()`). Follow commit `a3d2c6f` there.
5. GeckoX-License-Panel (nothing changed): product, plans and limits. Follow commit `128a924` there. Plan codes `{kg|school|madrasa|coaching}-{mobile|web|both}-{s|m|l}`.
6. Build, fix, one test run, one design check, APK, database backup, deployment, one line in the master cron list. Order: licence panel, hub, this app, then switch the product on.

## How to run
```
composer install && cp .env.example .env && php artisan key:generate   # set DB_* and ACADEMY_TOOL_SECRET
php artisan migrate && php artisan serve
cd ui && npm ci && npm run check && npm run build                       # npm run dev while working
```
Server: `deploy/configure.php` and `deploy/install.sh`. The app is meant for `geckox.net/academy`; no second cron job.

## Rules that must not be broken
- Never open or copy the screens, CSS or themes of older GeckoX products. Only admin settings and the Products card keep the GeckoX look. Database changes only add; other products stay untouched.
- A guardian sees only their own child, checked on the server; one institute never sees another; no child's photo, phone, address or birth certificate on public pages; results only by roll + secret PIN.
- Money is in paisa and append-only; receipts are cancelled, never deleted; zakat and lillah never mix; old bills never change.
- Secrets, `.env`, keystores and real children's data are never committed.

# FEATURES

Every feature of the first version, with the numbers of the request. `[~]` = code is written but has never been compiled, run or tested. `[ ]` = a needed screen is still missing (the server side is written). Nothing is `[x]` yet.


## ক. সেটআপ

- [~] 1. প্রতিষ্ঠানের ধরন বাছাই
- [~] 2. ★ ধরন অনুযায়ী রেডি সেটআপ
- [~] 3. ধরন অনুযায়ী ভাষা
- [~] 4. শিক্ষাবর্ষ
- [~] 5. বাংলা, ইংরেজি ও হিজরি তারিখ
- [~] 6. শ্রেণি, শাখা, শিফট, গ্রুপ, হাউস ও রোল
- [~] 7. ছুটির তালিকা ও শিক্ষাপঞ্জি
- [~] 8. ★ Excel ইম্পোর্ট

## খ. ভর্তি ও শিক্ষার্থী

- [ ] 9. ভর্তি ফর্ম: অফিসে, অনলাইনে, ছাপানো
- [~] 10. ভর্তি পরীক্ষা, লটারি, অপেক্ষমাণ
- [~] 11. পূর্ণ প্রোফাইল
- [ ] 12. ★ পরিবার অ্যাকাউন্ট
- [~] 13. QR আইডি কার্ড
- [~] 14. একসাথে উত্তীর্ণ
- [ ] 15. TC, প্রশংসাপত্র, প্রত্যয়ন, সনদ
- [~] 16. আচরণ ও পুরস্কার
- [~] 17. ★ ঝরে পড়ার ঝুঁকি
- [~] 18. প্রাক্তন শিক্ষার্থী

## গ. হাজিরা

- [~] 19. ★ ৩০ সেকেন্ডে হাজিরা
- [~] 20. QR স্ক্যান করে হাজিরা
- [~] 21. ZKTeco ADMS বা ফাইল
- [ ] 22. দেরি, আগে যাওয়া, ছুটির আবেদন
- [~] 23. ওয়াক্ত অনুযায়ী হাজিরা
- [~] 24. অনুপস্থিতির নোটিফিকেশন
- [~] 25. মাসিক হাজিরা খাতা প্রিন্ট

## ঘ. ফি ও বেতন

- [~] 26. ফি-র খাত
- [~] 27. মাসিক বিল একসাথে
- [~] 28. ★ শিক্ষার্থীভিত্তিক ছাড়
- [~] 29. ★ দ্রুত আদায়
- [~] 30. আলাদা মাধ্যমের এন্ট্রি
- [ ] 31. অভিভাবকের TrxID/স্লিপ যাচাই
- [ ] 32. অনলাইন পেমেন্ট
- [~] 33. ব্যাংকে জমা ও মেলানো
- [~] 34. বাকির তালিকা, তাগাদা, কিস্তির কথা
- [~] 35. ★ সম্মানজনক তাগাদা
- [~] 36. বিলম্ব ফি
- [~] 37. ★ ফি-র নিয়মের সতর্কতা
- [~] 38. বাংলা রসিদ: A4, থার্মাল, PDF, শেয়ার
- [~] 39. দিনশেষের হিসাব ও বুঝিয়ে দেওয়া

## ঙ. হিসাব

- [~] 40. আয়-ব্যয়, ভাউচার, ছবি, অনুমোদন
- [~] 41. ক্যাশ, ব্যাংক ও মোবাইল ব্যাংকিং ব্যালেন্স
- [~] 42. বাজেট ও তুলনা
- [~] 43. ব্যাংক মেলানোর বিবরণী
- [~] 44. ★ কমিটির রিপোর্ট
- [~] 45. কেনাকাটা, সম্পদ, স্টক
- [~] 46. বই, খাতা, পোশাক বিক্রি

## চ. পড়াশোনা

- [~] 47. রুটিন ও সংঘর্ষ
- [~] 48. ★ বদলি ক্লাস
- [~] 49. সিলেবাস ও পাঠ পরিকল্পনা
- [ ] 50. পড়া ও বাড়ির কাজ, ছবি, ভয়েস
- [ ] 51. বাড়ির কাজ জমা ও মন্তব্য
- [ ] 52. ডিজিটাল ডায়েরি
- [~] 53. পড়ার ফাইল ও ভিডিওর লিংক
- [~] 54. ★ দুর্বল বিষয় ও বাড়তি যত্ন
- [ ] 55. অভিভাবক সভা

## ছ. পরীক্ষা ও ফল

- [~] 56. পরীক্ষা, রুটিন, আসন, প্রবেশপত্র, হল হাজিরা
- [~] 57. নম্বরের ভাগ
- [~] 58. ★ মূল্যায়ন টেমপ্লেট
- [~] 59. ★ দ্রুত নম্বর এন্ট্রি
- [~] 60. কে নম্বর দেননি
- [~] 61. মোট, গ্রেড, মেধাক্রম, গড়
- [ ] 62. মার্কশিট
- [~] 63. ট্যাবুলেশন ও ফলাফল শিট
- [ ] 64. সময় ধরে প্রকাশ, রোল + পিন
- [~] 65. তুলনা ও গ্রাফ
- [~] 66. প্রশ্ন ব্যাংক ও প্রশ্নপত্র, সূত্র
- [~] 67. বোর্ড ফরম পূরণ

## জ. কিন্ডারগার্টেন

- [ ] 68. ★ নিরাপদ হস্তান্তর
- [~] 69. ★ নিষেধ তালিকার সতর্কতা
- [~] 70. শিশুর দিন
- [~] 71. দক্ষতার অগ্রগতি
- [ ] 72. কাজের অ্যালবাম
- [~] 73. অ্যালার্জি, অসুখ ও ওষুধ
- [ ] 74. দুর্ঘটনার রিপোর্ট

## ঝ. হিফজ, নূরানী ও কিতাব

- [~] 75. ★ সবক, সাত সবক, আমোখতা
- [~] 76. ★ ৩০ পারার মানচিত্র
- [~] 77. ভুল, আটকানো, তাজবিদ, মান
- [~] 78. ★ ২০-৩০ ছাত্রের দ্রুত এন্ট্রি
- [~] 79. ★ না শোনানো পারার সতর্কতা
- [~] 80. হিফজ শেষের অনুমান
- [~] 81. নাজেরা ও নূরানী
- [ ] 82. কিতাব বিভাগ
- [ ] 83. আমল ও আখলাক
- [~] 84. খতম, সবিনা, দস্তারবন্দি
- [ ] 85. সাপ্তাহিক হিফজ রিপোর্ট

## ঞ. দান, যাকাত ও ফান্ড

- [~] 86. ★ আলাদা ফান্ড
- [~] 87. ★ ফান্ডের নিয়ম ও ব্যালেন্স
- [~] 88. দাতা, চাঁদা, প্রতিশ্রুতি
- [~] 89. ★ আদায়কারীর মোড
- [~] 90. দানবাক্স, মাহফিল, ফসল, চামড়া
- [~] 91. দাতার বার্ষিক রিপোর্ট
- [ ] 92. স্পন্সর

## ট. আবাসিক ও খাবার

- [~] 93. ভবন, কক্ষ, সিট
- [~] 94. ★ মিল ও মেহমান
- [~] 95. বাজার, স্টোর, মিল রেট, খোরাকি
- [ ] 96. ছুটি, বের হওয়া ও ফেরা
- [~] 97. পকেট মানি
- [~] 98. অসুস্থতা ও চিকিৎসা

## ঠ. শিক্ষক ও স্টাফ

- [~] 99. প্রোফাইল ও কাগজপত্র
- [~] 100. হাজিরা, ছুটি, দেরি
- [~] 101. বেতন, ভাতা, অগ্রিম, স্লিপ
- [~] 102. সময়মতো কাজের রিপোর্ট
- [~] 103. নিয়োগের চেকলিস্ট

## ড. অভিভাবক, যোগাযোগ ও নিরাপত্তা

- [ ] 104. ★ এক অভিভাবক অ্যাপ
- [ ] 105. নোটিশ ও কে দেখেছে
- [ ] 106. শিক্ষক-অভিভাবক বার্তা
- [ ] 107. মতামত ও জরিপ
- [ ] 108. ★ গোপন অভিযোগ
- [~] 109. দর্শনার্থী ও গেট পাস

## ঢ. পরিবহন, লাইব্রেরি ও ওয়েবসাইট

- [~] 110. গাড়ি, রুট, ভাড়া, ওঠা-নামা
- [~] 111. লাইব্রেরি
- [ ] 112. ★ রেডি ওয়েবসাইট
- [~] 113. ক্লাব, খেলা, অনুষ্ঠান

## ণ. রিপোর্ট, শাখা ও সাবস্ক্রিপশন

- [~] 114. সব রিপোর্ট, PDF ও Excel
- [~] 115. ★ প্রধানের সকালের পাতা
- [~] 116. কাগজের মেয়াদের রিমাইন্ডার
- [~] 117. একাধিক শাখা ও তুলনা
- [~] 118. অনুমতি, অডিট লগ, অ্যাপ পিন, ফিঙ্গারপ্রিন্ট
- [ ] 119. তিন ভাষা, ব্যাকআপ, ডেটা ডাউনলোড, সাহায্য
- [ ] 120. ট্রায়াল, প্যাকেজ, কুপন, রেফারেল

## ত. কোচিং সেন্টার

- [~] 121. কোচিংয়ের ধরন ও একক শিক্ষকের মেনু
- [~] 122. কোর্স ও ব্যাচ
- [~] 123. ★ এক শিক্ষার্থী একাধিক ব্যাচে
- [~] 124. মাঝমাসে ভর্তি, বদল, বিরতি, ছাড়া
- [~] 125. ফি-র ধরন
- [~] 126. কোচিংয়ের ছাড় ও কুপন
- [~] 127. ★ শিক্ষকের পাওনা
- [~] 128. শিক্ষকের নিজের হিসাব
- [~] 129. ক্লাস নিশ্চিত, বাতিল, মেকআপ
- [~] 130. ★ ব্যাচের আসল লাভ
- [~] 131. ★ কক্ষ ও সময়ের বোর্ড
- [~] 132. ★ লিড
- [~] 133. ★ উৎস ও বিজ্ঞাপনের খরচ
- [~] 134. ডেমো ক্লাস
- [~] 135. রেফারেল ও পুরস্কার
- [~] 136. শিট ও নোট বিতরণ
- [~] 137. ★ ফোনে OMR
- [~] 138. ★ OMR-এ সন্দেহ হলে জিজ্ঞাসা
- [ ] 139. অনলাইন MCQ
- [~] 140. মডেল টেস্ট সিরিজ
- [~] 141. অধ্যায় ও প্রশ্নের দুর্বলতা
- [~] 142. রেকর্ড ও লাইভ ক্লাসের লিংক
- [ ] 143. ব্যাচের প্রশ্নোত্তর
- [~] 144. সাপ্তাহিক রিপোর্ট
- [ ] 145. কোচিংয়ের ওয়েবসাইট
- [ ] 146. কোর্স শেষের সনদ
- [~] 147. ব্যাচ আর্কাইভ ও আগ্রহী তালিকা
- [~] 148. ★ সরকারি নির্দেশে বন্ধ
- [ ] 149. পরীক্ষার ক্যালেন্ডার ও লক্ষ্য
- [ ] 150. ★ স্কুলের অতিরিক্ত ক্লাস
