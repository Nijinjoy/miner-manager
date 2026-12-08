@extends('layouts.app')
@section('title', 'Register')
@section('content')
<h1>Register</h1>
<form method="POST" action="{{ route('register') }}">
    @csrf
    <label>Name <input name="name" value="{{ old('name') }}" required></label>
    <label>Email <input type="email" name="email" value="{{ old('email') }}" required></label>
    <label>Password (12+ chars) <input type="password" name="password" required></label>
    <label>Confirm password <input type="password" name="password_confirmation" required></label>
    <p><button>Create account</button></p>
</form>
@endsection
