<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#8b5e34">
    <title>@yield('title', 'Gọi món')</title>
    @php($faviconUrl = setting_image_url('store_logo') ?: asset('favicon.ico'))
    <link rel="icon" href="{{ $faviconUrl }}" sizes="any">
    <link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/bootstrap-icons.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/menu.css') }}?v={{ filemtime(public_path('assets/css/menu.css')) }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
</head>
<body class="menu-body">
    @yield('content')

    <script>
        window.__MENU__ = @yield('menu-data', '{}');
    </script>
    <script defer src="{{ asset('assets/js/menu.js') }}?v={{ filemtime(public_path('assets/js/menu.js')) }}"></script>
    <script defer src="{{ asset('assets/js/alpine.min.js') }}"></script>
</body>
</html>
