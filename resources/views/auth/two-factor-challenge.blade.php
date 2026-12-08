@extends('layouts.app')
@section('title', 'Two-factor code')
@section('content')
<h1>Enter your 6-digit code</h1>
<form method="POST" action="{{ url('/two-factor-challenge') }}">
    @csrf
    <label>Code from your authenticator app
        <input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus>
    </label>
    <p><button>Verify</button></p>
</form>
@endsection
