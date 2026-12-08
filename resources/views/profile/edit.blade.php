@extends('layouts.app')
@section('title', 'Profile')
@section('content')
<div class="page-head">
    <div>
        <h1>Profile</h1>
        <p class="muted" style="margin:0">Your account details and profile picture.</p>
    </div>
</div>

<div class="card" style="max-width:720px">
    <div class="profile-row">
        <div id="avatar-preview">
            @if ($user->avatar_path)
                <img src="{{ route('profile.avatar.show') }}" alt="Your profile picture" class="avatar lg">
            @else
                <span class="avatar lg">{{ strtoupper(mb_substr($user->name, 0, 1)) }}</span>
            @endif
        </div>
        <div>
            <div style="font-weight:700;font-size:1.15rem">{{ $user->name }}</div>
            <div class="muted">{{ $user->email }}</div>
            <div class="muted small">Member since {{ $user->created_at->format('j M Y') }}</div>
        </div>
    </div>

    <hr style="border:0;border-top:1px solid var(--border);margin:1.5rem 0">

    <h2>Change profile picture</h2>
    <form method="POST" action="{{ route('profile.avatar.update') }}" enctype="multipart/form-data">
        @csrf
        <label class="dropzone">
            <input id="avatar-input" type="file" name="avatar" accept="image/jpeg,image/png,image/webp" required>
            <div><strong>Click to choose a picture</strong></div>
            <div class="small" id="avatar-filename">JPG, PNG or WebP, up to 2 MB</div>
        </label>
        @error('avatar')<div class="error">{{ $message }}</div>@enderror
        <p class="hint">We resize it to 512 px and save a clean copy. Your original file is never stored.</p>
        <button id="avatar-submit" class="btn btn-primary" style="margin-top:.5rem">Upload picture</button>
    </form>
</div>
@endsection
