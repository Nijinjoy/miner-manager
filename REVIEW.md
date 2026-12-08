# Part 2: Code review

## Original

```php
public function updatePool(Request $request, $minerId)
{
    $miner = Miner::find($minerId);
    $miner->pool_url = $request->pool_url;
    $miner->worker = $request->worker;
    $miner->save();
    return back();
}

public function avatar(Request $request)
{
    $file = $request->file('avatar');
    $file->move(public_path('uploads'), $file->getClientOriginalName());
    return back();
}
```

## Problems in `updatePool`

1. **No authorization (IDOR).** Any logged-in user can send any `$minerId` and redirect someone else's hashrate to their own pool. This is the most serious bug: it is direct theft.
2. **`find()` can return `null`.** A wrong id gives "Attempt to assign property on null", a 500 error instead of a 404. Use route model binding or `findOrFail()`.
3. **No validation.** `pool_url` can be empty, `null`, `http://...`, `javascript:...`, or a 10 MB string. If the field is missing, the pool is set to `null` and the miner stops working.
4. **Stored XSS risk.** The unvalidated value is shown later in the UI and maybe pushed to the miner. Blade's `{{ }}` escapes it, but nothing stops other consumers (APIs, firmware configs) from trusting it.
5. **`$request->pool_url` magic property** reads from the query string, body, or JSON, whatever is there. Use `$request->validated()`.
6. **Changes `worker` too.** The method is called `updatePool` but silently changes a second field, also without validation. (The column name `worker` may also be wrong; the spec says "worker name".) Only change what the endpoint is for.
7. **No audit log.** No record of who changed the pool, from where, from what to what. For a pool hijack that is the first thing you need.
8. **No rate limiting.** A stolen session can flip hundreds of miners in a second.
9. **No transaction.** Once an audit row is added, the update and the log must succeed or fail together.
10. **`back()` depends on the Referer header** and gives no feedback. Redirect to a named route with a flash message.
11. **No type hints / route method.** `$minerId` is untyped. The route should be `PATCH` behind `auth` and CSRF (we cannot see the route, but it is worth asking).

## Problems in `avatar`

1. **Remote code execution.** `getClientOriginalName()` is attacker-controlled. Upload `shell.php` and it lands in `public/uploads/shell.php`, then `GET /uploads/shell.php?cmd=id` runs code on the server. Same with `.phtml`, `.phar`, or a `.htaccess` file on Apache.
2. **No validation at all.** Any type, any size. Huge files can fill the disk (DoS).
3. **Stored in `public/`.** Everything there is served directly by the web server, and PHP files there are executed.
4. **Trusting the extension is not enough anyway.** `avatar.jpg` can be PHP or HTML. An uploaded `.html` or `.svg` served from your own domain is stored XSS that can steal sessions.
5. **Name collisions / overwrite.** Two users uploading `avatar.jpg` overwrite each other. A user can deliberately overwrite another user's file or a static asset with the same name.
6. **No null / `isValid()` check.** No file in the request means "Call to a member function move() on null", a 500.
7. **Not linked to the user.** The file is saved but nothing records whose avatar it is. Old avatars are never deleted.
8. **Polyglots.** Even a real image can carry PHP in its EXIF comment or after the image data. If anything ever `include`s it, or the server is misconfigured, it runs.
9. **No rate limit**, `back()` again, no feedback.

## Fixed version

```php
// routes/web.php
Route::middleware('auth')->group(function () {
    Route::patch('/miners/{miner}/pool', [MinerController::class, 'updatePool'])
        ->middleware('throttle:pool-update')->name('miners.pool.update');
    Route::post('/profile/avatar', [AvatarController::class, 'update'])
        ->middleware('throttle:avatar')->name('profile.avatar.update');
});

// MinerController
public function updatePool(UpdateMinerPoolRequest $request, Miner $miner): RedirectResponse
{
    // UpdateMinerPoolRequest::authorize() => $this->user()->can('update', $miner) => 403 if not owner
    // UpdateMinerPoolRequest::rules()     => ['pool_url' => ['required', 'string', new StratumUrl]]
    $newUrl = $request->validated('pool_url');
    $oldUrl = $miner->pool_url;

    if ($newUrl === $oldUrl) {
        return redirect()->route('miners.index')->with('status', 'Pool URL unchanged.');
    }

    DB::transaction(function () use ($miner, $request, $oldUrl, $newUrl) {
        $miner->update(['pool_url' => $newUrl]);

        PoolChangeLog::create([
            'miner_id'     => $miner->id,
            'user_id'      => $request->user()->id,
            'old_pool_url' => $oldUrl,
            'new_pool_url' => $newUrl,
            'ip_address'   => $request->ip(),
            'user_agent'   => substr((string) $request->userAgent(), 0, 255),
        ]);
    });

    return redirect()->route('miners.index')->with('status', 'Pool URL updated.');
}

// AvatarController
public function update(Request $request, AvatarProcessor $processor): RedirectResponse
{
    $request->validate([
        'avatar' => ['required', 'file', 'max:2048', 'mimes:jpg,jpeg,png,webp',
                     'dimensions:max_width=4000,max_height=4000'],
    ]);

    try {
        // Decodes with GD, re-encodes to a fresh JPEG (drops any hidden payload),
        // saves as avatars/<uuid>.jpg on the PRIVATE disk (storage/app/private).
        $path = $processor->store($request->file('avatar'));
    } catch (RuntimeException) {
        return back()->withErrors(['avatar' => 'The avatar must be a real JPG, PNG or WebP image.']);
    }

    $user = $request->user();
    $old = $user->avatar_path;
    $user->forceFill(['avatar_path' => $path])->save();
    if ($old) {
        Storage::disk('local')->delete($old);
    }

    return redirect()->route('profile.edit')->with('status', 'Avatar updated.');
}
```

If `worker` really does need to be editable, it gets its own validated field (`regex:/^[A-Za-z0-9._-]+$/`, max length) and its own audit entry, not a silent side effect of `updatePool`.

Full working code: `app/Http/Controllers/MinerController.php`, `app/Http/Requests/UpdateMinerPoolRequest.php`, `app/Policies/MinerPolicy.php`, `app/Rules/StratumUrl.php`, `app/Http/Controllers/AvatarController.php`, `app/Services/AvatarProcessor.php`.
