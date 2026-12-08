<!DOCTYPE html>
<html lang="en">
<head>@include('partials.head')</head>
<body>
<div class="auth">
    <div class="auth-card">
        <div class="brand"><span class="brand-mark">⛏</span> {{ config('app.name') }}</div>
        @include('partials.alerts')
        @yield('content')
    </div>
</div>
</body>
</html>
