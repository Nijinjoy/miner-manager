@extends('layouts.auth')
@section('title', 'Create account')
@section('content')
<h1>Create your account</h1>
<p class="sub">Start managing your mining fleet in a minute.</p>
<form method="POST" action="{{ route('register') }}" novalidate>
    @csrf
    <div class="field">
        <label for="name">Name</label>
        <input id="name" class="input @error('name') is-invalid @enderror" name="name" value="{{ old('name') }}" autocomplete="name" required autofocus>
        @error('name')<div class="error">{{ $message }}</div>@enderror
    </div>
    <div class="field">
        <label for="email">Email</label>
        <input id="email" class="input @error('email') is-invalid @enderror" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required>
        @error('email')<div class="error">{{ $message }}</div>@enderror
    </div>
    <div class="field">
        <label for="password">Password</label>
        <input id="password" class="input @error('password') is-invalid @enderror" type="password" name="password" autocomplete="new-password" minlength="12" required>
        <div class="hint">At least 12 characters. A short sentence works well.</div>
        @error('password')<div class="error">{{ $message }}</div>@enderror
    </div>
    <div class="field">
        <label for="password_confirmation">Confirm password</label>
        <input id="password_confirmation" class="input" type="password" name="password_confirmation" autocomplete="new-password" required>
    </div>
    <button class="btn btn-primary btn-block">Create account</button>
</form>
<p class="auth-foot">Already have an account? <a href="{{ route('login') }}">Log in</a></p>
@endsection
