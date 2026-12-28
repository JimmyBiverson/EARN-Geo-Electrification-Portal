<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b3446">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" href="/earn-192.png">
    <title>@yield('title') · EARN Electrification Portal</title>
    @stack('head')
    <link rel="stylesheet" href="{{ asset('survey.css') }}?v={{ filemtime(public_path('survey.css')) }}">
    @if(auth()->user()?->role==='central-admin' && !request()->is('workspace'))
        @include('survey.desk.head')
    @endif
</head>
<body>
    @yield('body')
</body>
</html>
