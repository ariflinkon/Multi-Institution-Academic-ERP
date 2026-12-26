# Going live

**Live since 2026-12-27** at `https://geckox.net/academy`: License Panel 2.19.0, website, this app, the line in the master cron, the product and its four pages. Backups from before: `~/backups/academy-20261227`. Still open: a signed Android build. When it is published in Admin → Catalog → School, Madrasa & Coaching → Releases, the link to the app appears on the sign-in page within ten minutes.

The app is served at `https://geckox.net/academy`: this repository is the folder `academy-app` beside `public_html`, and `public_html/academy` is a link to its `public`. Order: License Panel, website, this app, then switch the product on.

1. **License Panel**: database backup, upload what changed, apply the database update.
2. **Website**: database backup, `git pull`, migrate. Put a new 64-letter `ACADEMY_TOOL_SECRET` in its `.env`, then `php artisan optimize`.
3. **This app**, the first time: make a database whose user has the same name, clone this repository as `academy-app`, then
   ```
   ACADEMY_DB=name ACADEMY_DB_PASS=password /opt/alt/php83/usr/bin/php deploy/configure.php ../geckox/.env
   sh deploy/install.sh
   ```
   Add one line to `geckox-cron/apps.conf` (`academy | /opt/alt/php83/usr/bin/php | <path of academy-app> | |`) and run `bash run.sh check`. There is no cron job of its own. For attendance machines `public_html/iclock` is a link to the same `public`.
4. `php artisan academy:check`.
5. Admin → Catalog → Products: switch the product on. Admin → Pages: publish the four landing pages.

**Updates**: `php artisan academy:backup && git pull --ff-only && sh deploy/install.sh && php artisan academy:check`.

**Phone app**: GitHub Actions builds it on every change in `ui/`. Without the secrets `ANDROID_KEYSTORE`, `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_ALIAS` and `ANDROID_KEY_PASSWORD` it is a test APK; with them a signed APK and AAB.

**An institute's own domain**: point it at the hosting, add it there with `academy-app/public` as its folder, then write it in the app under Website.
