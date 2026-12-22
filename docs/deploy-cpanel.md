# Deploying to cPanel

The release is built on your computer and uploaded. The server needs no Node, Composer, Redis or SSH.

**Not yet tried on a real cPanel account.** Try it on the staging subdomain first.

## Check with the host first

- PHP 8.3 for the subdomain and for cron, with `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `gd`, `iconv`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `simplexml`, `tokenizer`, `xmlreader`, `xmlwriter` and `zip`
- PHP limits (cPanel → MultiPHP INI Editor): `memory_limit` at least 256M for Excel files; `upload_max_filesize` at least 12M and `post_max_size` at least 64M, or photos, brochures and KYC files are refused
- MySQL 8. MariaDB is not supported
- Cron every minute
- The subdomain's document root can point to a folder outside `public_html`

## First time

1. Create the subdomain with the document root `/home/ACCOUNT/crm/public`. Everything else in `crm` stays outside the web.
2. Turn on SSL for the subdomain, and "Force HTTPS".
3. Create a MySQL database and a user with all privileges on it.
4. On your computer, run `php artisan key:generate --show` and keep the result for `APP_KEY`. Never change it later: two-step sign-in secrets, the keys of the integrations and stored enquiries are encrypted with it.
5. Build and upload (next section).
6. Copy `.env.example` to `/home/ACCOUNT/crm/.env` and fill in `APP_KEY`, `APP_URL`, the database, the mail provider and `ADMIN_*`.
7. Run the release command below once.
8. Add the permanent cron line, every minute:

   ```
   * * * * * cd /home/ACCOUNT/crm && /usr/local/bin/php artisan schedule:run >/dev/null 2>&1
   ```

   The path to PHP 8.3 differs between hosts; ask for the command-line path.
9. Sign in, set up two-step sign-in, then remove `ADMIN_PASSWORD` from `.env` and run the release command again.

## Every release

On your computer, in a clean copy of the project:

```
composer install --no-dev --optimize-autoloader
npm ci
npm run build
zip -qr release.zip app config database lang public resources routes vendor bootstrap/app.php bootstrap/providers.php artisan composer.json composer.lock -x public/hot
find storage bootstrap/cache -name .gitignore | zip -q release.zip -@
```

The second `zip` line adds the empty `storage` folders the app needs, without your local logs and files.

On the server:

1. Back up the database (phpMyAdmin → Export). From Milestone 3 also back up `/home/ACCOUNT/crm/storage/app`: it holds the KYC files and project photos.
2. Upload `release.zip` to `/home/ACCOUNT/crm` and extract it over the old files. `.env` and uploaded files are not in the zip, so they are kept.
3. Run the release command: over SSH, or as a cron job that you delete after it has run once.

   ```
   cd /home/ACCOUNT/crm && /usr/local/bin/php artisan migrate --force && /usr/local/bin/php artisan db:seed --force && /usr/local/bin/php artisan optimize && /usr/local/bin/php artisan queue:restart
   ```

   `db:seed` adds new permissions, lead sources and list options. It never changes what admins edited in Lists.

   From Milestone 5 `db:seed` is needed for the Marketing page: it adds its permission. Never run `DemoSeeder` on the server; it refuses anyway.

   `optimize` rebuilds the cached settings, routes and screens. It is needed after every change to `.env`.
4. Open `/up` (it should answer) and sign in.

## If something goes wrong

- Error pages and messages show a reference such as `ERR-7F3K2M`. Search for it in `storage/logs`.
- No emails or alerts: check the cron line first. The queue is worked by it.
- Blocked units not released, or no visit and payment reminders: also the cron line. Payment reminders run at 9 am.
- Report emails missing: Home shows an admin when the last one went out. Times and recipients are under Settings › Report emails.
- No new leads from a portal, Meta, WhatsApp or the website: open Integrations. A red card says why. Setup is in `docs/integrations.md`.
- Blank page or 500 right after upload: `storage` and `bootstrap/cache` must be writable by the account.
- To go back: upload the previous zip and run `php artisan optimize`. Restore the database backup only if the release changed tables.
