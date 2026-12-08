# How it works, step by step

A walkthrough of every process in the app, in the order a request travels through the code. Use it to prepare for the interview: for each process you can say **what happens**, **which file does it**, and **why it is done that way**.

---

## 1. Registration

**Files:** `routes/web.php`, `app/Http/Controllers/Auth/RegisterController.php`, `resources/views/auth/register.blade.php`, `app/Models/User.php`

1. The user opens `GET /register`. The route is inside the `guest` middleware group, so a logged-in user is sent away.
2. They submit the form to `POST /register`. The `throttle:login` middleware allows only 5 tries a minute per email and IP.
3. `RegisterController::store()` validates the input:
   - name required, max 100 characters
   - email valid and not already used (`unique:users,email`)
   - password at least 12 characters, typed twice (`confirmed`), and not in a known data breach (`Password::uncompromised()` checks the Have I Been Pwned list without sending the password itself)
4. `User::create($data)` saves the user. The password is hashed automatically by the `'password' => 'hashed'` cast in `User.php` (bcrypt by default).
5. `Auth::login($user)` logs them in, then `session()->regenerate()` gives them a new session ID.
6. They are redirected to the miners page.

**Why regenerate the session?** It stops *session fixation*, where an attacker plants a session ID in a victim's browser before login and then reuses it after.

**Why is `two_factor_secret` not fillable?** `User.php` only lists `name, email, password` as fillable. Someone posting `two_factor_secret=...` in the register form can't set it.

---

## 2. Login (without 2FA)

**Files:** `app/Http/Controllers/Auth/LoginController.php`, `app/Providers/AppServiceProvider.php` (the `login` rate limiter)

1. `POST /login` goes through `throttle:login` (5 per minute per email and IP). This slows down password guessing.
2. `LoginController::store()` validates that email and password are present.
3. It looks up the user by email and checks the password with `Hash::check()`.
4. If either is wrong, it returns the **same** error message ("These credentials do not match"), so an attacker can't tell which emails are registered.
5. If the user does **not** have 2FA on, it calls `Auth::login()`, regenerates the session, and redirects.
6. **Logout** (`POST /logout`, `destroy()`) logs out, invalidates the session, and creates a new CSRF token.

---

## 3. Two-factor authentication (TOTP)

**Files:** `app/Http/Controllers/Auth/TwoFactorController.php`, `resources/views/auth/two-factor.blade.php`, `resources/views/auth/two-factor-challenge.blade.php`, package `pragmarx/google2fa`, package `bacon/bacon-qr-code`

**What TOTP is:** The server and the user's phone share a secret. Both compute a 6-digit code from the secret plus the current time (it changes every 30 seconds). If the codes match, the user has the phone. It works with Google Authenticator, Authy, 1Password and others.

### 3a. Turning 2FA on

1. The logged-in user opens `GET /two-factor` (`show()`).
2. The server generates a random secret and keeps it **only in the session** for now, not in the database.
3. It builds an `otpauth://` link from the app name, the user's email and the secret, and turns it into a QR code (SVG).
4. The user scans the QR code with their phone app.
5. They type the 6-digit code into the form, which sends `POST /two-factor` (`confirm()`).
6. The server checks the code against the secret in the session. `window = 1` allows the phone's clock to be off by up to 30 seconds.
7. Only if the code is correct does it save the secret to the user (`forceFill` + `save`) and set `two_factor_confirmed_at`.

**Why keep the secret in the session first?** If the user closes the page before scanning, nothing is saved, so they can't lock themselves out with a secret their phone never got.

**How is the secret protected?** `User.php` casts `two_factor_secret` as `encrypted`. It is stored in the database encrypted with the `APP_KEY`, and it is in `#[Hidden]` so it never appears in JSON output. A test (`test_secret_is_encrypted_at_rest`) checks the raw database value is not the plain secret.

### 3b. Logging in with 2FA

1. The user submits email and password as normal.
2. `LoginController` sees `hasTwoFactorEnabled()` is true. It does **not** log them in. Instead it stores `login.id` (and the "remember me" choice) in the session and redirects to `/two-factor-challenge`.
3. The challenge page asks for the code. `POST /two-factor-challenge` is limited to 5 tries a minute (`two-factor` rate limiter), because a 6-digit code could otherwise be brute-forced.
4. `challenge()` loads the user from `login.id` and checks the code.
5. It also runs `Cache::add("2fa-used:{user}:{code}", ...)`. `Cache::add` only succeeds if the key does not exist yet, so **each code can be used only once**. A code stolen by someone looking over your shoulder can't be reused.
6. If both checks pass, it removes `login.id`, logs the user in, and regenerates the session.

### 3c. Turning 2FA off

`DELETE /two-factor` (`disable()`) asks for the current password (`current_password` rule) before clearing the secret. A stolen, unlocked laptop alone isn't enough to remove 2FA.

**What I would add next:** recovery codes (8 one-time codes, stored hashed) for a lost phone, and asking for a fresh code before sensitive actions like pool changes.

---

## 4. Adding a miner

**Files:** `app/Http/Controllers/MinerController.php` (`store`), `app/Http/Requests/StoreMinerRequest.php`, `app/Rules/StratumUrl.php`, `app/Models/Miner.php`

1. The logged-in user fills in the form on `/miners` and submits `POST /miners`. The route is inside the `auth` middleware group.
2. Laravel runs `StoreMinerRequest` **before** the controller code:
   - `name`: required, max 100
   - `ip_address`: must be a valid IPv4 or IPv6 address (`ip` rule)
   - `pool_url`: must pass `StratumUrl` (see section 6)
   - `worker_name`: letters, numbers, dot, underscore and dash only, max 100
3. If anything fails, the user is sent back with error messages and nothing is saved.
4. The controller calls `$request->user()->miners()->create($request->validated())`.
   - Because it is created **through the user's relationship**, `user_id` is always the logged-in user.
   - `user_id` is not in `$fillable` in `Miner.php`, so even if someone posts `user_id=5`, it is ignored.
   - `validated()` only returns the fields that have rules, so extra junk fields are dropped.

**Test:** `test_store_assigns_miner_to_logged_in_user_even_if_user_id_is_posted`.

---

## 5. Changing a miner's pool URL (the main process)

**Files:** `routes/web.php`, `app/Http/Requests/UpdateMinerPoolRequest.php`, `app/Policies/MinerPolicy.php`, `app/Http/Controllers/MinerController.php` (`updatePool`), `app/Models/PoolChangeLog.php`

The request is `PATCH /miners/{miner}/pool` with one field, `pool_url`. It passes through these steps, in order:

1. **Logged in?** The `auth` middleware. A guest is redirected to `/login`.
2. **Rate limit.** The `throttle:pool-update` middleware (section 7). Too many requests get HTTP 429.
3. **Does the miner exist?** *Route model binding*: because the controller asks for `Miner $miner`, Laravel loads the miner by ID from the URL. If it doesn't exist, the answer is 404 automatically. (This is the fix for `Miner::find()` returning `null` in the review code.)
4. **Is it your miner?** `UpdateMinerPoolRequest::authorize()` calls `$this->user()->can('update', $miner)`. Laravel finds `MinerPolicy::update()`, which returns `$miner->user_id === $user->id`. If false, the answer is **403 Forbidden** and nothing else runs.
5. **Is the URL valid?** `rules()` runs `StratumUrl`. Invalid means a validation error, and the miner is not changed.
6. **Controller runs.** It takes the new URL from `validated('pool_url')` and remembers the old one.
7. If the new URL is the same as the old one, it just says "unchanged" and writes no log.
8. Inside `DB::transaction(...)`:
   - it updates the miner's `pool_url`
   - it creates a `PoolChangeLog` row (section 8)
   If either fails, **both** are rolled back, so you never get a change without a log entry or a log entry without a change.
9. It redirects to `/miners` with a "Pool URL updated" message.

**Only `pool_url` can change.** Even if the request also sends `worker_name` or `user_id`, they are not in the rules, so `validated()` doesn't include them. Test: `test_only_pool_url_can_be_changed_through_this_endpoint`.

**Why authorize in the FormRequest?** `authorize()` runs before validation, so a stranger can't even learn what the validation rules are for someone else's miner. They just get 403.

---

## 6. Validating the pool URL

**File:** `app/Rules/StratumUrl.php`

A simple `str_starts_with($url, 'stratum+tcp://')` is not enough. `stratum+tcp://anything at all\nX: y` would pass. So the rule checks every part:

1. It must be a string, at most 255 characters, with **no whitespace** (blocks newline injection).
2. `parse_url()` splits it into parts. If it can't be parsed, it fails.
3. **Scheme** must be `stratum+tcp` or `stratum+ssl` (upper case is accepted too).
4. **Host** and **port** must both be present.
5. **No username or password** (`user:pass@host`). Credentials don't belong in a pool URL, and `@` tricks can hide the real host.
6. **No query string, fragment, or path** beyond `/`.
7. The host must be a valid IP address or a valid hostname with a dot in it.
8. The port must be between 1 and 65535.

**Test:** `test_invalid_pool_urls_are_rejected` tries 8 bad URLs (http, no port, no scheme, credentials, `javascript:`, newline, port 70000, query string). `test_valid_pool_urls_are_accepted` checks good ones still work.

---

## 7. Rate limiting

**Files:** `app/Providers/AppServiceProvider.php`, `routes/web.php`

Limiters are defined once in `AppServiceProvider::boot()` with `RateLimiter::for(...)` and attached to routes with `->middleware('throttle:name')`.

| Limiter | Limit | Used on | Why |
|---|---|---|---|
| `pool-update` | 10/min and 50/day per user, 30/min per IP | `PATCH /miners/{miner}/pool` | A stolen session can't move a whole farm to an attacker's pool in one burst |
| `login` | 5/min per email + IP | `POST /login`, `POST /register` | Slows password guessing |
| `two-factor` | 5/min per pending user + IP | `POST /two-factor-challenge` | A 6-digit code has only a million options; this makes guessing impractical |
| `avatar` | 5/min per user | `POST /profile/avatar` | Stops filling the disk with uploads |

When a limit is hit, Laravel answers **429 Too Many Requests**. Counters are stored in the cache.

**Test:** `test_pool_update_endpoint_is_rate_limited` sends 10 changes (all OK), then the 11th gets 429.

---

## 8. Audit log

**Files:** `database/migrations/2026_12_08_000003_create_pool_change_logs_table.php`, `app/Models/PoolChangeLog.php`, `MinerController::updatePool`

Every pool change writes one row with:

| Column | Value |
|---|---|
| `user_id` | who made the change |
| `miner_id` | which miner |
| `old_pool_url` | the URL before |
| `new_pool_url` | the URL after |
| `ip_address` | `$request->ip()` |
| `user_agent` | the browser, cut to 255 characters |
| `created_at` | the time |

How it is protected:

1. **Same transaction** as the change (section 5, step 8).
2. **Can't be edited or deleted through the app.** `PoolChangeLog::booted()` throws an exception on `updating` and `deleting`. Test: `test_audit_log_rows_cannot_be_edited`.
3. **No foreign key cascade.** If a miner or user is deleted, their log rows stay.
4. No `updated_at` column (`UPDATED_AT = null`), because rows are never updated.

**Real-world notes to mention:**
- Behind a load balancer or Cloudflare, `$request->ip()` would be the balancer's IP. Configure `trustProxies` so it reads the real client IP from `X-Forwarded-For`.
- Someone with direct database access could still change rows. For stronger protection, also send audit events to an external, append-only log (e.g. a SIEM or a write-only log bucket).

---

## 9. Profile picture upload

**Files:** `app/Http/Controllers/AvatarController.php`, `app/Services/AvatarProcessor.php`, `resources/views/profile/edit.blade.php`, `deploy/nginx-miner-manager.conf`

**The danger:** An attacker uploads `shell.php` (or the same code renamed `shell.jpg`). If the server saves it in `public/` and the web server runs it as PHP, the attacker can run any command on your server.

**What happens on upload (`POST /profile/avatar`):**

1. `auth` middleware and the `avatar` rate limit.
2. **Validation** in `AvatarController::update()`:
   - `file`, max 2 MB
   - `mimes:jpg,jpeg,png,webp`: Laravel reads the **first bytes of the file** (its "magic bytes") to work out the real type. A PHP file renamed `.jpg` is detected as text and rejected. Laravel also refuses any file whose name ends in `.php`, `.phtml`, `.phar`.
   - `dimensions:max_width=4000,max_height=4000`: stops "decompression bombs" (a tiny file that expands into a gigantic image and eats all memory).
3. **`AvatarProcessor::store()`**:
   1. `getimagesizefromstring()` must recognise it as JPEG, PNG or WebP.
   2. `imagecreatefromstring()` (GD) must be able to actually decode the pixels.
   3. It creates a **brand-new image** and copies the pixels into it, resizing to at most 512 px.
   4. It saves that new image as a JPEG. Only pixels survive. Anything hidden in the original (PHP code after the image data, in EXIF, in comments) is **thrown away**.
   5. It names the file `avatars/<random-uuid>.jpg`. The name and extension are chosen by us, never from the user's file name.
   6. It saves it on the `local` disk, which is `storage/app/private`. That folder is **outside** `public/`, so the web server can't serve it directly at all.
4. The path is saved on the user with `forceFill` (it's not fillable), and the old avatar file is deleted.

**How the picture is shown (`GET /profile/avatar`, `AvatarController::show()`):**
The controller reads the file and sends it with:
- `Content-Type: image/jpeg` (fixed, never guessed)
- `X-Content-Type-Options: nosniff` (the browser must not guess another type, such as HTML)
- `Content-Security-Policy: default-src 'none'` (even if opened directly, nothing in it can run)

**Last layer, the web server:** the nginx config only passes `public/index.php` to PHP. Any other `.php` URL gets 404. So even if a PHP file somehow landed in `public/`, it would not run.

**Tests (`tests/Feature/AvatarUploadTest.php`):**

| Test | Attack | Result |
|---|---|---|
| `test_php_file_renamed_to_jpg_is_rejected` | `<?php system(...) ?>` saved as `shell.jpg` | Rejected, nothing stored |
| `test_gif_header_polyglot_is_rejected` | `GIF89a<?php ...`, fake GIF header + PHP | Rejected |
| `test_real_jpeg_with_appended_php_is_neutralised` | A real JPEG with PHP added at the end, named `evil.php.jpg` | Accepted, but the stored file has no `<?php`, has a random name, and is a clean JPEG |
| `test_php_extension_is_rejected_even_with_image_content` | Real image named `avatar.php` | Rejected |
| `test_avatar_is_not_stored_in_public_and_is_served_with_safe_headers` | Normal PNG | Not in `public/`, served with `nosniff` |
| `test_oversized_file_is_rejected` | 5 MB file | Rejected |

---

## 10. The feature tests

**Folder:** `tests/Feature`. Run with `php artisan test`.

How they work:
- `RefreshDatabase` gives every test an empty in-memory SQLite database (set in `phpunit.xml`), so tests don't affect each other.
- `User::factory()` and `Miner::factory()` (`database/factories/`) create fake users and miners.
- `$this->actingAs($user)` pretends that user is logged in.
- `$this->patch(...)`, `$this->post(...)` send real requests through the whole app: middleware, policy, validation, controller.
- `assertForbidden()`, `assertStatus(429)`, `assertSessionHasErrors()`, `assertDatabaseHas()` check the result.
- `Storage::fake('local')` swaps the disk for a temporary fake one, so upload tests don't write real files.

**The two required tests, explained:**

1. **A user cannot change another user's miner** (`MinerPoolUpdateTest::test_user_cannot_change_another_users_miner`): create owner and attacker, give the miner to the owner, log in as the attacker, send the pool change. Expect **403**, the URL is still the old one, and the audit log is empty.
2. **A fake image is rejected or neutralised** (`AvatarUploadTest`): the PHP-as-jpg test proves *rejected*; the real-JPEG-with-PHP test proves *neutralised*.

All 30 tests (106 assertions) pass.

---

## 11. Code review (Part 2)

**File:** `REVIEW.md`

How to talk through it in the interview, most serious first:

**`updatePool`**
1. **No ownership check.** Any user can redirect anyone's miners to their own pool and steal the hashrate. Fix: policy + `authorize()`.
2. **`find()` returns null** for a bad ID, so the next line crashes with a 500. Fix: route model binding gives a 404.
3. **No validation.** The URL could be empty, `http://...`, or huge. Fix: FormRequest + `StratumUrl`.
4. **It also changes `worker`**, silently and unvalidated. Fix: only change what the endpoint is named for.
5. **No audit log, no rate limit, no transaction.** Fix: sections 7 and 8.
6. **`back()`** depends on the Referer header. Fix: redirect to a named route with a message.

**`avatar`**
1. **Remote code execution.** It keeps the user's file name and saves it in `public/uploads`. Uploading `shell.php` and visiting `/uploads/shell.php` runs it. Fix: random name, private disk, re-encode.
2. **No validation** of type or size. Fix: `mimes`, `max`, `dimensions`.
3. **Overwrite.** Two users uploading `avatar.jpg` overwrite each other. Fix: UUID names.
4. **HTML/SVG uploads** served from your own domain are stored XSS. Fix: only JPG/PNG/WebP, re-encoded, `nosniff`.
5. **No null check**: a request without a file crashes. Fix: `required` rule.
6. **Not linked to the user**, old files never deleted. Fix: save `avatar_path`, delete the old one.

---

## 12. Deployment (Part 3)

**Files:** `README.md` ("Deployment"), `deploy/nginx-miner-manager.conf`

In the order you would do it on a fresh Ubuntu server:

1. **Lock down SSH.** Create a `deploy` user with an SSH key. Turn off password login and root login. Install `unattended-upgrades` (automatic security updates) and `fail2ban` (bans IPs that keep failing SSH).
2. **Firewall (`ufw`).** Deny everything incoming, then allow only SSH (22), HTTP (80) and HTTPS (443). The database listens only on `127.0.0.1` and is never opened.
3. **Install the stack.** nginx, PHP 8.3-FPM with the needed extensions, MySQL, Composer. Create a database user with rights on this one database only.
4. **Put the code in place.** `/var/www/miner-manager`, owned by `deploy`. PHP runs as `www-data`, which can **read** the code but **write** only to `storage/` and `bootstrap/cache`. So a hacked PHP process can't change the app's code.
5. **Configure.** `.env` with `APP_DEBUG=false` (never show stack traces in production), secure cookies, mode `640`.
6. **Build.** `composer install --no-dev`, `php artisan migrate --force`, cache config/routes/views. Queue worker under systemd, scheduler in cron.
7. **nginx.** Document root is `public/` only. Only `index.php` runs as PHP. Dotfiles like `.env` and `.git` are blocked. Security headers are added.
8. **SSL.** `certbot --nginx` gets a free Let's Encrypt certificate, sets up the HTTP to HTTPS redirect, and renews automatically.

---

## 13. Backups (Part 3)

**File:** `README.md` ("Backups the web server can't read or delete")

**Goal:** if an attacker gets into the web server (as `www-data`, or even as root), they can't read old backups and can't delete them.

1. **Backups run as root**, from a root-only script, using a **read-only** database user whose password only root can read. `www-data` can't see the script or the password.
2. **Encrypted with a public key** (`age`). The server only has the public key, which can lock but not unlock. The private key is kept offline. So the server can **make** backups but can't **read** them.
3. **Uploaded off-site** to S3-compatible storage using a key that can only upload (no read, list or delete).
4. **Object Lock** (compliance mode, 30 days) on the bucket: nobody, not even the account owner, can delete or overwrite a backup until the lock ends. This beats ransomware that tries to wipe backups.
   - Other option: a separate backup server **pulls** the data using BorgBackup in append-only mode, so the web server holds no backup credentials at all.
5. **Check it works.** Alert if no backup arrives within 26 hours. Test a full restore once a month.

---

## 14. AI workflow (Part 4)

**File:** `README.md` ("AI workflow")

What happened: the AI wrote a test expecting a real JPEG named `avatar.php` to be **accepted** and safely renamed. Running the tests showed it was **rejected**. Reading Laravel's source (`validateMimes()` calls `shouldBlockPhpUpload()`) showed why: Laravel refuses PHP file extensions in the `mimes` rule. The test was fixed to expect rejection.

How to explain the lesson: the AI was confident about framework behaviour that changes between versions. Running real tests and checking the framework's source caught it. Rewrite this section in your own words before you hand it in.
