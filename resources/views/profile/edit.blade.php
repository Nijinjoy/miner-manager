@extends('layouts.app')
@section('title', 'Profile')
@section('content')
<h1>Profile</h1>
<p>{{ $user->name }} &lt;{{ $user->email }}&gt;</p>

@if ($user->avatar_path)
    <img src="{{ route('profile.avatar.show') }}" alt="Avatar" width="128" height="128" style="object-fit: cover; border-radius: 50%;">
@endif

<form method="POST" action="{{ route('profile.avatar.update') }}" enctype="multipart/form-data">
    @csrf
    <label>Profile picture (JPG, PNG or WebP, max 2 MB)
        <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" required>
    </label>
    <p><button>Upload</button></p>
</form>
@endsection
