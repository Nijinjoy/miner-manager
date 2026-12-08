<!DOCTYPE html>
<html lang="en">
<head>@include('partials.head')</head>
<body>
<header class="topbar">
    <div class="inner">
        <a href="{{ route('miners.index') }}" class="brand"><span class="brand-mark">⛏</span> {{ config('app.name') }}</a>
        <nav class="nav">
            <a href="{{ route('miners.index') }}" @class(['active' => request()->routeIs('miners.*')])>Miners</a>
            <a href="{{ route('profile.edit') }}" @class(['active' => request()->routeIs('profile.*')])>Profile</a>
            <a href="{{ route('two-factor.show') }}" @class(['active' => request()->routeIs('two-factor.*')])>Security</a>
        </nav>
        <div class="user">
            @if (auth()->user()->avatar_path)
                <img src="{{ route('profile.avatar.show') }}" alt="" class="avatar">
            @else
                <span class="avatar">{{ strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
            @endif
            <span class="name">{{ auth()->user()->name }}</span>
            <form method="POST" action="{{ route('logout') }}">@csrf <button class="link-btn">Log out</button></form>
        </div>
    </div>
</header>
<main class="container">
    @include('partials.alerts')
    @yield('content')
</main>
</body>
</html>
