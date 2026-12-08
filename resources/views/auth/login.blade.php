@extends('layouts.auth')
@section('title', 'Log in')
@section('content')
<h1>Welcome back</h1>
<p class="sub">Log in to manage your miners.</p>
<form method="POST" action="{{ route('login') }}" novalidate>
    @csrf
    <div class="field">
        <label for="email">Email</label>
        <input id="email" class="input @error('email') is-invalid @enderror" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required autofocus>
        @error('email')<div class="error">{{ $message }}</div>@enderror
    </div>
    <div class="field">
        <label for="password">Password</label>
        <input id="password" class="input @error('password') is-invalid @enderror" type="password" name="password" autocomplete="current-password" required>
        @error('password')<div class="error">{{ $message }}</div>@enderror
    </div>
    <div class="field"><label class="check"><input type="checkbox" name="remember" value="1"> Keep me logged in</label></div>
    <button class="btn btn-primary btn-block">Log in</button>
</form>
<p class="auth-foot">New here? <a href="{{ route('register') }}">Create an account</a></p>
@endsection
