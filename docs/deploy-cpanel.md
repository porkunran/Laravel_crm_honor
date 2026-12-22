# Deploying to cPanel

The release is built on your computer and uploaded. The server needs no Node, Composer, Redis or SSH: everything that must run there can run as a one-time cron job.

**Rehearsed on a computer, not yet on a real cPanel account.** See "What was tested" at the end. Go through it on a staging subdomain first.

Replace `ACCOUNT` with your cPanel user name and `PHP83` with the path to PHP 8.3 (see below) everywhere.

## 1. Check with the host first

- **PHP 8.3** for the subdomain and for cron, with `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `gd`, `iconv`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `simplexml`, `tokenizer`, `xmlreader`, `xmlwriter` and `zip`
- **PHP limits** (cPanel → MultiPHP INI Editor): `memory_limit` at least 256M for Excel files; `upload_max_filesize` at least 12M and `post_max_size` at least 64M, or photos, brochures and KYC files are refused
- **MySQL 8, or MariaDB 10.6 or newer.** For MariaDB set `DB_CONNECTION=mariadb` in `.env`
- **Cron every minute**
- **A document root outside `public_html`** for the subdomain
- **`bash`, `mysql`, `mysqldump`, `tar` and `gzip`** may be used in cron jobs, for the backups

**The path to PHP 8.3.** The plain `php` of a server is often another version. Usual places:

| Server | Path |
|---|---|
| cPanel's own PHP (EasyApache) | `/opt/cpanel/ea-php83/root/usr/bin/php` |
| CloudLinux ("Select PHP Version") | `/opt/alt/php83/usr/bin/php` |

Ask the host if neither works. The release script stops with a clear message when the version is wrong.

## 2. First installation

1. **Subdomain.** cPanel → Domains → create `crm.yourdomain.com` with the document root `/home/ACCOUNT/crm/public`. Everything else in `crm` then stays outside the web.
2. **HTTPS.** Turn on SSL for the subdomain (SSL/TLS Status → AutoSSL) and "Force HTTPS Redirect". Browsers remember for a year that this address uses HTTPS only, so keep the certificate valid.
3. **Database.** cPanel → MySQL Database Wizard: a database, and a user with **all privileges** on it.
4. **Key.** On your computer run `php artisan key:generate --show`. Keep the result in a password manager. Two-step sign-in, the integration keys and stored enquiries are encrypted with it: **never change it, and without it a backup is only half useful.**
5. **Build** `release.zip` on your computer (section 3) and upload it to `/home/ACCOUNT/crm` with the File Manager. Extract it there.
6. **Settings.** Copy `.env.example` to `.env` in the same folder (turn on "Show Hidden Files") and fill in `APP_KEY`, `APP_URL` (with `https://`), the database, the mail provider and `ADMIN_*`. Put values with spaces or `#` in double quotes. Set its permissions to 600.
7. **Install.** cPanel → Cron Jobs. Set "Cron Email" to an address you read. Add this job for a minute or two from now, wait for the email with its result, then **delete the job**:

   ```
   cd /home/ACCOUNT/crm && PHP=PHP83 bash scripts/release.sh
   ```

   With SSH, run the same line there instead. It creates the tables, the lists and the first admin.
8. **The two permanent cron jobs.**

   Every minute (`* * * * *`), for alerts, incoming leads, emails and reports:

   ```
   cd /home/ACCOUNT/crm && PHP83 artisan schedule:run >/dev/null 2>&1
   ```

   Once a night (`30 1 * * *`), for the backup. Cron uses the clock of the server, which may be UTC; choose a time when nobody works. Leave out `>/dev/null`: it prints only when it fails, and cron then emails you.

   ```
   bash /home/ACCOUNT/crm/scripts/backup.sh
   ```
9. **Sign in** at your address and set up two-step sign-in. Then remove `ADMIN_PASSWORD` from `.env` and run the line of step 7 once more.
10. **Check.** After a few minutes: `/up` answers; "Forgot password" sends an email; Home shows "Last backup: Done" after the first night (or run the backup line once by hand).

## 3. Building a release

On your computer, with everything committed:

```
bash scripts/build-release.sh
```

It makes `release.zip` from a clean copy of the last commit: PHP packages without the development ones, and the built screens. It needs Composer, Node, `zip` and `git`. `.env`, tests, logs and uploaded files are never in it.

## 4. Updating

1. Build `release.zip`. Keep the previous one.
2. Outside working hours, upload it to `/home/ACCOUNT/crm` and extract it over the old files. `.env` and uploaded files are not in the zip, so they stay.
3. Run the line of step 7 of the first installation again, as a one-time cron job or over SSH. It closes the CRM for a moment, **makes a backup**, updates the tables, adds new permissions and list options, refreshes the cached settings and opens the CRM again. If it fails, the CRM stays closed and the cron email says why.
4. Open `/up` and sign in.

Run the same line after every change to `.env`: settings are cached.

**Going back.** Upload and extract the previous zip and run the line again. Restore the backup it made only if the new release changed tables.

## 5. Backups

`scripts/backup.sh` saves the database and all uploaded files (KYC papers, project photos, Excel files) to `storage/backups/<date>_<time>`, with checksums. Copies older than 14 days are deleted, but only after a new one has worked. Sign-in sessions and the cache are left out.

- **Keep a copy somewhere else.** A backup on the same server is lost with the server. Download the newest folder every week, or set `BACKUP_PATH` in `.env` to another disk. The folder holds customers' personal papers, so store it encrypted and private.
- **Keep `APP_KEY` separately.** It is not in the backup, on purpose.
- Home shows admins when the last backup ran, in red once it is more than 26 hours old.

### Restoring

This replaces the whole database and all uploaded files with those of the backup.

```
cd /home/ACCOUNT/crm && PHP=PHP83 bash scripts/restore.sh                            # lists the backups
cd /home/ACCOUNT/crm && PHP=PHP83 bash scripts/restore.sh 2027-03-20_013000          # asks first
cd /home/ACCOUNT/crm && PHP=PHP83 bash scripts/restore.sh 2027-03-20_013000 --yes    # as a one-time cron job
```

It checks the backup first and changes nothing if it is damaged. It then closes the CRM, backs up what is there now, restores, updates the tables if the backup is from an older release, and opens the CRM. The replaced files stay in `storage/app-before-<time>`; delete that folder once all is well.

Afterwards:

- Leads and changes since the backup are gone from the CRM. They are in the backup made just before the restore.
- **Erase again** the customers who were erased after the backup was made; the restore brought them back. Before you restore, look them up under Settings › Audit log.
- Enquiries are fetched again only as far as the sources still have them. Check Integrations.

**On a new server:** do section 2 up to step 7 with the **same `APP_KEY`**, put the backup folder into `storage/backups`, and restore it.

## 6. If something goes wrong

- Error pages and messages show a reference such as `ERR-7F3K2M`. Search for it in `storage/logs`.
- No emails, alerts or new leads: check the every-minute cron job first. All background work depends on it, including blocked units, visit and payment reminders and report emails.
- No new leads from a portal, Meta, WhatsApp or the website: open Integrations. A red card says why. Setup is in `docs/integrations.md`.
- Blank page or error 500 right after an upload: `storage` and `bootstrap/cache` must be writable by the account, and the subdomain must use PHP 8.3.
- "We'll be back in a few minutes" does not go away: the last release or restore failed. Its cron email says why. Fix that and run the line again.
- Links or styles point to the wrong address: `APP_URL` must be the exact address with `https://`. Run the release line after changing it.
- The backup fails: usually a full disk, or a host that does not allow `mysqldump` in cron. Without it, use cPanel → Backup for the database and download `storage/app`.

## What was tested

On 22/12/2026, on a Mac with PHP 8.4 and MySQL 8.4, in an empty folder and database outside the project:

| Step | Result |
|---|---|
| `release.zip` extracted, `.env` filled in, `release.sh` run on an empty database | CRM opens at `/up` and `/login`; one run of the scheduler completed |
| Backup with 240 leads, an encrypted integration key, a KYC file, and names with Tamil letters, quotes and an emoji | Done |
| All leads and customers deleted, the key and file removed, then restored | All 68 tables identical by checksum and row count; all files identical; the key could be read |
| Restoring a damaged backup | Refused, nothing changed |
| Backup with a wrong database password | Failed with a message, no half copy left |
| A copy older than 14 days | Deleted; other folders were left alone |
| Backup and restore with 50,160 leads | 2 seconds and 13 seconds; 11 MB |

The steps above ran on PHP 8.4. All automated tests (713 unit and feature, 244 browser) also pass on PHP 8.3.38 on the same Mac.

Not tested: a real cPanel account, its cron, PHP 8.3 on a server, and email or integrations with real accounts.
