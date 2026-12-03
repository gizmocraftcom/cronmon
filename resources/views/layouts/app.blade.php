<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- CSRF Token -->
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'Laravel') }}</title>

    <!-- Styles -->
    <link href="{{ asset('css/animate.css') }}" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}">
    <!-- Scripts -->
    <script>
        window.Laravel = @json(['csrfToken' => csrf_token()])
    </script>
    @livewireStyles
</head>
<body class="bg-gray-50">
    <div id="app">

        @include('partials.navbar')

        <div class="container mx-auto pt-8 mb-16">
                @include('partials.errors')
                @yield('content')
        </div>

    </div>

    @livewireScripts
</body>
</html>
