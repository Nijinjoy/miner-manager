# Miner Manager

[![Tests](https://github.com/Nijinjoy/miner-manager/actions/workflows/tests.yml/badge.svg)](https://github.com/Nijinjoy/miner-manager/actions/workflows/tests.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

A small Laravel 13 app (PHP 8.3) where a logged-in user manages their own mining machines.

| Part | Where |
|---|---|
| 1. Build | this app, see "What is in it" below |
| 2. Code review | [`REVIEW.md`](REVIEW.md) |
| 3. Deploy + backups | "Deployment" below, plus [`deploy/nginx-miner-manager.conf`](deploy/nginx-miner-manager.conf) |
| 4. AI workflow | "AI workflow" at the end |
| Step-by-step walkthrough | [`HOW-IT-WORKS.md`](HOW-IT-WORKS.md) |

## Run it locally

```bash
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate
php artisan db:seed         # optional demo account: demo@example.com / demo-password-123
php artisan serve           # http://127.0.0.1:8000
php artisan test            # 30 tests
vendor/bin/pint --test      # code style check (also runs in CI)
```

## Screens

Plain Blade + one CSS file (`public/css/app.css`) and a tiny optional script (`public/js/app.js`). No npm build step, and every page works without JavaScript. It works on phones too.

| Miners | Pool change with an inline error |
|---|---|
| ![Miners](docs/screenshots/3-miners.png) | ![Error](docs/screenshots/4-miners-error.png) |
| **Two-factor setup** | **Profile picture** |
| ![2FA](docs/screenshots/5-security.png) | ![Profile](docs/screenshots/8-profile-uploaded.png) |

- **Miners page:** fleet stats, each miner's pool with an SSL/TCP badge, "Change pool" opens an inline form on that row, and errors show under the right row (separate `pool` error bag). Add-miner form with examples and format hints. "Recent pool changes" shows the user's own audit trail.
- **Security page:** 3-step 2FA setup (install app, scan QR or copy key, enter code), with an on/off status badge.
- **Profile:** avatar shown in the top bar and on the profile, with a click-to-choose upload box and a local preview before upload.
- **Login / register / 2FA code:** centred cards, field-level errors, a password hint, and a large code input that only accepts digits.

## What is in it

**Auth + 2FA (TOTP).** Plain controllers, no starter kit, so every step is visible.
- `Auth/RegisterController`, `Auth/LoginController`: session is regenerated on login (no session fixation), passwords min 12 chars and checked against known breaches.
- `Auth/TwoFactorController` uses `pragmarx/google2fa` (works with Google Authenticator, Authy, 1Password).
  - Setup: the secret lives only in the session until the user types a valid code, so a half-finished setup can't lock anyone out.
  - The secret is stored with Laravel's `encrypted` cast (AES with `APP_KEY`), hidden from JSON.
  - Login: correct password with 2FA on does **not** log you in. The user id is parked in the session and `/two-factor-challenge` asks for the code.
  - Codes are single-use (`Cache::add` per user+code), ±30 s clock drift allowed, 5 tries/min.
  - Next step for production: 8 one-time recovery codes (hashed), and asking for a fresh code before turning 2FA off or changing pools.

**Miners.** `MinerController`, `MinerPolicy`, `UpdateMinerPoolRequest`, `StratumUrl`.
- Ownership: route model binding (404 if missing) + `MinerPolicy::update` checked in the FormRequest's `authorize()` (403 if not yours). Miners are created through `$user->miners()`, and `user_id` is not fillable, so you can't post a miner onto someone else's account.
- `StratumUrl` parses the URL instead of a prefix check: scheme must be `stratum+tcp` or `stratum+ssl`, host and port required, port 1-65535, no `user:pass@`, no query/fragment/whitespace.
- Rate limit `pool-update`: 10/min and 50/day per user, 30/min per IP (`AppServiceProvider`).
- Audit: `pool_change_logs` stores user, miner, old URL, new URL, IP, user agent, time. Written in the same DB transaction as the change. The model throws on update/delete, and the table has no cascade so the trail survives deleted miners. Behind a load balancer, set `trustProxies` or every IP will be the balancer's.

**Avatar upload.** `AvatarController` + `Services/AvatarProcessor`. A PHP file renamed to `.jpg` can never run because of several independent layers:
1. `mimes:jpg,jpeg,png,webp` checks the real content type from the file's bytes, not what the browser claims, and Laravel's `mimes` rule also refuses any upload whose name ends in `.php`, `.phtml`, `.phar` etc. Max 2 MB, max 4000×4000 px (decompression bombs).
2. GD must decode it as an image, or it is rejected.
3. The pixels are **re-encoded into a new JPEG** (resized to max 512 px). Anything hidden after the image data or in EXIF/comments is dropped. This handles "real JPEG + `<?php ...` appended" polyglots, which pass every check above.
4. The file name is `avatars/<uuid>.jpg`, chosen by us. `getClientOriginalName()` is never used.
5. It is stored on the private disk (`storage/app/private`), outside the web root. It is served by `GET /profile/avatar` with `Content-Type: image/jpeg`, `X-Content-Type-Options: nosniff`, and `Content-Security-Policy: default-src 'none'`.
6. Nginx only ever runs `public/index.php` (exact-match location). Any other `.php` URL returns 404.

**Tests** (`tests/Feature`):
- `MinerPoolUpdateTest`: another user gets **403** and the miner is unchanged with no audit row; owner change is audited with old/new/IP; extra fields (`worker_name`, `user_id`) are ignored; bad URLs rejected (8 cases); 11th request in a minute gets **429**; audit rows can't be edited.
- `AvatarUploadTest`: PHP renamed to `.jpg` **rejected**; `GIF89a<?php` **rejected**; real JPEG with PHP appended is **neutralised** (stored file has no `<?php`, random name, valid JPEG); `.php` name rejected; file not in `public/` and served with `nosniff`; oversize rejected.
- `TwoFactorLoginTest`: password alone doesn't log in; valid code does; same code can't be replayed; secret is encrypted in the DB.

## Deployment (fresh Ubuntu 24.04)

**Base.** Create a `deploy` user with SSH keys; in `sshd_config` set `PasswordAuthentication no` and `PermitRootLogin no`. Install `unattended-upgrades` and `fail2ban`.

**Firewall.** `ufw default deny incoming && ufw allow OpenSSH && ufw allow 'Nginx Full' && ufw enable`. MySQL listens on `127.0.0.1` only and is never opened in the firewall.

**Stack.** `apt install nginx mysql-server php8.3-fpm php8.3-{mysql,mbstring,xml,curl,zip,gd,intl,bcmath} composer`. Create a DB user with rights on this one database only.

**App.** Code in `/var/www/miner-manager`, owned by `deploy`. PHP-FPM runs as `www-data`, which can only **read** the code and **write** only to `storage/` and `bootstrap/cache`. `.env` is `640 deploy:www-data` with `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`. Deploy with `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, `php artisan config:cache route:cache view:cache`. Run the queue worker under systemd and add `* * * * * php artisan schedule:run` to cron.

**Nginx.** Use [`deploy/nginx-miner-manager.conf`](deploy/nginx-miner-manager.conf): document root is `public/`, only `index.php` goes to PHP-FPM, dotfiles are denied, security headers are set. In `php.ini` set `expose_php=Off`, `upload_max_filesize=3M`.

**SSL.** `apt install certbot python3-certbot-nginx && certbot --nginx -d miners.example.com --redirect`. Renewal runs from the certbot systemd timer; check it with `certbot renew --dry-run`. HSTS is on in the nginx config.

### Backups the web server can't read or delete

The rule: whoever owns the web server (`www-data`, or an attacker who got a shell through PHP) must not be able to read old backups or destroy them.

1. **Run backups as root, not as the app.** A root-owned systemd timer runs `/usr/local/sbin/backup.sh` (mode `700 root`). It uses a separate **read-only** MySQL user (`SELECT, LOCK TABLES, SHOW VIEW, TRIGGER`) whose password is in `/root/.my.cnf` (`600`). `www-data` can't read the script or the credentials.
2. **Encrypt with a public key.** `mysqldump --single-transaction | gzip | age -r <public key>`, plus a `tar` of `storage/app/private` encrypted the same way. Only the **public** key is on the server. The private key is kept offline (password manager / hardware key). A stolen server can create backups but can't decrypt any of them.
3. **Send off-site with write-only credentials.** Upload to an S3-compatible bucket (AWS S3, Backblaze B2, Wasabi) using an access key that can only `PutObject`. No `Get`, `List` or `Delete`.
4. **Make them undeletable.** Turn on **Object Lock in compliance mode** (e.g. 30 days) plus versioning. Even with full root on the server, or the write key, nobody can delete or overwrite a backup until its retention ends.
   - Alternative without S3: a separate backup host **pulls** with BorgBackup and keeps the repo in `append-only` mode. The app server holds no credentials to the backup host at all.
5. **Prove it works.** Alert when no new backup arrives in 26 hours, and do a restore test into a throwaway server once a month.

## AI workflow

> Rewrite this section in your own words, and add your own examples from when you build or change it.

**Tool:** Claude Code (Claude Opus 5.5), for scaffolding, the security layers, tests and first drafts of the docs. I reviewed every file, ran the test suite after each change, and I'm able to explain each decision above.

**Where the AI got it wrong:** The AI wrote a test assuming that a real JPEG uploaded under the name `avatar.php` would **pass** validation (and then be safely renamed to `.jpg`). It believed Laravel's `mimes` rule only looks at file contents. Running `php artisan test` showed the test failing: the upload was rejected with "must be a file of type: jpg, jpeg, png, webp". Reading `vendor/laravel/framework/.../ValidatesAttributes.php` showed why: `validateMimes()` calls `shouldBlockPhpUpload()`, which rejects any file whose client name ends in `.php`, `.phtml`, `.phar` and similar, even if the bytes are a valid image. The code was safer than the AI thought, but the test was asserting the wrong behaviour. I fixed the test to expect rejection and updated the README.

**How I caught it:** Writing the tests first and running the full suite, rather than trusting the AI's explanation. Lesson: AI is confident about framework behaviour that changes between versions. Check it against the real framework (tests, docs, `vendor/` source).
