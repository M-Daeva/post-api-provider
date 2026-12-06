<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>@yield('title', config('app.name', 'Laravel'))</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased text-gray-900">
        <div class="min-h-screen flex flex-col bg-gray-50">
            <header class="bg-white border-b border-gray-100">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                    <div class="flex justify-between items-center h-16">
                        <div class="flex items-center gap-8">
                            <a href="{{ route('home') }}" class="flex items-center gap-2 text-lg font-semibold text-gray-900">
                                <x-application-logo class="block h-9 w-auto fill-current text-gray-800" />
                                <span>Posts API</span>
                            </a>

                            <nav class="hidden sm:flex gap-6 text-sm font-medium">
                                <a href="{{ route('pricing') }}" class="text-gray-600 hover:text-gray-900">Pricing</a>
                                <a href="{{ route('docs') }}" class="text-gray-600 hover:text-gray-900">Documentation</a>
                                <a href="{{ route('l5-swagger.default.api') }}" class="text-gray-600 hover:text-gray-900">API Reference</a>
                            </nav>
                        </div>

                        <div class="flex items-center gap-4 text-sm">
                            @auth
                                <a href="{{ route('dashboard') }}" class="font-medium text-indigo-600 hover:text-indigo-500">Dashboard</a>
                            @else
                                <a href="{{ route('login') }}" class="font-medium text-gray-600 hover:text-gray-900">Log in</a>
                                <a href="{{ route('register') }}" class="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 font-semibold text-white shadow-sm hover:bg-indigo-500">Register</a>
                            @endauth
                        </div>
                    </div>
                </div>
            </header>

            <main class="flex-1">
                @yield('content')
            </main>

            <footer class="border-t border-gray-200 bg-white">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 flex flex-col sm:flex-row justify-between gap-4 text-sm text-gray-500">
                    <p>Posts API — a demo API provider for developers.</p>
                    <div class="flex gap-6">
                        <a href="{{ route('docs') }}" class="hover:text-gray-900">Documentation</a>
                        <a href="{{ route('l5-swagger.default.api') }}" class="hover:text-gray-900">API Reference</a>
                        <a href="{{ route('pricing') }}" class="hover:text-gray-900">Pricing</a>
                    </div>
                </div>
            </footer>
        </div>

        @include('partials.chat-widget')
    </body>
</html>
