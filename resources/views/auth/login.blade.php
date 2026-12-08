@extends('layouts.app')
@section('title', 'Log in')
@section('content')
<h1>Log in</h1>
<form method="POST" action="{{ route('login') }}">
    @csrf
    <label>Email <input type="email" name="email" value="{{ old('email') }}" required autofocus></label>
    <label>Password <input type="password" name="password" required></label>
    <label><input type="checkbox" name="remember" value="1"> Remember me</label>
    <p><button>Log in</button></p>
</form>
@endsection
