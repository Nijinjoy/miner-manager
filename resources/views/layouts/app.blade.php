<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }} · @yield('title')</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 900px; margin: 2rem auto; padding: 0 1rem; color: #222; }
        nav { display: flex; gap: 1rem; align-items: center; border-bottom: 1px solid #ddd; padding-bottom: .75rem; margin-bottom: 1.5rem; }
        nav form { margin-left: auto; }
        input, button { font: inherit; padding: .35rem .5rem; }
        label { display: block; margin: .5rem 0 .2rem; }
        table { width: 100%; border-collapse: collapse; } td, th { border-bottom: 1px solid #eee; padding: .4rem; text-align: left; vertical-align: top; }
        .status { background: #e8f5e9; padding: .5rem .75rem; border-radius: 4px; }
        .errors { background: #fdecea; padding: .5rem .75rem; border-radius: 4px; }
    </style>
</head>
<body>
<nav>
    <strong>{{ config('app.name') }}</strong>
    @auth
        <a href="{{ route('miners.index') }}">Miners</a>
        <a href="{{ route('profile.edit') }}">Profile</a>
        <a href="{{ route('two-factor.show') }}">2FA</a>
        <form method="POST" action="{{ route('logout') }}">@csrf <button>Log out</button></form>
    @else
        <a href="{{ route('login') }}">Log in</a>
        <a href="{{ route('register') }}">Register</a>
    @endauth
</nav>

@if (session('status')) <p class="status">{{ session('status') }}</p> @endif
@if ($errors->any())
    <div class="errors"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

@yield('content')
</body>
</html>
