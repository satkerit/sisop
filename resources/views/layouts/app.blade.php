<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Sistem Manajemen SOP' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-slate-50 text-slate-800 antialiased">
    @auth
        @php
            $navUser = auth()->user();
            $unreadCount = $navUser->unreadNotifications()->count();
            $navLink = 'rounded-md px-3 py-2 text-sm font-medium text-slate-200 hover:bg-slate-800 hover:text-white';
            $navActive = 'rounded-md bg-slate-800 px-3 py-2 text-sm font-semibold text-white';
        @endphp
        <header class="bg-slate-900 text-white shadow">
            <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3 px-4 py-3">
                <a href="{{ route('web.dashboard') }}" class="text-base font-bold tracking-tight">Sistem Manajemen SOP</a>
                <nav class="flex flex-wrap items-center gap-1">
                    <a href="{{ route('web.dashboard') }}" class="{{ request()->routeIs('web.dashboard') ? $navActive : $navLink }}">Dashboard</a>
                    <a href="{{ route('web.sops.index') }}" class="{{ request()->routeIs('web.sops.*') ? $navActive : $navLink }}">SOP</a>
                    <a href="{{ route('web.categories') }}" class="{{ request()->routeIs('web.categories') ? $navActive : $navLink }}">Kategori</a>
                    @if ($navUser->can('departments.manage'))
                        <a href="{{ route('web.departments') }}" class="{{ request()->routeIs('web.departments') ? $navActive : $navLink }}">Departemen</a>
                    @endif
                    @if ($navUser->can('sops.acknowledgements.view'))
                        <a href="{{ route('web.acknowledgements') }}" class="{{ request()->routeIs('web.acknowledgements') ? $navActive : $navLink }}">Laporan Ack</a>
                    @endif
                    @if ($navUser->can('activity-log.view'))
                        <a href="{{ route('web.activity-logs') }}" class="{{ request()->routeIs('web.activity-logs') ? $navActive : $navLink }}">Log Aktivitas</a>
                    @endif
                    @if ($navUser->can('users.view'))
                        <a href="{{ route('web.users') }}" class="{{ request()->routeIs('web.users') ? $navActive : $navLink }}">Pengguna</a>
                    @endif
                    <a href="{{ route('web.notifications') }}" class="{{ request()->routeIs('web.notifications') ? $navActive : $navLink }}">
                        Notifikasi
                        @if ($unreadCount > 0)
                            <span class="ml-1 inline-flex min-w-5 items-center justify-center rounded-full bg-rose-500 px-1.5 py-0.5 text-xs font-bold text-white">{{ $unreadCount }}</span>
                        @endif
                    </a>
                </nav>
                <div class="flex items-center gap-3 text-sm">
                    <span class="text-slate-300">{{ $navUser->name }}</span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="rounded-md border border-slate-600 px-3 py-1.5 text-xs font-semibold text-slate-200 hover:bg-slate-800">Keluar</button>
                    </form>
                </div>
            </div>
        </header>
    @endauth

    <main class="mx-auto max-w-7xl px-4 py-6">
        @if (session('status'))
            <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif

        @if (isset($errors) && $errors->any())
            <div class="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                <ul class="list-disc space-y-1 pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{ $slot ?? '' }}
        @yield('content')
    </main>

    @livewireScripts
</body>
</html>
