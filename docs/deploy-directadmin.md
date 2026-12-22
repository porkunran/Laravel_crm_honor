# Deploying to DirectAdmin, without a terminal

Everything here is done in the browser: DirectAdmin's File Manager, Cron Jobs and phpMyAdmin. Commands that must run on the server run as a **one-time cron job**, and you read their result in a file.

**Not yet tried on a real DirectAdmin account.** Do it on a staging subdomain first. "What was tested" is at the end.

Menu names are those of DirectAdmin's standard skin (Evolution), at **User Level**. Hosts can rename or move them; the search box at the top finds them.

Replace everywhere:

| Write | For | Example |
|---|---|---|
| `USER` | your DirectAdmin user name | `honour` |
| `DOMAIN` | your main domain | `yourdomain.com` |
| `PHP83` | the path to PHP 8.3 on the server | `/usr/local/php83/bin/php` |

The CRM goes into `/home/USER/domains/DOMAIN/crm`. That is beside `public_html`, not in it, so nobody can open its files in a browser.

## 1. Ask the host first

Copy this into a support ticket:

> 1. Is PHP 8.3 available for a subdomain and for cron jobs? What is its full path for cron?
> 2. Are these PHP extensions on: bcmath, ctype, curl, dom, fileinfo, gd, iconv, intl, mbstring, openssl, pdo_mysql, simplexml, tokenizer, xmlreader, xmlwriter, zip?
> 3. Is the database MySQL 8, or MariaDB 10.6 or newer?
> 4. Can I set a custom document root for a subdomain?
> 5. Can a cron job run every minute, and may cron jobs use bash, mysql, mysqldump, tar and gzip?
> 6. Does the web server read .htaccess files (Apache, LiteSpeed or OpenLiteSpeed)?
> 7. Can these PHP limits be set: memory_limit 256M, upload_max_filesize 12M, post_max_size 64M?

If 1, 3, 4, 5 or 6 is "no", choose another plan or host.

Usual paths to PHP 8.3, if the host does not know:

| Server | Path |
|---|---|
| DirectAdmin's own PHP | `/usr/local/php83/bin/php` |
| CloudLinux ("Select PHP Version") | `/opt/alt/php83/usr/bin/php` |

`explicit_defaults_for_timestamp` does **not** need to be changed by the host. The CRM takes care of it.

## 2. On your computer

1. **Build.** With everything committed, run `bash scripts/build-release.sh`. It makes `release.zip`.
2. **Key.** Run `php artisan key:generate --show` and keep the result in a password manager. Two-step sign-in, the integration keys and stored enquiries are encrypted with it. **Never change it, and without it a backup is only half useful.**

## 3. First installation

### 3.1 Upload the CRM

1. **System Info & Files → File Manager.** Open `domains`, then `DOMAIN`. Create a folder `crm`.
2. Open `crm`, upload `release.zip` and extract it there.
3. You should now see `app`, `public`, `storage`, `artisan` and `.env.example` directly in `crm`. If they are in another folder inside it, move them up.
4. Delete `release.zip` from the server.

### 3.2 Subdomain

1. **Account Manager → Subdomain Management → Add Subdomain.** Name: `crm`. Choose a custom document root and enter:

   ```
   /domains/DOMAIN/crm/public
   ```

   DirectAdmin only accepts folders below `domains`. **It must end in `/public`.** Anything shorter would put your settings and customers' papers on the internet.
2. For an existing subdomain, use the button in the same list that changes the document root. If there is none, ask the host to set it.
3. In the same list, set the PHP version of the subdomain to **8.3**.
4. Set the PHP limits of section 1 if your panel has a page for PHP settings. Otherwise ask the host.

### 3.3 HTTPS

1. **Account Manager → SSL Certificates.** Get a free automatic certificate (Let's Encrypt) and tick `crm.DOMAIN`.
2. **Account Manager → Domain Setup →** your domain: turn on SSL and the redirect to HTTPS.

Browsers remember for a year that this address uses HTTPS only, so keep the certificate valid.

### 3.4 Database

**Account Manager → Databases** (called "MySQL Management" on some servers) → create a database and a user with **all privileges**. DirectAdmin puts `USER_` in front of both names. Write down the full names and the password.

### 3.5 Settings

1. In the File Manager, copy `.env.example` in `crm` to `.env`. If you don't see it, turn on hidden files.
2. Edit `.env`:

   | Line | Value |
   |---|---|
   | `APP_KEY` | the key of section 2 |
   | `APP_URL` | `https://crm.DOMAIN` |
   | `DB_CONNECTION` | `mariadb` for MariaDB, `mysql` for MySQL 8 |
   | `DB_HOST` | `localhost`, unless the host says otherwise |
   | `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | from 3.4, with `USER_` in front |
   | `MAIL_...` | from your mail provider |
   | `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` | the first admin |

   Put values with spaces or `#` in double quotes.
3. Set the permissions of `.env` to **600**.

Not sure which database it is? phpMyAdmin shows it on its first page, under "Database server".

### 3.6 Install, with a one-time cron job

1. **Advanced Features → Cron Jobs → Create Cron Job.** Look at the server time first: it may not be Indian time. Enter a minute and hour about 3 minutes from now, today's day and month, `*` for the weekday, and this command:

   ```
   cd /home/USER/domains/DOMAIN/crm && PHP=PHP83 bash scripts/release.sh > storage/logs/release.log 2>&1
   ```

2. Wait until that time has passed, then open `crm/storage/logs/release.log` in the File Manager. It lists the tables that were made and ends without `FAILED` or an error.
3. **Delete this cron job.** Otherwise it runs again next year.

It creates the tables, the lists and the first admin. If it failed, fix what the file says and run it again; that is safe.

### 3.7 The two permanent cron jobs

**Every minute** (`*` in all five fields), for alerts, incoming leads, emails and reports:

```
cd /home/USER/domains/DOMAIN/crm && PHP83 artisan schedule:run >/dev/null 2>&1
```

**Every night**, for the backup: choose a server time when nobody works, for example minute `30`, hour `20` on a server that uses UTC (2 am in India).

```
bash /home/USER/domains/DOMAIN/crm/scripts/backup.sh
```

The backup prints only when it fails. On the Cron Jobs page, enter an email address you read for cron output, so that you hear about it.

### 3.8 Check

1. `https://crm.DOMAIN/up` answers.
2. `https://crm.DOMAIN/.env` shows "not found". **If it shows your settings, the document root is wrong.** Correct it at once (3.2), then change the database and mail passwords.
3. Sign in and set up two-step sign-in. Then empty `ADMIN_PASSWORD` in `.env` and run the one-time job of 3.6 again.
4. "Forgot password" sends an email. This also proves that the every-minute job works.
5. The next morning, Home shows "Last backup: Done".

## 4. Bringing data from your computer (only if you need it)

A normal installation starts empty and gets its real leads through the Excel import. **Don't bring a database with demo data:** its demo users could sign in to your live CRM.

If the local database holds real data:

1. On your computer run `bash deploy/export-db.sh`. It makes `deploy/honour_crm_mariadb.sql.gz`.
2. Do sections 3.1 to 3.5, with the **`APP_KEY` of your local `.env`**, not a new one. Otherwise the integration keys, stored enquiries and two-step sign-in can't be read.
3. **Extra Features → phpMyAdmin.** Select the new, **empty** database → Import → choose the `.sql.gz` file. Don't unpack it. If it is larger than the limit phpMyAdmin shows, ask the host to import it.
4. Upload the contents of your local `storage/app` to `crm/storage/app`.
5. Continue with 3.6. It updates the imported tables.
6. Delete the export from your computer. It holds customers' personal data.

## 5. Updating

1. Build a new `release.zip`. Keep the previous one.
2. Outside working hours, upload it to `crm` and extract it over the old files. `.env` and uploaded files are not in the zip, so they stay.
3. Run the one-time cron job of 3.6 again and read `release.log`. It closes the CRM for a moment, **makes a backup**, updates the tables and opens the CRM again. If it fails, the CRM stays closed and the file says why.
4. Delete the cron job, open `/up` and sign in.

Do steps 3 and 4 after every change to `.env` too: settings are cached.

**Going back.** Extract the previous zip and run the job again. Restore the backup it made only if the new release changed tables.

## 6. Backups

The nightly job saves the database and all uploaded files to `crm/storage/backups/<date>_<time>` and keeps 14 days. Download the newest folder every week with the File Manager and store it encrypted: a backup on the same server is lost with the server. `APP_KEY` is not in it, on purpose.

**Restoring** replaces the whole database and all uploaded files. Find the name of the folder in `storage/backups`, then make a one-time cron job:

```
cd /home/USER/domains/DOMAIN/crm && PHP=PHP83 bash scripts/restore.sh 2027-03-20_203000 --yes > storage/logs/restore.log 2>&1
```

It checks the backup first and backs up what is there now. Read `restore.log`, then delete the job. What to check afterwards is in `docs/deploy-cpanel.md`, "Restoring".

Restore on the same kind of database the backup came from. To move from MySQL 8 to MariaDB, use section 4.

## 7. If something goes wrong

| What you see | What to do |
|---|---|
| `release.log` was not made | The time had already passed on the server's clock, or the path is wrong. Set the job a few minutes ahead again. |
| `PHP 8.3 is needed` | `PHP83` points to another version. Ask the host for the path. |
| `Access denied` or `Unknown database` | Use the full names with `USER_`, and check the password in `.env`. |
| `mysqldump: command not found` | Newer MariaDB servers use other names. Put `MYSQL=mariadb MYSQLDUMP=mariadb-dump` before `bash` in the release, restore and backup jobs. |
| `FAILED` after "The CRM is down" or "We'll be back in a few minutes" stays | The last release or restore stopped. Fix what the log says and run it again. |
| The home page opens, all others are "404 Not Found" | The web server does not read `.htaccess`. Ask the host. |
| Error 500 or an empty page | The subdomain must use PHP 8.3, and `storage` and `bootstrap/cache` must be writable (755). |
| A list of files, or the host's welcome page | The document root is wrong (3.2). It can take a few minutes to change. |
| HTTPS shows another page than HTTP | The document root for HTTPS is separate on some servers. Ask the host to use the same folder for both. |
| Wrong links or missing styles | `APP_URL` must be the exact address with `https://`. Change it and run the job of 3.6. |
| No emails, alerts or new leads | Check the every-minute job. All background work depends on it. |
| A message with `ERR-7F3K2M` | Search for that reference in the files in `storage/logs`. |

Setting up portals, Meta and WhatsApp is in `docs/integrations.md`.

## What was tested

On 22/12/2026, on a Mac with PHP 8.4 and MariaDB 10.6.28 with its default settings, as a database user without admin rights:

| Step | Result |
|---|---|
| `release.sh` on an empty database, then one run of the scheduler | CRM installed and open, no errors |
| `backup.sh`, users and places deleted, then `restore.sh --yes` | All data identical to before |
| Import of the `export-db.sh` file, then updating its tables | All 5,192 rows identical, no column changes by itself |
| All automated tests, including the browser tests | Passed on MariaDB 10.6.28 and on MySQL 8.4.7 |

Not tested: a real DirectAdmin account, its cron and phpMyAdmin, PHP 8.3 on a server, and email or integrations with real accounts.

DirectAdmin facts come from its own documentation: the custom document root under Subdomain Management ([1.648](https://docs.directadmin.com/changelog/version-1.648.html)) and that it must lie below `domains` ([1.60.4](https://docs.directadmin.com/changelog/version-1.60.4.html)). The other menu names can differ on your server.
