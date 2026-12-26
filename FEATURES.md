# START HERE: hand-over for whoever continues

State on 2026-12-27. Branch `claude/project-thread-hncv5b`. **Server and app are complete and were walked through in a browser with made-up data: every menu, tab, form and report of the four kinds, the guardian and teacher apps and the open website.** `vendor/bin/phpunit` (main ways of work) and `npm test` in `ui/` (OMR reader) pass. The owner's original request is the long message with features 1-150; every number below follows it.

## Done
- Server, Laravel 13 / PHP 8.3: `config/academy.php`, `database/migrations`, `app/Models`, `app/Support` (modules, registers in `Kinds.php`, defaults), `app/Services` (writes go through `Desk::ACTS` into `Services/Acts/*`), API + hub controllers, attendance machines, commands, `routes`, `resources/worker.js`.
- App, React 19 / Vite 8 / Capacitor 9 in `ui/`: `src/lib` (offline store, print, OMR, xlsx), `src/parts`, `src/screens`.
- GeckoX-License-Panel 2.19.0, branch `claude/project-thread-hncv5b`: the product and 36 plans.
- GeckoX-Business-Hub, branch `claude/project-thread-hncv5b`: product, prices, four landing pages, settings form, several licences for one owner.

## Languages
Bangla, English and Arabic are complete. `ui/src/words/en.ts` and `ar.ts` have the Bangla text as the key, for every `t('…')` and the labels the server sends; `pieces.ts` has the parts of texts the server puts together. `npm test` names every text that is missing, so a new `t('…')` needs a line in both. What an institute writes itself (names, classes, texts of messages) stays as written. Messages to guardians are sent in Bangla and can be changed under Settings.

## Not finished
It is live since 2026-12-27, see `docs/deploy.md`. Only the signed Android build is open: it needs the keystore of the owner.

## How to run
```
composer install && cp .env.example .env && php artisan key:generate   # set DB_* and ACADEMY_TOOL_SECRET
php artisan migrate && php artisan serve
cd ui && npm ci && npm run check && npm run build                       # npm run dev while working
```
After a change in `ui/` commit `public/build` too: the server has no Node.

## Rules that must not be broken
- Never open or copy the screens, CSS or themes of older GeckoX products. Only admin settings and the Products card keep the GeckoX look. Database changes only add; other products stay untouched.
- A guardian sees only their own child, checked on the server; one institute never sees another; no child's photo, phone, address or birth certificate on public pages; results only by roll + secret PIN.
- Money is in paisa and append-only; receipts are cancelled, never deleted; zakat and lillah never mix; old bills never change.
- Secrets, `.env`, keystores and real children's data are never committed.

# FEATURES

Every feature of the first version, with the numbers of the request. `[x]` = written and opened in the app. `[ ]` = a part is still missing.


## ক. সেটআপ

- [x] 1. প্রতিষ্ঠানের ধরন বাছাই
- [x] 2. ★ ধরন অনুযায়ী রেডি সেটআপ
- [x] 3. ধরন অনুযায়ী ভাষা
- [x] 4. শিক্ষাবর্ষ
- [x] 5. বাংলা, ইংরেজি ও হিজরি তারিখ
- [x] 6. শ্রেণি, শাখা, শিফট, গ্রুপ, হাউস ও রোল
- [x] 7. ছুটির তালিকা ও শিক্ষাপঞ্জি
- [x] 8. ★ Excel ইম্পোর্ট

## খ. ভর্তি ও শিক্ষার্থী

- [x] 9. ভর্তি ফর্ম: অফিসে, অনলাইনে, ছাপানো
- [x] 10. ভর্তি পরীক্ষা, লটারি, অপেক্ষমাণ
- [x] 11. পূর্ণ প্রোফাইল
- [x] 12. ★ পরিবার অ্যাকাউন্ট
- [x] 13. QR আইডি কার্ড
- [x] 14. একসাথে উত্তীর্ণ
- [x] 15. TC, প্রশংসাপত্র, প্রত্যয়ন, সনদ
- [x] 16. আচরণ ও পুরস্কার
- [x] 17. ★ ঝরে পড়ার ঝুঁকি
- [x] 18. প্রাক্তন শিক্ষার্থী

## গ. হাজিরা

- [x] 19. ★ ৩০ সেকেন্ডে হাজিরা
- [x] 20. QR স্ক্যান করে হাজিরা
- [x] 21. ZKTeco ADMS বা ফাইল
- [x] 22. দেরি, আগে যাওয়া, ছুটির আবেদন
- [x] 23. ওয়াক্ত অনুযায়ী হাজিরা
- [x] 24. অনুপস্থিতির নোটিফিকেশন
- [x] 25. মাসিক হাজিরা খাতা প্রিন্ট

## ঘ. ফি ও বেতন

- [x] 26. ফি-র খাত
- [x] 27. মাসিক বিল একসাথে
- [x] 28. ★ শিক্ষার্থীভিত্তিক ছাড়
- [x] 29. ★ দ্রুত আদায়
- [x] 30. আলাদা মাধ্যমের এন্ট্রি
- [x] 31. অভিভাবকের TrxID/স্লিপ যাচাই
- [x] 32. অনলাইন পেমেন্ট
- [x] 33. ব্যাংকে জমা ও মেলানো
- [x] 34. বাকির তালিকা, তাগাদা, কিস্তির কথা
- [x] 35. ★ সম্মানজনক তাগাদা
- [x] 36. বিলম্ব ফি
- [x] 37. ★ ফি-র নিয়মের সতর্কতা
- [x] 38. বাংলা রসিদ: A4, থার্মাল, PDF, শেয়ার
- [x] 39. দিনশেষের হিসাব ও বুঝিয়ে দেওয়া

## ঙ. হিসাব

- [x] 40. আয়-ব্যয়, ভাউচার, ছবি, অনুমোদন
- [x] 41. ক্যাশ, ব্যাংক ও মোবাইল ব্যাংকিং ব্যালেন্স
- [x] 42. বাজেট ও তুলনা
- [x] 43. ব্যাংক মেলানোর বিবরণী
- [x] 44. ★ কমিটির রিপোর্ট
- [x] 45. কেনাকাটা, সম্পদ, স্টক
- [x] 46. বই, খাতা, পোশাক বিক্রি

## চ. পড়াশোনা

- [x] 47. রুটিন ও সংঘর্ষ
- [x] 48. ★ বদলি ক্লাস
- [x] 49. সিলেবাস ও পাঠ পরিকল্পনা
- [x] 50. পড়া ও বাড়ির কাজ, ছবি, ভয়েস
- [x] 51. বাড়ির কাজ জমা ও মন্তব্য
- [x] 52. ডিজিটাল ডায়েরি
- [x] 53. পড়ার ফাইল ও ভিডিওর লিংক
- [x] 54. ★ দুর্বল বিষয় ও বাড়তি যত্ন
- [x] 55. অভিভাবক সভা

## ছ. পরীক্ষা ও ফল

- [x] 56. পরীক্ষা, রুটিন, আসন, প্রবেশপত্র, হল হাজিরা
- [x] 57. নম্বরের ভাগ
- [x] 58. ★ মূল্যায়ন টেমপ্লেট
- [x] 59. ★ দ্রুত নম্বর এন্ট্রি
- [x] 60. কে নম্বর দেননি
- [x] 61. মোট, গ্রেড, মেধাক্রম, গড়
- [x] 62. মার্কশিট
- [x] 63. ট্যাবুলেশন ও ফলাফল শিট
- [x] 64. সময় ধরে প্রকাশ, রোল + পিন
- [x] 65. তুলনা ও গ্রাফ
- [x] 66. প্রশ্ন ব্যাংক ও প্রশ্নপত্র, সূত্র
- [x] 67. বোর্ড ফরম পূরণ

## জ. কিন্ডারগার্টেন

- [x] 68. ★ নিরাপদ হস্তান্তর
- [x] 69. ★ নিষেধ তালিকার সতর্কতা
- [x] 70. শিশুর দিন
- [x] 71. দক্ষতার অগ্রগতি
- [x] 72. কাজের অ্যালবাম
- [x] 73. অ্যালার্জি, অসুখ ও ওষুধ
- [x] 74. দুর্ঘটনার রিপোর্ট

## ঝ. হিফজ, নূরানী ও কিতাব

- [x] 75. ★ সবক, সাত সবক, আমোখতা
- [x] 76. ★ ৩০ পারার মানচিত্র
- [x] 77. ভুল, আটকানো, তাজবিদ, মান
- [x] 78. ★ ২০-৩০ ছাত্রের দ্রুত এন্ট্রি
- [x] 79. ★ না শোনানো পারার সতর্কতা
- [x] 80. হিফজ শেষের অনুমান
- [x] 81. নাজেরা ও নূরানী
- [x] 82. কিতাব বিভাগ
- [x] 83. আমল ও আখলাক
- [x] 84. খতম, সবিনা, দস্তারবন্দি
- [x] 85. সাপ্তাহিক হিফজ রিপোর্ট

## ঞ. দান, যাকাত ও ফান্ড

- [x] 86. ★ আলাদা ফান্ড
- [x] 87. ★ ফান্ডের নিয়ম ও ব্যালেন্স
- [x] 88. দাতা, চাঁদা, প্রতিশ্রুতি
- [x] 89. ★ আদায়কারীর মোড
- [x] 90. দানবাক্স, মাহফিল, ফসল, চামড়া
- [x] 91. দাতার বার্ষিক রিপোর্ট
- [x] 92. স্পন্সর

## ট. আবাসিক ও খাবার

- [x] 93. ভবন, কক্ষ, সিট
- [x] 94. ★ মিল ও মেহমান
- [x] 95. বাজার, স্টোর, মিল রেট, খোরাকি
- [x] 96. ছুটি, বের হওয়া ও ফেরা
- [x] 97. পকেট মানি
- [x] 98. অসুস্থতা ও চিকিৎসা

## ঠ. শিক্ষক ও স্টাফ

- [x] 99. প্রোফাইল ও কাগজপত্র
- [x] 100. হাজিরা, ছুটি, দেরি
- [x] 101. বেতন, ভাতা, অগ্রিম, স্লিপ
- [x] 102. সময়মতো কাজের রিপোর্ট
- [x] 103. নিয়োগের চেকলিস্ট

## ড. অভিভাবক, যোগাযোগ ও নিরাপত্তা

- [x] 104. ★ এক অভিভাবক অ্যাপ
- [x] 105. নোটিশ ও কে দেখেছে
- [x] 106. শিক্ষক-অভিভাবক বার্তা
- [x] 107. মতামত ও জরিপ
- [x] 108. ★ গোপন অভিযোগ
- [x] 109. দর্শনার্থী ও গেট পাস

## ঢ. পরিবহন, লাইব্রেরি ও ওয়েবসাইট

- [x] 110. গাড়ি, রুট, ভাড়া, ওঠা-নামা
- [x] 111. লাইব্রেরি
- [x] 112. ★ রেডি ওয়েবসাইট
- [x] 113. ক্লাব, খেলা, অনুষ্ঠান

## ণ. রিপোর্ট, শাখা ও সাবস্ক্রিপশন

- [x] 114. সব রিপোর্ট, PDF ও Excel
- [x] 115. ★ প্রধানের সকালের পাতা
- [x] 116. কাগজের মেয়াদের রিমাইন্ডার
- [x] 117. একাধিক শাখা ও তুলনা
- [x] 118. অনুমতি, অডিট লগ, অ্যাপ পিন, ফিঙ্গারপ্রিন্ট
- [x] 119. তিন ভাষা, ব্যাকআপ, ডেটা ডাউনলোড, সাহায্য
- [x] 120. ট্রায়াল, প্যাকেজ, কুপন, রেফারেল

## ত. কোচিং সেন্টার

- [x] 121. কোচিংয়ের ধরন ও একক শিক্ষকের মেনু
- [x] 122. কোর্স ও ব্যাচ
- [x] 123. ★ এক শিক্ষার্থী একাধিক ব্যাচে
- [x] 124. মাঝমাসে ভর্তি, বদল, বিরতি, ছাড়া
- [x] 125. ফি-র ধরন
- [x] 126. কোচিংয়ের ছাড় ও কুপন
- [x] 127. ★ শিক্ষকের পাওনা
- [x] 128. শিক্ষকের নিজের হিসাব
- [x] 129. ক্লাস নিশ্চিত, বাতিল, মেকআপ
- [x] 130. ★ ব্যাচের আসল লাভ
- [x] 131. ★ কক্ষ ও সময়ের বোর্ড
- [x] 132. ★ লিড
- [x] 133. ★ উৎস ও বিজ্ঞাপনের খরচ
- [x] 134. ডেমো ক্লাস
- [x] 135. রেফারেল ও পুরস্কার
- [x] 136. শিট ও নোট বিতরণ
- [x] 137. ★ ফোনে OMR
- [x] 138. ★ OMR-এ সন্দেহ হলে জিজ্ঞাসা
- [x] 139. অনলাইন MCQ
- [x] 140. মডেল টেস্ট সিরিজ
- [x] 141. অধ্যায় ও প্রশ্নের দুর্বলতা
- [x] 142. রেকর্ড ও লাইভ ক্লাসের লিংক
- [x] 143. ব্যাচের প্রশ্নোত্তর
- [x] 144. সাপ্তাহিক রিপোর্ট
- [x] 145. কোচিংয়ের ওয়েবসাইট
- [x] 146. কোর্স শেষের সনদ
- [x] 147. ব্যাচ আর্কাইভ ও আগ্রহী তালিকা
- [x] 148. ★ সরকারি নির্দেশে বন্ধ
- [x] 149. পরীক্ষার ক্যালেন্ডার ও লক্ষ্য
- [x] 150. ★ স্কুলের অতিরিক্ত ক্লাস
