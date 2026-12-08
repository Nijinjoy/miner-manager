<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PragmaRX\Google2FA\Google2FA;

/**
 * TOTP (RFC 6238) two-factor auth, compatible with Google Authenticator, Authy, 1Password...
 *
 * Setup: secret is generated and kept in the SESSION until the user proves their app
 * works by entering a valid code. Only then is it saved (encrypted) on the user.
 */
class TwoFactorController extends Controller
{
    public function __construct(private Google2FA $google2fa) {}

    public function show(Request $request): View
    {
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            return view('auth.two-factor', ['enabled' => true]);
        }

        $secret = $request->session()->get('2fa.pending_secret')
            ?? tap($this->google2fa->generateSecretKey(32), fn ($s) => $request->session()->put('2fa.pending_secret', $s));

        $otpauth = $this->google2fa->getQRCodeUrl(config('app.name'), $user->email, $secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200), new SvgImageBackEnd)))->writeString($otpauth);

        return view('auth.two-factor', ['enabled' => false, 'secret' => $secret, 'qrSvg' => $svg]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'digits:6']]);

        $secret = $request->session()->get('2fa.pending_secret');

        if (! $secret || ! $this->google2fa->verifyKey($secret, $request->input('code'), 1)) {
            throw ValidationException::withMessages(['code' => 'That code is not valid. Try again.']);
        }

        $request->user()->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ])->save();

        $request->session()->forget('2fa.pending_secret');

        return redirect()->route('two-factor.show')->with('status', 'Two-factor authentication is on.');
    }

    public function disable(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);

        $request->user()->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        return redirect()->route('two-factor.show')->with('status', 'Two-factor authentication is off.');
    }

    public function challengeForm(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('login.id')) {
            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge');
    }

    public function challenge(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'digits:6']]);

        $user = User::find($request->session()->get('login.id'));

        if (! $user || ! $user->hasTwoFactorEnabled()) {
            return redirect()->route('login');
        }

        $code = $request->input('code');

        // window=1 allows +/- 30s clock drift. Cache::add() makes each code single-use (no replay).
        $valid = $this->google2fa->verifyKey($user->two_factor_secret, $code, 1)
            && Cache::add("2fa-used:{$user->id}:{$code}", true, now()->addMinutes(2));

        if (! $valid) {
            throw ValidationException::withMessages(['code' => 'That code is not valid.']);
        }

        $remember = (bool) $request->session()->pull('login.remember', false);
        $request->session()->forget('login.id');

        Auth::login($user, $remember);
        $request->session()->regenerate();

        return redirect()->intended(route('miners.index'));
    }
}
