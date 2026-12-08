@extends('layouts.app')
@section('title', 'Two-factor authentication')
@section('content')
<h1>Two-factor authentication</h1>
@if ($enabled)
    <p>2FA is <strong>on</strong> for your account.</p>
    <form method="POST" action="{{ route('two-factor.disable') }}">
        @csrf @method('DELETE')
        <label>Confirm your password to turn it off <input type="password" name="password" required></label>
        <p><button>Turn off 2FA</button></p>
    </form>
@else
    <p>Scan this QR code with Google Authenticator, Authy or 1Password, then enter the 6-digit code.</p>
    {{-- SVG is generated server-side by bacon-qr-code from our own data, so it is safe to print raw. --}}
    <div>{!! $qrSvg !!}</div>
    <p>Or enter this key manually: <code>{{ $secret }}</code></p>
    <form method="POST" action="{{ route('two-factor.confirm') }}">
        @csrf
        <label>Code <input name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></label>
        <p><button>Turn on 2FA</button></p>
    </form>
@endif
@endsection
