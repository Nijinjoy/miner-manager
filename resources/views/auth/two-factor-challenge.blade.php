@extends('layouts.auth')
@section('title', 'Verification code')
@section('content')
<h1>Two-step verification</h1>
<p class="sub">Open your authenticator app and enter the 6-digit code for {{ config('app.name') }}.</p>
<form method="POST" action="{{ url('/two-factor-challenge') }}" novalidate>
    @csrf
    <div class="field">
        <label for="code" class="sr-only">Code</label>
        <input id="code" class="input code @error('code') is-invalid @enderror" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" placeholder="000000" required autofocus>
        @error('code')<div class="error">{{ $message }}</div>@enderror
    </div>
    <button class="btn btn-primary btn-block">Verify and log in</button>
</form>
<p class="auth-foot"><a href="{{ route('login') }}">Back to log in</a></p>
@endsection
