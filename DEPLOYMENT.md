# School CRM — Subdomain Hosting Guide

This is the short, practical guide for putting School CRM on a subdomain such as
`https://schoolcrm.eleganceict.com` (or `schoolcrm.yourdomain.com`). It works on
cPanel/shared hosting, Plesk, and a normal Apache server. For a VPS with SSH,
the same installer is even quicker.

> **Quick version**
> 1. Create the subdomain in cPanel and enable free SSL.
> 2. Create an **empty** MySQL database + database user in cPanel.
> 3. Upload the app (or the release ZIP) into the subdomain document root and extract it.
> 4. Open `https://your-subdomain/install.php`, enter the database + admin details, and click **Install School CRM**.
> 5. Sign in at `https://your-subdomain/login.php`.
>
> The installer writes `.env`, imports the database, adds starter classes/subjects, creates your admin account, and locks itself.

---

## 1. What you need

- A subdomain pointing at your hosting account — for example `schoolcrm.eleganceict.com`.
- PHP **8.2 or newer** with `pdo_mysql` (the installer checks this for you).
- An **empty** MySQL/MariaDB database and a database user with access to it.
- Apache with `mod_rewrite` and `.htaccess` support (standard on cPanel). On Nginx, see section 10.

No Composer install is needed on the server: the repository already contains the
`vendor/` folder.

---

## 2. Create the subdomain and SSL

### cPanel

1. Go to **Domains** (or **Subdomains**) and create `schoolcrm.eleganceict.com`.
2. Note the **document root** cPanel shows, for example:
   `/home/CPUSER/schoolcrm.eleganceict.com`
   This folder must be the app root (where `login.php`, `install.php`, and `.htaccess` end up).
3. Go to **SSL/TLS Status** and run **AutoSSL** (or install Let's Encrypt) for the subdomain. Wait until HTTPS works.
4. Go to **MultiPHP Manager** and set the subdomain to **PHP 8.2** (or 8.3/8.4).

If your subdomain is created as an addon/alias, make sure DNS points to the same server
(`A` record to the hosting IP) and that the subdomain document root is correct.

> **Cloudflare DNS note (important when the root domain uses Cloudflare)**
> If your domain's nameservers are Cloudflare (for example `braelyn.ns.cloudflare.com`
> and `dale.ns.cloudflare.com`), creating the subdomain in cPanel does **not** publish
> public DNS. Add the record in the Cloudflare dashboard as well:
>
> 1. **Cloudflare → your domain → DNS → Records → Add record**
> 2. Type **A**, Name = the subdomain part only (`scrm`, `schoolcrm`, etc.),
>    IPv4 = your hosting server IP. Or use a CNAME to the hosting hostname if your host provides one.
> 3. **Proxy status:** *Proxied* (orange cloud) works and gives free HTTPS; set SSL/TLS mode to
>    **Full (strict)** after AutoSSL is active on the origin, or **Full** if the origin has a
>    self-signed/untrusted certificate. *DNS only* (grey cloud) requires valid AutoSSL on cPanel.
> 4. Verify from any network with `dig +short scrm.eleganceict.com @1.1.1.1` or
>    `nslookup scrm.eleganceict.com 1.1.1.1`. It should return the Cloudflare/hosting IP.
>
> A browser `dnsNotFound` / `DNS_PROBE_FINISHED_NXDOMAIN` error is usually a stale local DNS
> cache even after the record is live. Flush DNS (Windows `ipconfig /flushdns`, macOS
> `sudo dscacheutil -flushcache; sudo killall -HUP mDNSResponder`), clear Chrome's host cache at
> `chrome://net-internals/#dns`, or switch the device/router DNS to `1.1.1.1` or `8.8.8.8`.

---

## 3. Create the database

In cPanel → **MySQL® Databases**:

1. Create a database, for example `schoolcrm`. cPanel prefixes it, so the real name
   might be `CPUSER_schoolcrm`.
2. Create a database user, for example `schoolcrm_user`, with a strong password.
3. Add that user to the database with **ALL PRIVILEGES**.
4. Write down the **full** database name and **full** username (including the `CPUSER_` prefix).
   The installer needs those exact names.

Keep the database **empty** for the web installer. It creates all tables itself.

---

## 4. Upload the app

### Option A — Build a clean release ZIP (recommended)

From your local clone of this repository:

```bash
bash scripts/package_release.sh
```

It creates `dist/school-crm-<timestamp>.zip` (about 50 MB, mostly `vendor/`).
The bundle includes the app, `vendor/`, database files, `.env.example`,
`DEPLOYMENT.md`, and the installer; it leaves out `.git`, `demo/`,
`Screenshots/`, and dev-only files. If your cPanel upload limit is lower than
50 MB, use the SSH/git-clone option below or ask your host to raise the limit.

In cPanel **File Manager**:

1. Open the subdomain document root (e.g. `/home/CPUSER/schoolcrm.eleganceict.com`).
2. Click **Upload** and upload the ZIP.
3. Right-click the ZIP → **Extract**.
4. Confirm hidden files such as `.htaccess` and `.env.example` were extracted.
   If they are missing, enable **Settings → Show Hidden Files** or re-upload them.

### Option B — Download the repository ZIP

In GitHub, choose **Code → Download ZIP** for the `develop` branch. Extract it into
the subdomain document root. It includes a few developer/demo files, which are harmless,
but Option A is cleaner. Composer is still not required because `vendor/` is included.

### Option C — SSH / git clone (fastest if you have terminal access)

```bash
cd /home/CPUSER
git clone https://github.com/addex12/School-CRM.git schoolcrm.eleganceict.com
```

If the subdomain folder already exists, clone into it or copy files into it.

---

## 5. Run the installer

### Option A — Web installer (you only need a browser)

Open:

```
https://schoolcrm.eleganceict.com/install.php
```

Fill in:

| Field | What to enter |
| --- | --- |
| Database host | `localhost` (cPanel default) |
| Database port | `3306` |
| Database name | Full cPanel name, e.g. `CPUSER_schoolcrm` |
| Database user | Full cPanel user, e.g. `CPUSER_schoolcrm_user` |
| Database password | The database user's password |
| Site URL | Leave the auto-filled URL for a subdomain at the document root |
| Admin username / email / password | Your first School CRM administrator login |

Click **Install School CRM**. The installer:

1. checks PHP/required extensions and file permissions;
2. imports `db.sql` into the empty database;
3. applies the academic migration and starter data (classes, sections, subjects);
4. creates your administrator account (stored as a password hash, not plain text);
5. writes a private `.env` file (permissions `0600` where supported);
6. creates `.install.lock` so the web installer cannot run again.

You will see a success screen with a **Sign in as administrator** button.
If the database already contains a School CRM installation, the web installer
refuses to run — this is intentional to prevent accidental resets or takeovers.

### Option B — CLI installer (SSH or cPanel Terminal)

```bash
cd ~/schoolcrm.eleganceict.com
php scripts/setup.php
```

Answer the prompts (press Enter to accept defaults shown in brackets). It does the
same work as the web installer and prints a summary.

For a fully non-interactive install (automation or scripted host):

```bash
DB_HOST=localhost DB_PORT=3306 DB_NAME=CPUSER_schoolcrm DB_USER=CPUSER_schoolcrm_user \
DB_PASS='database-password' \
ADMIN_USERNAME=admin ADMIN_EMAIL=admin@yourschool.org ADMIN_PASSWORD='A-Strong-Admin-Password' \
BASE_URL='https://schoolcrm.eleganceict.com/' \
php scripts/setup.php --no-interaction
```

Useful flags:

- `--force` — reconfigure an installed site, replace `.env`, and update/create the admin.
- `--upgrade-only` — apply bundled migrations/seed data to an existing site; leaves `.env` and the admin untouched.
- `--help` — show all options.

---

## 6. Verify the installation

1. Visit `https://schoolcrm.eleganceict.com/` — it should redirect to the login page.
2. Sign in with the admin account you created.
3. Open **Dashboard → Students / Classes & Sections / Attendance / Exams & Results / Fees** and confirm data loads.
4. Confirm secrets are not public: open `https://schoolcrm.eleganceict.com/.env` — it must return **403 Forbidden** (or 404).
5. Create a small class/section/subject and test adding a student or teacher.
6. In **Admin → Backup**, create a backup and try downloading it; backups are served through an authenticated admin endpoint, not a public folder.

---

## 7. Security checklist after setup

- Keep `.env` private. Never commit it or put it in a public archive.
- Confirm `APP_DEBUG="0"` in `.env` for production.
- Use a strong, unique admin password (8+ characters; longer is better).
- Keep HTTPS enabled; the bundled `.htaccess` redirects HTTP to HTTPS.
- Keep the bundled `.htaccess`: it blocks `includes/`, `database/`, `scripts/`, `vendor/`, `backups/`, `logs/`, and `.env` from direct web access.
- You may delete `install.php` after setup if you want one less public endpoint; it is already locked by `.install.lock`.
- Do not set permissions to `777`. `logs/`, `uploads/`, and `backups/` should be writable by the PHP user (typically `755` or `775`).
- Back up the database and the `uploads/` + `.env` files regularly.

If you ever need to re-run the web installer, remove `.install.lock` and `.env`
(only after backing up your data and database) or use the CLI setup with `--force`.

---

## 8. Updating an existing installation

1. Back up the database and files (Admin → Backup, or your hosting backup tool).
2. Upload/replace application files **except** `.env`, `uploads/`, `backups/`, and `logs/`.
3. Apply new database changes using one of these:

   **Terminal (recommended):**

   ```bash
   cd ~/schoolcrm.eleganceict.com
   php scripts/setup.php --upgrade-only
   ```

   **phpMyAdmin:** import `database/migrations/20270101_academic_crm_modules.sql`
   and then `database/seeds/insert_common_classes.sql` into the database.

4. Visit the site and confirm the admin dashboard loads. Do not re-run the full
   installer against a live database.

---

## 9. Manual fallback (if you cannot use the installer)

Use this only if web/CLI setup is unavailable.

1. Create an empty database in cPanel.
2. Open **phpMyAdmin → Import** and import `db.sql` into that database.
3. In cPanel File Manager, copy `.env.example` to `.env` and edit:
   `BASE_URL`, `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `APP_INSTALLED=1`.
4. In a terminal, create the admin (it reads `.env`):
   ```bash
   php scripts/create_admin.php admin admin@yourschool.org 'A-Strong-Admin-Password'
   ```
5. Apply the migration and seed if you imported an older schema:
   ```bash
   php scripts/setup.php --upgrade-only
   ```
6. Make sure `.htaccess` was uploaded and `logs/`, `uploads/`, `backups/` exist and are writable.

---

## 10. Nginx note

The bundled `.htaccess` covers Apache/cPanel. On Nginx, add the equivalent deny rules
for private folders in your server block, for example:

```nginx
location ~ ^/(includes|database|scripts|backend|vendor|config|backups|logs)/ {
    deny all;
    return 404;
}
location ~ /\.(?!well-known) {
    deny all;
    return 404;
}
```

and route unknown paths to `index.php` as needed. Use `try_files $uri $uri/ /index.php?$query_string;`.

---

## 11. Troubleshooting

| Symptom | Fix |
| --- | --- |
| Blank page / HTTP 500 | Check cPanel **Error Log**; confirm PHP 8.2+, `vendor/` exists, and `logs/` is writable. Temporarily set `APP_DEBUG="1"` in `.env` while diagnosing. |
| **Could not connect to the database** | Re-check the full cPanel DB name and user (including the `CPUSER_` prefix), password, host `localhost`, and port `3306`. Confirm the user is attached to the database with ALL PRIVILEGES. |
| Installer says **already installed** | `.install.lock` or `APP_INSTALLED="1"` exists. Use `php scripts/setup.php --force` from a terminal, or delete `.install.lock` and `.env` after backing up. |
| Database import error | Make sure you created an **empty** database. If a partial import happened, drop the tables / create a fresh DB and run setup again, or import `db.sql` via phpMyAdmin. |
| Browser redirects to the wrong domain | Set `BASE_URL="https://schoolcrm.eleganceict.com"` explicitly in `.env` (no trailing slash needed). |
| `.env` is viewable in the browser | Make sure `.htaccess` was uploaded and Apache `AllowOverride` is enabled. Contact your host if `.htaccess` is ignored. |
| 403/500 right after upload | The server may not allow `Options -Indexes` or `mod_rewrite`; comment out `Options -Indexes` in `.htaccess` temporarily, or ask the host to enable `AllowOverride All`. |
| Upload limit too small for the ZIP | Upload via SSH/git clone, or use the GitHub ZIP in a folder. The main size is `vendor/`. |
| Login redirects to `localhost` | Set `BASE_URL` in `.env` and delete the cached browser session; check `.env` is readable by PHP. |
| Browser shows `dnsNotFound` / `DNS_PROBE_FINISHED_NXDOMAIN` | The DNS record is not visible to your network yet. Confirm the `A`/CNAME record in Cloudflare or cPanel DNS, then flush your local DNS cache or switch to `1.1.1.1`/`8.8.8.8`. Test with `dig +short your-subdomain @1.1.1.1` from another network. |
| Installer works but `/login.php` says database access denied | Setup has not been completed yet: open `/install.php` and enter the database details. (After the latest bundle, unconfigured sites redirect there automatically.) |
| Backup or restore fails | Backup/restore uses the `mysqldump` and `mysql` command-line tools. Most cPanel hosts include them; if your host disables `exec()` or those binaries, enable them with your host or use cPanel/phpMyAdmin backups instead. |

---

## 12. Quick command reference

```bash
# Build an upload bundle (local machine)
bash scripts/package_release.sh

# Full interactive install (on server)
php scripts/setup.php

# Non-interactive install
DB_HOST=localhost DB_PORT=3306 DB_NAME=... DB_USER=... DB_PASS='...' \
ADMIN_USERNAME=admin ADMIN_EMAIL=admin@example.com ADMIN_PASSWORD='...' \
php scripts/setup.php --no-interaction

# Apply migrations/seed to an existing site without touching .env/admin
php scripts/setup.php --upgrade-only

# Create/reset an administrator (reads .env)
php scripts/create_admin.php admin admin@example.com 'StrongPassword123'

# Offline installer checks (local/CI)
php tests/setup_engine_test.php
```

The public interactive preview remains at
[addex12.github.io/School-CRM](https://addex12.github.io/School-CRM/); it is a
static showcase and is separate from the PHP + MySQL installation above.
