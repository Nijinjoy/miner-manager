@extends('layouts.app')
@section('title', 'Security')
@section('content')
<div class="page-head">
    <div>
        <h1>Security</h1>
        <p class="muted" style="margin:0">Protect your account with a code from your phone, so a stolen password isn't enough.</p>
    </div>
    @if ($enabled)
        <span class="status-pill on"><span class="dot"></span> Two-factor is on</span>
    @else
        <span class="status-pill off"><span class="dot"></span> Two-factor is off</span>
    @endif
</div>

<div class="card" style="max-width:720px">
@if ($enabled)
    <h2>Two-factor authentication is protecting your account</h2>
    <p class="muted">Each time you log in, we'll ask for a code from your authenticator app.</p>
    <hr style="border:0;border-top:1px solid var(--border);margin:1.5rem 0">
    <h2>Turn it off</h2>
    <form method="POST" action="{{ route('two-factor.disable') }}" novalidate>
        @csrf @method('DELETE')
        <div class="field" style="max-width:340px">
            <label for="password">Confirm your password</label>
            <input id="password" class="input @error('password') is-invalid @enderror" type="password" name="password" autocomplete="current-password" required>
            @error('password')<div class="error">{{ $message }}</div>@enderror
        </div>
        <button class="btn btn-danger">Turn off two-factor</button>
    </form>
@else
    <ol class="steps">
        <li>
            <h2>Install an authenticator app</h2>
            <p class="muted" style="margin:0">Google Authenticator, Microsoft Authenticator, Authy or 1Password all work.</p>
        </li>
        <li>
            <h2>Scan this QR code</h2>
            {{-- SVG is generated server-side by bacon-qr-code from our own data, so it is safe to print raw. --}}
            <div class="qr">{!! $qrSvg !!}</div>
            <p class="muted small" style="margin:.75rem 0 .4rem">Can't scan it? Type this key into the app instead:</p>
            <div class="secret">
                <code>{{ $secret }}</code>
                <button type="button" class="btn btn-secondary btn-sm" data-copy="{{ $secret }}">Copy</button>
            </div>
        </li>
        <li>
            <h2>Enter the 6-digit code</h2>
            <form method="POST" action="{{ route('two-factor.confirm') }}" novalidate>
                @csrf
                <div class="field" style="max-width:260px">
                    <input class="input code @error('code') is-invalid @enderror" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" placeholder="000000" required>
                    @error('code')<div class="error">{{ $message }}</div>@enderror
                </div>
                <button class="btn btn-primary">Turn on two-factor</button>
            </form>
        </li>
    </ol>
@endif
</div>
@endsection
